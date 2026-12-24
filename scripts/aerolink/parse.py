"""One line of JSON from dumpvdl2 (VDL2) or acarsdec (classic ACARS) -> Message, or None when it
isn't about an aircraft. signal() gives the level of any line, a ground station's too."""
import json
import re
from dataclasses import dataclass


@dataclass(frozen=True)
class Message:
    ts: float
    freq: int
    level: float
    noise: float
    hex: str                 # ICAO address of the aircraft, whoever sent the message; None in classic ACARS
    direction: str           # down (from the aircraft) or up (to it)
    kind: str                # acars, cpdlc, adsc, xid, data, or link (nothing to read)
    label: str = ''
    flight: str = None
    reg: str = None
    text: str = ''
    lat: float = None
    lon: float = None
    alt: int = None
    coarse: bool = False     # 0.1 degree (a log-on), not an exact report
    dest: str = None


def clean(s):
    """Text without control characters (line breaks stay)."""
    s = str(s or '').replace('\r\n', '\n').replace('\r', '\n')
    return re.sub(r'[^\n\t\x20-\x7e\xa0-\U0010ffff]', '', s).strip()


def _find(o, key):
    """The first value under key, anywhere in o."""
    if isinstance(o, dict):
        if key in o:
            return o[key]
        o = list(o.values())
    if isinstance(o, list):
        for v in o:
            r = _find(v, key)
            if r is not None:
                return r
    return None


def _leaves(o, skip=('choice', 'choice_label', 'value_descr')):
    if isinstance(o, dict):
        if isinstance(o.get('hour'), int) and isinstance(o.get('min'), int):
            yield '%02d:%02d' % (o['hour'], o['min'])
            o = {k: v for k, v in o.items() if k not in ('hour', 'min')}
        for k, v in o.items():
            if k not in skip:
                yield from _leaves(v, skip)
    elif isinstance(o, list):
        for v in o:
            yield from _leaves(v, skip)
    elif o is not None and o != '' and not isinstance(o, bool):
        # the decoder writes 9000 as 9000.000000 and some units with a space before them
        yield ('%.6f' % o).rstrip('0').rstrip('.') if isinstance(o, float) else str(o).strip()


def _elements(o):
    """The CPDLC message elements in o: 'CLIMB TO [level] (370)', one a line."""
    out = []
    if isinstance(o, dict):
        if o.get('choice_label') and re.match(r'^[ud]M\d', str(o.get('choice', ''))):
            values = ' '.join(_leaves(o.get('data')))
            return [str(o['choice_label']) + (' (%s)' % values if values else '')]
        o = list(o.values())
    if isinstance(o, list):
        for v in o:
            out += _elements(v)
    return out


def _position(d):
    lat, lon, alt = d.get('lat'), d.get('lon'), d.get('alt')
    if not all(isinstance(v, (int, float)) for v in (lat, lon)) or (lat == 0 and lon == 0) \
            or not (-90 <= lat <= 90 and -180 <= lon <= 180):
        return {}
    return {'lat': lat, 'lon': lon, 'alt': int(alt) if isinstance(alt, (int, float)) else None}


def _acars(ac):
    # H1 stands for many things: what follows it (H1 M1, H1 M1/B6) says which. It isn't in the text.
    label = clean(ac.get('label'))
    if ac.get('sublabel'):
        label += ' ' + clean(ac['sublabel']) + ('/' + clean(ac['mfi']) if ac.get('mfi') else '')
    m = {'label': label, 'text': clean(ac.get('msg_text')),
         'flight': clean(ac.get('flight')) or None, 'reg': clean(ac.get('reg')).lstrip('.') or None}
    m['kind'] = 'acars' if m['text'] else 'link'
    for key in ('basic_report', 'emerg_basic_report'):
        r = _find(ac, key)
        if isinstance(r, dict):
            m.update(_position(r), kind='adsc')
            break
    said = _elements(ac)
    if said:
        m.update(kind='cpdlc', text='\n'.join(said))
    return m


def _content(avlc):
    ac = avlc.get('acars')
    if isinstance(ac, dict) and not ac.get('err'):
        return _acars(ac)
    xid = avlc.get('xid')
    if isinstance(xid, dict) and not xid.get('err'):
        p = {t.get('name'): t.get('value') for t in (xid.get('vdl_params') or []) if isinstance(t, dict)}
        m = {'kind': 'xid', 'label': clean(xid.get('type')), 'text': clean(xid.get('type_descr'))}
        if isinstance(p.get('dst_airport'), str):
            m['dest'] = clean(p['dst_airport']) or None
        loc = p.get('ac_location')
        if isinstance(loc, dict) and isinstance(loc.get('loc'), dict):
            pos = _position(dict(loc['loc'], alt=loc.get('alt')))
            if pos:
                m.update(pos, coarse=True)
        return m
    if 'x25' in avlc:
        said = _elements(avlc['x25'])
        if said:
            return {'kind': 'cpdlc', 'text': '\n'.join(said)}
        data = (_find(avlc['x25'], 'unknown_proto') or {})
        data = data.get('data') if isinstance(data, dict) else None
        if isinstance(data, list) and data and all(isinstance(b, int) and 0 <= b < 256 for b in data):
            text = clean(bytes(data).decode('latin-1'))
            if len(text) > 0.9 * len(data):       # words, not binary
                return {'kind': 'data', 'text': text}
    return {'kind': 'link'}


def _vdl2(v):
    avlc, t = v['avlc'], v['t']
    src, dst = avlc['src'], avlc['dst']
    if src['type'] == 'Aircraft':
        who, direction = src, 'down'
    elif dst['type'] == 'Aircraft':
        who, direction = dst, 'up'
    else:
        return None
    return Message(ts=t['sec'] + t.get('usec', 0) / 1e6, freq=int(v['freq']),
                   level=float(v['sig_level']), noise=float(v['noise_level']),
                   hex=str(who['addr']).upper(), direction=direction, **_content(avlc))


def _classic(v):
    """acarsdec's line. The block's number is a digit from the aircraft and a letter from the ground."""
    more = v.get('libacars') if isinstance(v.get('libacars'), dict) else {}
    c = _acars(dict(more, label=v.get('label'), msg_text=v.get('text'), flight=v.get('flight'), reg=v.get('tail'),
                    sublabel=v.get('sublabel'), mfi=v.get('mfi')))
    if not c['reg']:
        return None
    return Message(ts=float(v['timestamp']), freq=int(round(v['freq'] * 1e6)), level=float(v['level']), noise=float(v['noise']),
                   hex=None, direction='down' if str(v.get('block_id', '')).isdigit() else 'up', **c)


def parse_line(line):
    try:
        v = json.loads(line)
        return _vdl2(v['vdl2']) if 'vdl2' in v else _classic(v)
    except (ValueError, KeyError, TypeError, AttributeError):
        return None


def signal(line):
    """(frequency in Hz, level, noise) of any line, None without them."""
    try:
        v = json.loads(line)
        if 'vdl2' in v:
            v = v['vdl2']
            return int(v['freq']), float(v['sig_level']), float(v['noise_level'])
        return int(round(v['freq'] * 1e6)), float(v['level']), float(v['noise'])
    except (ValueError, KeyError, TypeError, AttributeError):
        return None

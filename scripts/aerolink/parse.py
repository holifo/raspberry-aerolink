"""One line of JSON from dumpvdl2 (VDL2) or acarsdec (classic ACARS) -> Message, or None when it
isn't about an aircraft. signal() gives the level of any line, a ground station's too."""
import json
import math
import re
from dataclasses import dataclass

from . import places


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
    return re.sub(r'[^\n\t\x20-\x7e\xa0-\ud7ff\ue000-\U0010ffff]', '', s).strip()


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


def _adsc(tags):
    """What an ADS-C report says besides the position, one value a line (webpanel/Lib/Readable.php reads them)."""
    d = {}
    for t in tags if isinstance(tags, list) else []:
        if isinstance(t, dict):
            d.update((k, v) for k, v in t.items() if isinstance(v, dict))
    out = []

    def add(name, group, *keys, valid=None):
        g = d.get(group, {})
        v = [g.get(k) for k in keys]
        if all(isinstance(x, (int, float)) for x in v) and (valid is None or g.get(valid)):
            out.append(name + ' ' + ' '.join(('%.4f' % x).rstrip('0').rstrip('.') for x in v))
    for k in ('true_trk_deg', 'true_hdg_deg', 'wind_dir_true_deg'):
        for g in d.values():
            if isinstance(g.get(k), float):
                g[k] = round(g[k], 1)
    add('TRACK', 'earth_ref_data', 'true_trk_deg', valid='true_trk_valid')
    add('GROUND SPEED', 'earth_ref_data', 'gnd_spd_kts')
    add('VERTICAL RATE', 'earth_ref_data', 'vspd_ftmin')
    add('HEADING', 'air_ref_data', 'true_hdg_deg', valid='true_hdg_valid')
    add('MACH', 'air_ref_data', 'spd_mach')
    add('WIND', 'meteo_data', 'wind_dir_true_deg', 'wind_spd_kts', valid='wind_dir_valid')
    add('TEMPERATURE', 'meteo_data', 'temp_c')
    n = d.get('predicted_route', {}).get('next_wpt')
    if isinstance(n, dict) and _position(n):
        d['next'] = n
        add('NEXT', 'next', 'lat', 'lon', 'alt', 'eta_sec')
    every = _find(d.get('periodic_contract_req'), 'interval_secs')
    if isinstance(every, int) and every > 0:
        out.append('REPORT EVERY %d' % every)
    return out


def _unpacked(ac):
    """The ACARS message inside a packed one (MIAM), when the decoder could open it and it is text."""
    core = _find(ac.get('miam'), 'miam_core')
    inner = _find(core, 'acars')
    text = _find(inner, 'message') if isinstance(inner, dict) else None
    text = text.get('text') if isinstance(text, dict) else None
    if not isinstance(text, str) or not clean(text) or not clean(inner.get('label')):
        return ac
    return dict(ac, msg_text=text, label=inner['label'], sublabel=inner.get('sublabel'), mfi=inner.get('mfi'))


def _acars(ac):
    ac = _unpacked(ac)
    # H1 stands for many things: what follows it (H1 M1, H1 M1/B6) says which. It isn't in the text.
    label = clean(ac.get('label'))
    if ac.get('sublabel'):
        label += ' ' + clean(ac['sublabel']) + ('/' + clean(ac['mfi']) if ac.get('mfi') else '')
    m = {'label': label, 'text': clean(ac.get('msg_text')),
         'flight': clean(ac.get('flight')) or None, 'reg': clean(ac.get('reg')).lstrip('.') or None}
    m['kind'] = 'acars' if m['text'] else 'link'
    a = ac.get('arinc622')
    adsc = a.get('adsc') if isinstance(a, dict) else None
    if isinstance(adsc, dict) and not adsc.get('err') and a.get('crc_ok') is not False:   # a broken one: no position
        m['text'] = '\n'.join([m['text']] + _adsc(adsc.get('tags'))).strip()
        for key in ('basic_report', 'emerg_basic_report'):
            r = _find(adsc, key)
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
            # '....' while none is entered: that must not take the place of one it sent before
            m['dest'] = p['dst_airport'] if re.fullmatch('[A-Z]{4}', p['dst_airport']) else None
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


def _located(c, direction, ts):
    """c with the position the airline's own text gives, when the aircraft sent it"""
    return dict(c, **places.find(c['label'], c['text'], ts)) if direction == 'down' and c['kind'] == 'acars' else c


def _vdl2(v):
    avlc, t = v['avlc'], v['t']
    src, dst = avlc['src'], avlc['dst']
    if src['type'] == 'Aircraft':
        who, direction = src, 'down'
    elif dst['type'] == 'Aircraft':
        who, direction = dst, 'up'
    else:
        return None
    ts = t['sec'] + t.get('usec', 0) / 1e6
    return Message(ts=ts, freq=int(v['freq']),
                   level=float(v['sig_level']), noise=float(v['noise_level']),
                   hex=str(who['addr']).upper(), direction=direction, **_located(_content(avlc), direction, ts))


def _classic(v):
    """acarsdec's line. The block's number is a digit from the aircraft and a letter from the ground."""
    more = v.get('libacars') if isinstance(v.get('libacars'), dict) else {}
    c = _acars(dict(more, label=v.get('label'), msg_text=v.get('text'), flight=v.get('flight'), reg=v.get('tail'),
                    sublabel=v.get('sublabel'), mfi=v.get('mfi')))
    if not c['reg']:
        return None
    ts, direction = float(v['timestamp']), 'down' if str(v.get('block_id', '')).isdigit() else 'up'
    return Message(ts=ts, freq=int(round(v['freq'] * 1e6)), level=float(v['level']), noise=float(v['noise']),
                   hex=None, direction=direction, **_located(c, direction, ts))


def parse_line(line):
    try:
        v = json.loads(line)
        m = _vdl2(v['vdl2']) if 'vdl2' in v else _classic(v)
        return m if m and 0 <= m.ts < 2 ** 40 and math.isfinite(m.level) else None
    except (ValueError, KeyError, TypeError, AttributeError, OverflowError):
        return None


def signal(line):
    """(frequency in Hz, level, noise) of any line, None without them."""
    try:
        v = json.loads(line)
        if 'vdl2' in v:
            v = v['vdl2']
            return int(v['freq']), float(v['sig_level']), float(v['noise_level'])
        return int(round(v['freq'] * 1e6)), float(v['level']), float(v['noise'])
    except (ValueError, KeyError, TypeError, AttributeError, OverflowError):
        return None

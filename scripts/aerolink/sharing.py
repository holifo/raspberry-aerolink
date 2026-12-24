"""Sharing an RTL-SDR with Raspberry-SatWX and Raspberry-Downlink (docs/sharing.md).

The projects on one Pi run as the same user and meet in ~/.ground-station. This module only reads
the others' files, and any of them may be missing, old or half-written: then what is left decides.
"""
import json
import os
from dataclasses import dataclass
from pathlib import Path

BEFORE = 120         # stop this long before a pass
AFTER = 30           # listen again this long after it
STALE = 60           # a live file whose end is this long ago was left behind by a crash


@dataclass(frozen=True)
class Decision:
    listen: bool
    reason: str = ''          # meteor, downlink or scan
    until: float = None       # when it expects to listen again


def _load(path):
    try:
        d = json.loads(Path(path).read_text())
    except (OSError, ValueError):
        return {}
    return d if isinstance(d, dict) else {}


def _num(v):
    return isinstance(v, (int, float)) and not isinstance(v, bool)


def _passes(d):
    rows = d.get('passes')
    return sorted((p['start'], p['end']) for p in (rows if isinstance(rows, list) else [])
                  if isinstance(p, dict) and _num(p.get('start')) and _num(p.get('end')))


def _serials(path):
    rows = _load(path).get('dongles')
    return {str(d['serial']) for d in (rows if isinstance(rows, list) else [])
            if isinstance(d, dict) and d.get('serial')}


def _uses(p, serial, known):
    """Does Raspberry-Downlink's pass p need this dongle? From 1.13.0 it names the ones it records
    with; without names, or with one that isn't its own any more (an old plan), it may be any."""
    named = p.get('serials') if isinstance(p, dict) else None
    if not isinstance(named, list) or not named or not set(map(str, named)) <= known:
        return True
    return str(serial) in map(str, named)


def _busy_until(passes, now):
    """The end of the pass now needs the dongle for, passes that follow at once included."""
    until = None
    for start, end in passes:
        if start - BEFORE <= (until if until is not None else now) and end + AFTER > now:
            until = max(until or 0, end + AFTER)
    return until


def _live(path, index, now):
    d = _load(path)
    if not _num(d.get('end')) or d['end'] + STALE < now:
        return None
    if str(d.get('index', '-')) not in ('-', str(index)):
        return None
    if d.get('pid') and not _alive(d['pid']):        # its program was killed
        return None
    return d['end'] + AFTER


def _alive(pid):
    try:
        os.kill(int(pid), 0)
    except PermissionError:
        return True
    except (OSError, ValueError):
        return False
    return True


def _foreign_hold(shared, index):
    try:
        holds = list((Path(shared) / 'holds').iterdir())
    except OSError:
        return False
    for h in holds:
        try:
            f = h.read_text().split()
        except OSError:
            continue
        if f and f[0] == str(index) and 'aerolink' not in f[1:] and _alive(h.name):
            return True
    return False


def decide(shared, serial, index, now, borrows=False):
    """May the dongle (serial, index) be used now? borrows: Raspberry-Downlink records its 2 m
    passes on Raspberry-SatWX's dongle (downlink_borrows)."""
    shared = Path(shared)
    satwx = _load(shared / 'satwx-passes.json')
    meteor_serial = str(satwx.get('serial') or '')
    until = _live(shared / 'satwx-live.json', index, now)
    # a list without a serial: Raspberry-SatWX's setting names no connected dongle and it records
    # with whichever it finds, so it may be this one
    if meteor_serial in ('', str(serial)):
        until = max(filter(None, (until, _busy_until(_passes(satwx), now))), default=None)
    if until:
        return Decision(False, 'meteor', until)
    until = _live(shared / 'satwx-scan.json', index, now)
    if until:
        return Decision(False, 'scan', until)
    theirs = _serials(shared / 'claims-downlink.json')
    if str(serial) in theirs or (borrows and meteor_serial == str(serial)):
        d = _load(shared / 'downlink-passes.json')
        if isinstance(d.get('passes'), list):
            d = {'passes': [p for p in d['passes'] if _uses(p, serial, theirs | {meteor_serial})]}
        until = _busy_until(_passes(d), now)
        if until:
            return Decision(False, 'downlink', until)
    if _foreign_hold(shared, index):
        return Decision(False, 'downlink', None)
    return Decision(True)


def downlink_borrows(conf):
    """Raspberry-Downlink's setting sdr_2m_device: meteor, from its shell settings."""
    try:
        for line in Path(conf).read_text().splitlines():
            if line.startswith('SDR_2M_DEVICE='):
                return line.split('=', 1)[1].strip().strip('\'"').lower() == 'meteor'
    except OSError:
        pass
    return False


def choose_dongle(want, devices, shared):
    """The RTL-SDR to listen with: the one named (sdr_device), else Raspberry-SatWX's, else the
    first that no other project claims. None when there is none."""
    shared = Path(shared)
    if want:
        return next((d for d in devices if d['serial'] == str(want)), None)
    satwx = str(_load(shared / 'satwx-passes.json').get('serial') or '')
    mine = next((d for d in devices if satwx and d['serial'] == satwx), None)
    if mine:
        return mine
    taken = set()
    for f in shared.glob('claims-*.json'):
        if f.name != 'claims-aerolink.json':
            taken |= _serials(f)
    return next((d for d in devices if d['serial'] not in taken), None)


def choose_second(want, devices, shared, first):
    """The RTL-SDR for classic ACARS: the one named, else the first that is free. Never the one with
    index first (VDL2's), nor Raspberry-SatWX's: it only knows how to end dumpvdl2 before a pass."""
    shared = Path(shared)
    no = _serials(shared / 'claims-satwx.json') | {satwx_serial(shared)}
    if not want:
        for f in shared.glob('claims-*.json'):
            if f.name != 'claims-aerolink.json':
                no |= _serials(f)
    return next((d for d in devices if d['index'] != first and (not d['serial'] or d['serial'] not in no)
                 and (not want or d['serial'] == str(want))), None)


def hold(shared, pid, index, serial):
    """Say that process pid has the dongle, so that Raspberry-SatWX can end it before a pass: always
    three words, "<index> <serial> aerolink"."""
    serial = '_'.join(str(serial).split()) or '-'
    d = Path(shared) / 'holds'
    d.mkdir(parents=True, exist_ok=True)
    (d / str(pid)).write_text('%s %s aerolink\n' % (index, serial))


def release(shared, pid):
    try:
        (Path(shared) / 'holds' / str(pid)).unlink()
    except OSError:
        pass


def satwx_serial(shared):
    """The serial of the dongle Raspberry-SatWX records the Meteors with, '' without one."""
    return str(_load(Path(shared) / 'satwx-passes.json').get('serial') or '')


def drop_dead_holds(shared):
    """Our holds whose decoder is gone (a power cut)."""
    for h in (Path(shared) / 'holds').iterdir():
        try:
            if 'aerolink' in h.read_text().split() and not _alive(h.name):
                h.unlink()
        except OSError:
            pass

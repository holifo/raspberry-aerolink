"""Where an aircraft says it is in its airline's own messages, for the map: the formats webpanel/Lib/Formats.php
and Readable.php explain, and only those that name north and east themselves. Never a guess."""
import re

NEAR = 10                # minutes: a report older than this says where it was, not where it is

_N, _E = r'([NS]) *(\d+\.\d+)', r'([EW]) *(\d+\.\d+)'
_FMC = re.compile(r'POS([NS])(\d\d)(\d{3})([EW])(\d{3})(\d{3}),[^,\n]*(?:,(\d{4,6}))?(?:,(\d{2,3})(?=,|\n|$))?')
_L16 = re.compile(r'(\d{6}),(\d{4,5}),\d{4}, *\d+,' + _N + ' ' + _E + r'(?=,|$)')
_L21 = re.compile(r'POS' + _N + _E + r', *\d*,(\d{6}),(\d{3,5}),[^,]*,[^,]*, *-? *\d+,\d{6},[A-Z]{4}\b')
_L27 = re.compile(r'POS\d\d\w{3,8} */\d{4}(\d{4})[A-Z]{8} FUEL.*?TEMP.*? LAT *' + _N + ' LON *' + _E + r' ETA *\d{4} .*?ALT *(\d+)', re.S)
_ICAO = re.compile(r'\(POS-[A-Z0-9]+ +-?(\d\d)([0-5]\d)([NS])(\d{3})([0-5]\d)([EW])/(\d{4,6}) F(\d{3})\b')
_L80 = re.compile(r' POSRPT +\d+/\d+ [A-Z]{4}/[A-Z]{4} .*?/POS ([NS])(\d\d)([0-5]\d)\.?(\d) ?([EW])(\d{3})([0-5]\d)\.?(\d)(?=\D)', re.S)
_NAMED = re.compile(r'/LAT ' + _N + '/LON ' + _E + r'/ALT *(\d+)\b')
_L1L = re.compile(r'\d{9}[A-Z]{4},[A-Z]{4},\d{4},\d{4},' + _N + ',' + _E + r'\b')


def _now(ts, said):
    """Is HHMM or HHMMSS the time of the message, give or take NEAR?"""
    if not re.fullmatch(r'([01]\d|2[0-3])[0-5]\d([0-5]\d)?', said):
        return False
    d = abs(int(said[:2]) * 60 + int(said[2:4]) - ts / 60 % 1440)
    return min(d, 1440 - d) <= NEAR


def _read(label, text):
    """(latitude, longitude, feet or '', time or '') as numbers, or None"""
    def at(ns, lat, ew, lon):
        return float(lat) * (-1 if ns == 'S' else 1), float(lon) * (-1 if ew == 'W' else 1)
    if label.startswith('H1') and (x := _FMC.match(text)):
        ns, d, m, ew, e, n, when, level = x.groups()
        if int(m) < 600 and int(n) < 600:
            return at(ns, int(d) + int(m) / 600, ew, int(e) + int(n) / 600) + (int(level) * 100 if level else '', when or '')
        return None
    if label == '16' and (x := _L16.match(text)):
        return at(*x.group(3, 4, 5, 6)) + x.group(2, 1)
    if label == '21' and (x := _L21.match(text)):
        return at(*x.group(1, 2, 3, 4)) + x.group(6, 5)
    if x := _L27.match(text):
        return at(*x.group(2, 3, 4, 5)) + x.group(6, 1)
    if x := _ICAO.match(text):
        return at(x[3], int(x[1]) + int(x[2]) / 60, x[6], int(x[4]) + int(x[5]) / 60) + (int(x[8]) * 100, x[7])
    if x := _L80.search(text):
        level, feet = re.search(r'/FL (\d{2,3})\b', text), re.search(r'/ALT \+?(\d{3,5})\b', text)
        return at(x[1], int(x[2]) + (int(x[3]) + int(x[4]) / 10) / 60, x[5], int(x[6]) + (int(x[7]) + int(x[8]) / 10) / 60) + \
            (int(level[1]) * 100 if level else feet[1] if feet else '', '')
    if x := _NAMED.search(text):
        return at(*x.group(1, 2, 3, 4)) + (x[5], '')
    if label == '1L' and (x := _L1L.match(text)):
        return at(*x.group(1, 2, 3, 4)) + ('', '')
    return None


def find(label, text, ts):
    """{'lat', 'lon', 'alt'} of the aircraft that sent this, or {}"""
    r = _read(label, text)
    if not r or not (-90 <= r[0] <= 90 and -180 <= r[1] <= 180) or (r[0] == 0 and r[1] == 0) or (r[3] and not _now(ts, r[3])):
        return {}
    feet = int(r[2]) if r[2] != '' else None
    return {'lat': round(r[0], 5), 'lon': round(r[1], 5), 'alt': feet if feet is not None and feet <= 60000 else None}

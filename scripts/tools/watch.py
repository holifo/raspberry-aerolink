#!/usr/bin/env python3
"""Aircraft to look out for (setting watch_aircraft, docs/discord.md): a post to Discord when one of them is
heard. scripts/alerts.sh watch, every two minutes from cron while something is watched and a webhook is set.

An entry is a registration, address, flight number, type, part of an airline's name, one of KINDS, or the
beginning of a registration or flight number with * behind it. An aircraft is posted once in AGAIN. Only what
the public flights list shows is posted, never a message's text. What the web panel knows about airlines and
types is read from its own files, so that both say the same."""
import json
import os
import re
import sqlite3
import sys
import time
from pathlib import Path

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import alerts      # noqa: E402

E = os.environ
PANEL = Path(E.get('AEROLINK_HOME', Path(__file__).resolve().parents[2])) / 'webpanel'
FILE = os.path.join(alerts.LIVE, 'watch.json')
RECENT = 15 * 60
AGAIN = 3 * 3600
LINES = 15                 # aircraft in one post; Discord takes 2000 characters
KINDS = {'MILITARY': 'mil', 'HELICOPTER': 'heli', 'BUSINESS JET': 'biz'}


def plain(s):
    """SX-DVG and sxdvg are the same"""
    return re.sub(r'[^A-Z0-9]', '', str(s or '').upper())


def number(s):
    """a flight number without the zeros aircraft put in it: EK0105 is EK105"""
    return re.sub(r'^([A-Z]{2}|[A-Z]\d|\d[A-Z])0+(?=\d)', r'\1', plain(s))


def entries(text):
    """What can be meant at all: one letter, or * alone, would be everybody"""
    out = [' '.join(x.split()).upper() for x in re.split(r'[,;\n]', text or '')]
    return [x for x in out if len(re.sub(r'[^\w]', '', x)) >= 2]


def types(kind):
    php = (PANEL / 'Lib/Silhouette.php').read_text(encoding='utf-8')
    block = re.search(r"const TYPES = array\((.*?)\n  \);", php, re.S)[1]
    return {t.split()[0] for t in re.search(r"'%s' => '([^']*)'" % kind, block)[1].split(';') if t.split()}


def flights(now):
    php = (PANEL / 'App/Models/Flights.php').read_text(encoding='utf-8')
    part = {k: re.search(r"const %s = (['\"])(.*?)\1;" % k, php, re.S)[2] for k in ('AIRCRAFT', 'CODE', 'REGION')}
    biz = ','.join("'%s'" % t for t in sorted(types('biz')))
    db = sqlite3.connect('file:%s?mode=ro' % E['DB_FILE'], uri=True, timeout=10)
    db.row_factory = sqlite3.Row
    try:
        return [dict(r) for r in db.execute(
            'SELECT f.id, f.hex, f.flight, COALESCE(f.reg, a.reg) AS reg, f.dest, a.type, a.model, COALESCE(l.name, a.operator) AS operator '
            'FROM flights f LEFT JOIN aircraft a ON %(AIRCRAFT)s LEFT JOIN airlines l ON l.code = %(CODE)s AND l.region = %(REGION)s ' % part +
            "AND COALESCE(a.type, '') NOT IN (%s) WHERE f.last >= ? ORDER BY f.id" % biz, (now - RECENT,))]
    finally:
        db.close()


def wanted(f, watched, kinds):
    reg, flight = plain(f['reg']), number(f['flight'])
    for w in watched:
        if w in KINDS:
            if f['type'] in kinds[w]:
                return True
        elif w.endswith('*'):
            if reg.startswith(plain(w)) or flight.startswith(number(w)):
                return True
        elif plain(w) in (reg, f['hex'], f['type']) or number(w) == flight or (len(w) >= 4 and w in (f['operator'] or '').upper()):
            return True
    return False


def city(icao):
    if not re.fullmatch('[A-Z]{4}', icao or ''):
        return ''
    for name in ('Airports.php', 'icao_cities.php'):
        m = re.search(r"'%s' => '((?:[^'\\]|\\.)*)'" % icao, (PANEL / 'Lib' / name).read_text(encoding='utf-8'))
        if m:
            return '%s (%s)' % (m[1].replace("\\'", "'"), icao)
    return icao


def line(f):
    def safe(s):               # they come from the air: nothing that Discord would take for its own signs
        return re.sub(r'[^\w .()/&\'-]|_', '', str(s or ''))[:40].strip()
    bits = [safe(f['flight']), safe(f['reg']) or safe(f['hex']), safe(f['model']) or safe(f['type']), safe(f['operator'])]
    text = '✈️ ' + ' · '.join(x for x in bits if x)
    if city(f['dest']):
        text += ' → ' + safe(city(f['dest']))
    if re.fullmatch(r'[a-z0-9.-]+', E.get('PUBLIC_HOST', '')):
        text += ' <https://%s/flights/show?id=%d>' % (E['PUBLIC_HOST'], f['id'])
    return text


def main():
    watched = entries(E.get('WATCH_AIRCRAFT'))
    if not watched or not E.get('DISCORD_WEBHOOK'):
        return
    now = int(time.time())
    told = {k: v for k, v in alerts.read('watch.json').items() if isinstance(v, int) and now - v < AGAIN}
    kinds = {k: types(KINDS[k]) for k in watched if k in KINDS}
    new = {}
    for f in flights(now):
        key = f['hex'] or f['reg']
        if key and key not in told and wanted(f, watched, kinds):
            new[key] = f                     # its newest flight
    if not new:
        return
    lines = [line(f) for f in new.values()]
    if len(lines) > LINES:
        lines = lines[:LINES] + ['+ %d' % (len(lines) - LINES)]
    while len(alerts.message(lines)) > 1990:
        lines.pop(-2)
    why = alerts.post(alerts.message(lines))
    if why:
        alerts.log('Discord post about a watched aircraft failed (%s)' % why, 'WARN')
        return
    told.update((k, now) for k in new)
    with open(FILE + '.tmp', 'w') as f:
        json.dump(told, f)
    os.replace(FILE + '.tmp', FILE)
    alerts.log('Watched aircraft heard: %s' % ', '.join(str(f['reg'] or f['hex']) for f in new.values()))


if __name__ == '__main__':
    main()

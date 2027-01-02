#!/usr/bin/env python3
"""Serve the web panel with sample data and check it (development machine, not the Pi).

  scripts/dev/test_webpanel.sh [-o DIR] [-k] [--no-shots]
    -o DIR      where the screenshots go (default ./webpanel-test-output)
    -k          keep serving after the checks, until Ctrl+C
    --no-shots  only the checks

Needs php (sqlite3, mbstring, intl), composer, npm, python3 with PyYAML and Jinja2, and for the
screenshots Chrome or Chromium. Exit 1 when a check fails."""
import argparse
import base64
import csv
import getpass
import http.client
import http.server
import io
import json
import os
import random
import re
import shutil
import socket
import sqlite3
import struct
import subprocess
import sys
import tempfile
import threading
import time
import urllib.parse
from dataclasses import replace
from pathlib import Path

REPO = Path(__file__).resolve().parents[2]
sys.path[:0] = [str(REPO / 'scripts'), str(REPO / 'scripts/tools')]
import render_config                               # noqa: E402
import settings                                    # noqa: E402
from aerolink.parse import parse_line              # noqa: E402
from aerolink.store import Store                   # noqa: E402

CACHE = Path(os.environ.get('XDG_CACHE_HOME') or Path.home() / '.cache') / 'al1-webtest'
PUBLIC = ['/', '/flights', '/flights?q=aegean', '/flights?day={day}', '/flights/show?id=1', '/flights/show?id=2', '/map',
          '/statistics', '/statistics?days=7', '/statistics?days=365', '/statistics/all', '/statistics/all?op=Ryanair&from={day}', '/statistics/aircraft?ac=narrow&to={day}', '/statistics/aircraft', '/statistics/aircraft?q=turkish&sort=last', '/about', '/live', '/admin/login']
PUBLIC_DATA = ['/live/spectrum', '/flights/data', '/flights/data?q=A3', '/flights/status', '/map/data?hours=24', '/live/data', '/flights/photo?id=1', '/about/news', '/about/manifest']
PRIVATE = ['/messages', '/messages?kind=cpdlc', '/admin/settings', '/admin/security', '/admin/analytics', '/admin/analytics?days=7', '/admin/log']
LANGS = ['en', 'de', 'fr', 'it', 'es', 'gr', 'cn', 'hi', 'ar']
SECRET = 'SECRETTEXT'
# the station's time zone, for the checks' own days too. Another one tries another hour of the day (Etc/GMT+5)
ZONE = os.environ.get('AL1_TEST_ZONE', 'Europe/Athens')
os.environ['TZ'] = ZONE
time.tzset()
failures = []


def check(ok, what):
    print(('  ok    ' if ok else '  FAIL  ') + what)
    if not ok:
        failures.append(what)


def spectrum(path, centre, rate, signals, now, rows=130):
    """A file like native/spectrum.c's: noise, and bursts on some channels."""
    rnd, bins, ring = random.Random(7), 1024, 120
    out = bytearray(ring * bins)
    for n in range(rows):
        at = n % ring * bins
        for i in range(bins):
            edge = 24 * max(0, abs(i - bins / 2) / (bins / 2) - .82) / .18
            out[at + i] = max(0, int(70 - edge + rnd.gauss(0, 2)))
        for hz, width, chance, level in signals:
            if rnd.random() < chance:
                c, w, top = round((hz - centre) / rate * bins) + bins // 2, width / rate * bins, level + rnd.uniform(-8, 8)
                for i in range(int(c - 2 * w), int(c + 2 * w) + 1):
                    out[at + i] = max(out[at + i], int(top - 14 * max(0, abs(i - c) - w / 2)))
    path.write_bytes(struct.pack('<4sIIIQQQII16x', b'AL1S', bins, ring, rate, centre, rows, int(now * 1000), 0, 9000) + bytes(out))


def seed(work):
    fix = REPO / 'tests/fixtures'
    msg = {n: parse_line((fix / (n + '.json')).read_text()) for n in ('acars', 'xid', 'adsc', 'cpdlc', 'acars_up', 'poa')}
    rnd, now = random.Random(4), int(time.time())
    s = Store(work / 'panel.db')
    kinds = [('4691A2', 'SX-DVG', 'A320', 'AIRBUS A-320', 'Aegean Airlines', 'A30123'),
             ('4007F0', 'G-EZBZ', 'A319', 'AIRBUS A-319', 'easyJet', 'U28871'),
             ('3C6589', 'D-AIPA', 'A320', 'AIRBUS A-320', 'Lufthansa', 'LH1702'),
             ('4B1900', 'TC-JVB', 'B738', 'BOEING 737-800', None, 'TK0845'),
             ('738065', '4X-EKA', 'B738', 'BOEING 737-800', 'El Al', 'LY0541'),
             ('896180', 'A6-EPA', 'B77W', 'BOEING 777-300ER', 'SOME BANK TRUSTEE', 'EK0105'),
             ('4CA2D1', 'EI-DWL', 'B738', 'BOEING 737-800', 'Ryanair', None)]
    s.db.executemany('INSERT INTO aircraft (hex, reg, type, model, operator) VALUES (?,?,?,?,?)', [k[:5] for k in kinds])
    at = []
    for d in range(8):
        for hex_, reg, _, _, _, no in kinds:
            t = now - d * 86400 - rnd.randrange(60, 40000 if d else 14000)
            for i in range(rnd.randrange(3, 14)):
                base = rnd.choice(list(msg.values()))
                m = replace(base, hex=hex_, reg=reg, flight=no, ts=t + i * 150, level=rnd.uniform(-42, -14),
                            freq=base.freq if base.hex is None else rnd.choice([136975000, 136975000, 136875000, 136725000]))
                if base.kind == 'acars':
                    m = replace(m, text=SECRET + ' <b>x</b> ' + base.text)
                if base.lat is not None:
                    m = replace(m, lat=round(37.9 + rnd.uniform(-2.5, 2.5), 1 if base.coarse else 4),
                                lon=round(23.7 + rnd.uniform(-3, 3), 1 if base.coarse else 4))
                if m.ts < now:
                    at.append(m)
    for m in sorted(at, key=lambda m: m.ts):
        s.add(m)
    s.db.execute("UPDATE flights SET dest = CASE hex WHEN '4B1900' THEN 'LCLK' WHEN '896180' THEN 'OMDB' WHEN '3C6589' THEN 'EDDP' END")
    # a track with a direction, for the map's aircraft
    fid = s.db.execute("SELECT id FROM flights WHERE hex = '896180' ORDER BY last DESC LIMIT 1").fetchone()[0]
    s.db.execute('DELETE FROM positions WHERE flight_id = ?', (fid,))
    s.db.executemany('INSERT INTO positions (flight_id, ts, lat, lon, alt, coarse) VALUES (?,?,?,?,?,0)',
                     [(fid, now - 900 + 300 * i, 36.4 + .35 * i, 29.8 - .7 * i, 37000) for i in range(3)])
    for i, (a, b, why) in enumerate([(90000, 89000, 'meteor'), (60000, 59100, 'meteor'), (30000, 29700, 'scan'), (200000, 196000, 'fault')]):
        s.resume(s.pause(now - a, why), now - b)
    s.close()
    (work / 'live').mkdir()
    (work / 'live/status.json').write_text(json.dumps({
        'state': 'listening', 'reason': '', 'until': None, 'since': now - 4000, 'serial': '777', 'last_message': now - 12,
        'pid': 1, 'updated': now + 86400, 'channels': [136975000], 'receivers': [
            {'link': 'vdl2', 'state': 'listening', 'reason': '', 'until': None, 'since': now, 'serial': '777', 'channels': [136725000, 136775000, 136875000, 136975000]},
            {'link': 'acars', 'state': 'fault', 'reason': '/home/pi/secret/acarsdec: gone', 'until': None, 'since': now, 'serial': '888', 'channels': [131525000, 131725000]}]}))
    def sig(f, link, lo, hi, noise, n):
        r = [[now - 580 * (n - i) / n, round(rnd.uniform(lo, hi), 1)] for i in range(n)]
        return {'freq': f, 'link': link, 'n': n, 'ts': r[-1][0] if r else None, 'level': r[-1][1] if r else None, 'noise': noise if r else None, 'recent': r}
    (work / 'live/signal.json').write_text(json.dumps({'updated': now, 'channels': [
        sig(136725000, 'vdl2', -38, -30, -47, 9), sig(136775000, 'vdl2', 0, 0, 0, 0), sig(136875000, 'vdl2', -33, -22, -46, 25),
        sig(136975000, 'vdl2', -30, -12, -46, 60), sig(131525000, 'acars', -35, -20, -62, 14), sig(131725000, 'acars', -28, -9, -61, 40)]}))
    (work / 'run').mkdir()
    spectrum(work / 'run/spectrum-vdl2.bin', 136800000, 1050000, [(136975000, 14000, .5, 150), (136875000, 14000, .25, 130), (136725000, 14000, .12, 112)], now + 86400)
    spectrum(work / 'run/spectrum-acars.bin', 131650000, 960000, [(131725000, 6000, .35, 140), (131525000, 6000, .12, 118)], now + 86400)
    ver = (REPO / 'VERSION').read_text().strip()
    (work / 'live/update.json').write_text(json.dumps({'status': 'ok', 'installed': ver, 'repo': ver, 'latest': ver,
                                                       'behind': 0, 'dirty': 0, 'releases': '', 'checked': now, 'error': ''}))


def prepare(work, password='geheim-123'):
    wp = work / 'wp'
    shutil.copytree(REPO / 'webpanel', wp, ignore=shutil.ignore_patterns('vendor', 'Config'))
    (wp / 'MACHINE').write_text('BRIX\n')
    for f in ('VERSION', 'CHANGELOG.md'):
        shutil.copy(REPO / f, wp / f)
    subprocess.run(['composer', 'install', '-q', '--no-interaction'], cwd=wp, check=True)
    if not (CACHE / 'node_modules/playwright-core').is_dir():
        CACHE.mkdir(parents=True, exist_ok=True)
        subprocess.run(['npm', 'init', '-y'], cwd=CACHE, check=True, stdout=subprocess.DEVNULL)
        subprocess.run(['npm', 'install', '--silent', 'playwright-core@1.56.0'], cwd=CACHE, check=True)
    data = settings.merged()
    data['admin_password'] = password
    v = render_config.variables(data)
    v.update(db_file=str(work / 'panel.db'), live_path=str(work / 'live'), spectrum_path=str(work / 'run'), log_file=str(work / 'output.log'), aerolink_home=str(REPO), target_user=getpass.getuser(),
             system_timezone={'stdout': ZONE})
    (wp / 'Config').mkdir()
    (wp / 'Config/Config.php').write_text(render_config.render('php', v))
    return wp


class Site:
    def __init__(self, port):
        self.port, self.cookie = port, ''

    def get(self, path, method='GET', body=None, headers=None, cookie=None):
        c = http.client.HTTPConnection('127.0.0.1', self.port, timeout=30)
        h = {'Cookie': '; '.join(x for x in (self.cookie, cookie) if x)}
        if body is not None:
            body = urllib.parse.urlencode(body)
            h.update({'Content-Type': 'application/x-www-form-urlencoded', 'Origin': 'http://127.0.0.1:%d' % self.port})
        h.update(headers or {})
        c.request(method, path, body, h)
        r = c.getresponse()
        return r.status, r.read().decode('utf-8', 'replace'), dict(r.getheaders())


BAD = re.compile(r'(Fatal error|Warning</b>|Notice</b>|Deprecated</b>|Uncaught|Twig\\Error|Parse error)')


def pages(site, paths, label):
    for p in paths:
        code, html, _ = site.get(p)
        bad = BAD.search(html)
        check(code == 200 and not bad and '</html>' in html, '%s %s (%s%s)' % (label, p, code, ', ' + bad.group(1) if bad else ''))


def checks(site, work):
    day = time.strftime('%Y-%m-%d', time.localtime(time.time() - 86400))
    public = [p.replace('{day}', day) for p in PUBLIC]
    print('Signed out')
    pages(site, public, 'page')
    leaks = []
    for p in public + PUBLIC_DATA + ['/statistics/csv']:
        body = site.get(p)[1]
        if SECRET in body or 'CLIMB TO' in body or 'ATIS LGAV' in body or 'Climb to' in body or '(ATIS)' in body:
            leaks.append(p)
    check(not leaks, 'no message text in any public page or endpoint ' + ' '.join(leaks))
    # the station serves the pages' styles, scripts and fonts itself: another site's being down changes nothing
    views = '\n'.join(f.read_text() for f in (REPO / 'webpanel/App/Views').rglob('*.html'))
    far = re.findall(r'<(?:script|link)\b[^>]*(?:src|href)="(https?:[^"]+)"', views) + re.findall(r'data-world="(https?:[^"]+)"', views)
    csp = site.get('/flights')[2].get('Content-Security-Policy')
    check(not far and not re.search(r'(script|style|font|connect|default)-src[^;]*https', csp), 'nothing of the pages from another site %s' % far)
    libs = sorted(set(re.findall(r"'(/assets/lib/[^']+)'", views)))
    lost = [f for f in libs if site.get(f)[0] != 200]
    for f in libs:
        if f.endswith('.css'):      # the fonts a browser takes (woff2) and the pictures
            at = REPO / 'webpanel/public' / f[1:]
            lost += [u for u in re.findall(r'url\("?([^")?#]+)', at.read_text()) if not u.startswith('data:') and not re.search(r'\.(eot|woff|ttf|svg)$', u) and not (at.parent / u).is_file()]
    check(len(libs) >= 9 and not lost, '%d libraries on the station %s' % (len(libs), lost))
    for p in PUBLIC_DATA:
        code, body, _ = site.get(p)
        try:
            ok = code == 200 and isinstance(json.loads(body), (dict, list))
        except ValueError:
            ok = False
        check(ok, 'data %s' % p)
    code, _, h = site.get('/messages')
    check(code == 302 and h.get('Location') == '/admin/login?next=%2Fmessages', '/messages goes to the sign-in page')
    code, body, _ = site.get('/messages/data')
    check(code == 403 and SECRET not in body, '/messages/data answers 403')
    for p in ('/admin/settings', '/admin/security', '/admin/analytics', '/admin/log', '/admin/tail', '/admin/stats'):
        check(site.get(p)[0] == 302, p + ' goes to the sign-in page')
    for p in ('/nothing', '/flights/nothing', '/flights/__construct', '/flights/show?id=999999', '/flights/show?id[]=1', '/flights/show'):
        code, body, _ = site.get(p)
        check(code == 404 and not BAD.search(body), '404 for ' + p)
    for p in ('/flights?q[]=a', '/flights?day=2026-99-99', '/flights?day[]=1', "/flights?q=%27%22%25_%3Cscript%3E", '/map/data?hours=x',
              '/map/data?hours[]=1', '/flights?sort[]=a&op[]=b&ac[]=c&pos[]=d&dir[]=e', '/flights/csv?q[]=a', '/flights/data?q=%ff'):
        code, body, _ = site.get(p)
        check(code == 200 and not BAD.search(body) and '<script>"' not in body and "'\"%_<script>" not in body, 'odd input ' + p)
    rows = json.loads(site.get('/flights/data?q=Aegean')[1])['flights']
    check(rows and all(r['operator'] == 'Aegean Airlines' for r in rows), 'search by operator')
    check(json.loads(site.get('/flights/data?q=%25')[1])['flights'] == [], 'a % is searched for as a %')
    data = lambda q: json.loads(site.get('/flights/data?' + q)[1])['flights']
    for key, field in (('flight', 'flight'), ('reg', 'reg'), ('type', 'type'), ('operator', 'operator'), ('last', 'last'), ('messages', 'messages'), ('level', 'best_level')):
        for way in ('asc', 'desc'):
            got = [r[field] for r in data('q=-&sort=%s&dir=%s' % (key, way))]
            full = [x for x in got if x not in (None, '')]
            check(len(full) > 3 and full == sorted(full, key=lambda x: x.lower() if isinstance(x, str) else x, reverse=way == 'desc') and got[:len(full)] == full,
                  'sorted by %s %s, the empty ones last' % (key, way))
    check(data('sort=;DROP&dir=x') == data(''), 'an odd sort is the usual order')
    check({r['type'] for r in data('ac=wide&q=-')} == {'B77W'} and data('ac=heli&q=-') == [], 'filter by kind of aircraft')
    check({r['operator'] for r in data('op=easyJet&q=-')} == {'easyJet'}, 'filter by operator')
    # the airline from the flight's number, before the database's owner; only where such a number is that airline's
    check({r['operator'] for r in data('q=TC-JVB')} == {'Turkish Airlines'} and {r['operator'] for r in data('q=A6-EPA')} == {'Emirates'}, 'the airline from the flight number')
    check({r['reg'] for r in data('q=turkish')} == {'TC-JVB'} == {r['reg'] for r in data('op=Turkish Airlines&q=-'.replace(' ', '%20'))}, 'search and filter by that airline')
    check('<option>Turkish Airlines</option>' in site.get('/flights?q=-')[1] and 'SOME BANK' not in site.get('/flights?q=-')[1], 'and the list of the filter')
    now, con = int(time.time()), sqlite3.connect(work / 'panel.db')
    odd = [('452172', 'AE0629', 'LZ-EAK', 'A320'), ('06A1CD', 'GS0254', 'A7CGH', 'GLF6'), ('4B1901', 'TK0001', 'TC-BIZ', 'GLF6'), ('3C0001', 'LHABC', 'LH-ABC', 'A320'),
           ('', 'MS0002', 'SU-NOX', 'A320'), ('4B1902', 'TK', 'TC-TWO', 'A320')]
    con.executemany("INSERT OR IGNORE INTO aircraft (hex, reg, type) VALUES (?,?,?)", [(h, r, t) for h, _, r, t in odd if h])
    con.executemany("INSERT INTO flights (hex, flight, reg, first, last, messages, dest) VALUES (?,?,?,?,?,0,'....')", [(h, f, r, now - 90, now - 60) for h, f, r, _ in odd])
    con.commit()
    got = {r: [x['operator'] for x in data('q=' + r)] for _, _, r, _ in odd}
    check(all(v == [None] for v in got.values()), 'no airline is guessed: another part of the world, business jets, registrations %s' % got)
    check('....' not in site.get('/flights')[1] and '....' not in site.get('/statistics')[1] and '....' not in site.get('/flights/csv')[1], 'a destination that is none is not shown')
    con.executemany('DELETE FROM flights WHERE flight = ? AND reg = ?', [(f, r) for _, f, r, _ in odd])
    con.executemany('DELETE FROM aircraft WHERE hex = ?', [(h,) for h, _, _, _ in odd])
    con.commit()
    con.close()
    # destinations by name
    check({r['reg'] for r in data('q=larnaca')} == {'TC-JVB'} and {r['reg'] for r in data('q=leipzig')} == {'D-AIPA'}, 'search by the destination\'s city')
    check('Larnaca' in site.get('/flights?q=TC-JVB')[1] and 'Leipzig (EDDP)' in site.get('/flights/show?id=%d' % data('q=D-AIPA')[0]['id'])[1], 'the destination by name')
    rows = list(csv.DictReader(io.StringIO(site.get('/flights/csv?q=TC-JVB')[1].lstrip('\ufeff'))))
    check(rows[0]['operator'] == 'Turkish Airlines' and rows[0]['dest'] == 'LCLK' and rows[0]['dest_name'] == 'Larnaca', 'both in the CSV')
    page = site.get('/statistics')[1]
    check('id="dests"' in page and 'Larnaca' in page and 'Turkish Airlines' in page and 'SOME BANK' not in page, 'airlines and destinations in the statistics')
    # everything since the station's first day
    con = sqlite3.connect(work / 'panel.db')
    one = lambda sql: con.execute(sql).fetchone()
    con.execute("INSERT INTO flights (hex, flight, reg, first, last, messages) VALUES ('', '</script><b>', 'N-ONLY', ?, ?, 2)", (time.time() // 1 - 90, time.time() // 1 - 60))
    # as stored before 1.7.0: two numbers sent in turn, a new flight at each change; two flights, not six
    con.executemany("INSERT INTO flights (hex, flight, reg, first, last, messages) VALUES ('151DFB', ?, 'RA73211', ?, ?, 0)",
                    [('FV596%d' % (1 + i % 2), time.time() // 1 - 3000 + 60 * i, time.time() // 1 - 2990 + 60 * i) for i in range(6)])
    con.execute('DELETE FROM summary')
    con.commit()
    page = site.get('/statistics/all')[1]
    got = json.loads(re.search(r'<script type="application/json" id="all-data">(.*?)</script>', page, re.S).group(1))
    n, first, craft = one("SELECT COUNT(*) - 4, MIN(first), COUNT(DISTINCT CASE hex WHEN '' THEN reg ELSE hex END) FROM flights")
    sent = one('SELECT SUM(n) FROM hourly')[0]
    check((got['flights'], got['messages'], got['aircraft']) == (n, sent, craft) and got['first'] <= first, 'since the start: flights, messages, aircraft %s' % [got[k] for k in ('flights', 'messages', 'aircraft')])
    check(sum(b['flights'] for b in got['time']) == n and sum(b['messages'] for b in got['time']) == sent and got['time'][-1]['aircraft'] == craft
          and [b['aircraft'] for b in got['time']] == sorted(b['aircraft'] for b in got['time']), 'its graphs over time add up')
    check(len(got['week']) == 7 and all(len(d) == 24 for d in got['week']) and max(map(max, got['week'])) > 0, 'the week by the hour')
    check(got['operators'][0]['n'] >= got['operators'][-1]['n'] and 'Turkish Airlines' in [o['name'] for o in got['operators']] and got['airlines'] >= len(got['operators'])
          and {'name': 'Larnaca (LCLK)', 'n': one("SELECT COUNT(*) FROM flights WHERE dest = 'LCLK'")[0]} in got['dests'], 'airlines and destinations')
    check(sum(k['n'] for k in got['kinds']) == craft and got['kinds'][-1]['kind'] == '' and got['far']['km'] > 0 and got['cover']['wedges'], 'kinds of aircraft and coverage')
    con.execute('UPDATE flights SET messages = 99999 WHERE id = 1')
    con.execute('INSERT INTO positions (flight_id, ts, lat, lon, alt, coarse) VALUES (1, 1, ?, ?, 0, 0)',
                (settings.merged()['latitude'], settings.merged()['longitude'] + 8))   # about 700 km east of the station
    con.commit()
    check(site.get('/statistics/all')[1].count('99999') == 0, 'counted once an hour, not at every look')
    con.execute('UPDATE summary SET ts = ts - 7200')
    con.commit()
    page = site.get('/statistics/all')[1]
    new = json.loads(re.search(r'id="all-data">(.*?)</script>', page, re.S).group(1))
    check('99999' in page and new['far']['km'] > 650 and len(new['cover']['wedges']) >= len(got['cover']['wedges']), 'and again after an hour, with the new positions')
    con.execute('DELETE FROM positions WHERE ts = 1')
    con.execute('DELETE FROM summary')
    html = site.get('/statistics/aircraft')[1]
    check(html.count('class="ac-row"') == craft and all(x in html for x in ('/flights?q=TC-JVB', 'N-ONLY', 'BOEING 737-800')), 'every aircraft heard')
    html = site.get('/statistics/aircraft?q=turkish')[1]
    check(html.count('class="ac-row"') == 1 and 'TC-JVB' in html, 'searched by airline')
    rows = list(csv.DictReader(io.StringIO(site.get('/statistics/csv')[1].lstrip('\ufeff'))))
    check(len(rows) == craft and sum(int(r['flights']) for r in rows) == n and rows[0]['first'][:2] == '20', 'every aircraft as a file')
    for p in ('/statistics/aircraft?q[]=a&sort[]=b', '/statistics/aircraft?sort=;DROP', '/statistics/aircraft?q=%27%22%25_', '/statistics/csv?q[]=1'):
        r = site.get(p)
        check(r[0] == 200 and not BAD.search(r[1]), 'odd input ' + p)
    check('href="/statistics/all"' in site.get('/statistics')[1], 'the statistics page leads to it')
    # the filters: every number and graph follows them
    def of(q):
        page = site.get('/statistics/all?' + q)[1]
        return page, json.loads(re.search(r'id="all-data">(.*?)</script>', page, re.S).group(1))
    sums = lambda g: (sum(b['flights'] for b in g['time']), sum(b['messages'] for b in g['time']), g['time'][-1]['aircraft'])
    con.execute("UPDATE flights SET messages = 7 WHERE id = 1")
    con.commit()
    html, g = of('op=Turkish+Airlines')
    want = one("SELECT COUNT(*), SUM(messages), 1 FROM flights WHERE hex = '4B1900'")
    check((g['flights'], g['messages'], g['aircraft']) == want == sums(g) and [o['name'] for o in g['operators']] == ['Turkish Airlines'] and [r['name'] for r in g['regulars']] == ['TC-JVB']
          and [d['name'] for d in g['dests']] == ['Larnaca (LCLK)'] and not g['channels'] and round(sum(map(sum, g['week']))) > 0, 'only one airline')
    check('Turkish Airlines' in g['filter'] and '<option value="Ryanair"' in html and '<option value="Turkish Airlines" selected' in html and 'href="/statistics/aircraft?op=Turkish%20Airlines"' in html, 'the filter stays, in the form, on the slides and in the link to the list')
    html, g = of('ac=wide')
    check([t['name'] for t in g['top_types']] == ['B77W'] and [k['kind'] for k in g['kinds']] == ['wide'] and g['far']['km'] > 0, 'only wide-body jets, with their coverage')
    check(of('type=A319')[1]['aircraft'] == 1 and of('dest=OMDB')[1]['flights'] == one("SELECT COUNT(*) FROM flights WHERE dest = 'OMDB'")[0], 'only a type, only a destination')
    a, b = (time.strftime('%Y-%m-%d', time.localtime(time.time() - n * 86400)) for n in (4, 2))
    lo, hi = time.mktime(time.strptime(a, '%Y-%m-%d')), time.mktime(time.strptime(b, '%Y-%m-%d')) + 86400
    html, g = of('from=%s&to=%s' % (a, b))
    want = one('SELECT COUNT(*), (SELECT SUM(n) FROM hourly WHERE hour >= %d AND hour < %d) FROM flights WHERE first >= %d AND first < %d' % (lo, hi, lo, hi))
    check((g['flights'], g['messages']) == want == sums(g)[:2] and len(g['time']) == 3 and 0 < g['listening'] <= hi - lo and g['channels'], 'only these days %s' % [want])
    check(of('from=%s&to=%s' % (b, a))[1]['flights'] == g['flights'], 'the days the other way round')
    page = site.get('/statistics/all?op=Ryanair&ac=heli')[1]
    check('id="charts"' not in page and 'Nothing found.' in page and 'href="/statistics/all"' in page, 'nothing found, and the way back')
    html = site.get('/statistics/aircraft?ac=narrow&op=Ryanair&q=EI')[1]
    check(html.count('class="ac-row"') == 1 and 'href="/statistics/csv?op=Ryanair&amp;ac=narrow&amp;q=EI"' in html and 'href="/statistics/all?op=Ryanair&amp;ac=narrow"' in html, 'the list of aircraft with the same filters')
    rows = list(csv.DictReader(io.StringIO(site.get('/statistics/csv?dest=OMDB')[1].lstrip('\ufeff'))))
    check([r['reg'] for r in rows] == ['A6-EPA'], 'and its file')
    for p in ('/statistics/all?op[]=a&from[]=1', '/statistics/all?from=2026-02-31&to=x', '/statistics/all?ac=;DROP&type=%27', '/statistics/all?dest=%27%22%25', '/statistics/all?from=0001-01-01&to=9999-12-31', '/statistics/all?from=2099-01-01'):
        r = site.get(p)
        check(r[0] == 200 and not BAD.search(r[1]), 'odd input ' + p)
    for i in range(45):
        site.get('/statistics/all?op=none%d' % i)
    check(one('SELECT COUNT(*) FROM summary')[0] <= 42, 'made-up filters do not fill the database')
    con.execute("DELETE FROM flights WHERE reg IN ('N-ONLY', 'RA73211')")
    con.execute('DELETE FROM summary')
    con.commit()
    con.close()
    # a day that has such a flight: early in the morning yesterday may have none
    both = data('q=Aegean&day=' + time.strftime('%Y-%m-%d', time.localtime(data('q=Aegean')[0]['last'])))
    check(both and len(both) < len(data('q=Aegean')) and all(r['operator'] == 'Aegean Airlines' for r in both), 'a search within a day')
    db = sqlite3.connect(work / 'panel.db')
    check({r['id'] for r in data('pos=1&q=-')} == {r[0] for r in db.execute('SELECT DISTINCT flight_id FROM positions')} != {r['id'] for r in data('q=-')}, 'only flights with a position')
    html = site.get('/flights?ac=narrow&op=Ryanair&q=-&sort=reg&dir=asc')[1]
    check('aria-sort="ascending"' in html and html.count('aria-sort=') == 1 and 'q=-&amp;ac=narrow&amp;op=Ryanair' in html and 'dir=desc' in html, 'the headings keep the filters and turn the order round')
    check('<symbol id="ac-B738"' in html and '<title>BOEING 737-800</title>' in html, 'the aircraft drawn in the list, named')
    db.execute("INSERT INTO flights (hex, flight, reg, first, last, messages) VALUES ('ABCDEF', '=1+1', 'N\"1,2', 1000, 2000, 0)")
    db.commit()
    code, body, h = site.get('/flights/csv?q=ABCDEF')
    rows = list(csv.reader(io.StringIO(body.lstrip('\ufeff'))))
    check(code == 200 and 'attachment' in h.get('Content-Disposition', '') and len(rows) == 2 and rows[1][0] == "'=1+1" and rows[1][1] == 'N"1,2', 'CSV of what is listed, safe in a spreadsheet %s' % rows)
    db.execute("DELETE FROM flights WHERE hex = 'ABCDEF'")
    db.commit()
    one = data('q=SX-DVG')[0]['id']
    html = site.get('/flights/show?id=%d&kind=cpdlc' % one)[1]
    check('id="before"' in html and html.count('class="was"') >= 5 and SECRET not in html, 'the same aircraft on other days')
    # first time heard: not in the first week, when everything is
    db.execute("INSERT INTO flights (hex, flight, reg, first, last, messages) VALUES ('AAAA01', 'OLD1', 'N1OLD', ?, ?, 0)", (int(time.time()) - 40 * 86400,) * 2)
    for f in ('NEW1', 'NEW2'):
        db.execute("INSERT INTO flights (hex, flight, reg, first, last, messages) VALUES ('AAAA02', ?, 'N2NEW', ?, ?, 0)", (f, int(time.time()) - 60, int(time.time()) - 60))
    db.commit()
    got = {r['flight']: r['new'] for r in data('q=N2NEW') + data('q=N1OLD')}
    check(got == {'NEW1': 1, 'NEW2': 0, 'OLD1': 0}, 'an aircraft is new on its first flight only, and not in the first week %s' % got)
    firsts = data('new=1&q=N')
    check(firsts and all(r['new'] for r in firsts) and 'NEW1' in {r['flight'] for r in firsts}, 'filter by first time heard')
    check('class="is-first"' in site.get('/flights?q=N2NEW')[1], 'the list marks it')
    # coverage: a position 200 km north, and one that can't be
    top = db.execute("SELECT MAX(id) FROM flights").fetchone()[0]
    lat, lon = (float(re.search(r'data-%s="([-0-9.]+)"' % k, site.get('/map')[1]).group(1)) for k in ('lat', 'lon'))
    db.executemany('INSERT INTO positions (flight_id, ts, lat, lon, alt, coarse) VALUES (?,?,?,?,35000,0)', [(top, int(time.time()) - 50, lat + 700 / 111.19, lon), (top, int(time.time()) - 40, lat, lon + 60)])
    db.commit()
    page = site.get('/statistics')[1]
    north = re.search(r'data-dir="0" data-km="(\d+)"', page)
    check(north and 698 <= int(north.group(1)) <= 702, 'the coverage to the north %s' % (north and north.group(1)))
    check(max(int(k) for k in re.findall(r'data-km="(\d+)"', page)) <= 800, 'nobody is heard from the other side of the world')
    db.execute("DELETE FROM positions WHERE flight_id = ?", (top,))
    db.execute("DELETE FROM flights WHERE hex IN ('AAAA01', 'AAAA02')")
    db.commit()
    check(all('check' not in r for r in json.loads(site.get('/live/data')[1])['receivers']), 'the gain check is the admin\'s')
    st = json.loads(site.get('/flights/status')[1])
    check(st['state'] == 'listening' and 'serial' not in st, 'station state')
    live = json.loads(site.get('/live/data')[1])
    check([(r['link'], r['state']) for r in live['receivers']] == [('vdl2', 'listening'), ('acars', 'fault')] and len(live['channels']) == 6
          and 'secret' not in json.dumps(live) and '888' not in json.dumps(live['receivers']), 'signal for everyone, without serials or reasons')
    spec = lambda q='': json.loads(site.get('/live/spectrum' + q)[1])['spectra']
    s = spec()
    check([(x['link'], x['bins'], x['rate'], x['centre'], x['seq'], x['live']) for x in s] ==
          [('vdl2', 1024, 1050000, 136800000, 130, True), ('acars', 1024, 960000, 131650000, 130, True)], 'the spectrum of both receivers')
    raw = (work / 'run/spectrum-vdl2.bin').read_bytes()[64:]
    check(base64.b64decode(s[0]['rows']) == raw[10 * 1024:] + raw[:10 * 1024], 'the last minute, oldest first')
    check(base64.b64decode(spec('?vdl2=128')[0]['rows']) == raw[8 * 1024:10 * 1024] and spec('?vdl2=130')[0]['rows'] == '', 'only what is new')
    check(len(base64.b64decode(spec('?vdl2=999&acars[]=1')[0]['rows'])) == 120 * 1024, 'everything again after a restart')
    p = work / 'run/spectrum-acars.bin'
    whole = p.read_bytes()
    for bad in (b'', b'AL1S', whole[:3000], b'XXXX' + whole[4:], whole[:4] + b'\xff' * 8 + whole[12:]):
        p.write_bytes(bad)
        check([x['link'] for x in spec()] == ['vdl2'], 'a broken spectrum file is left out')
    p.write_bytes(whole[:32] + struct.pack('<Q', int(time.time() * 1000) - 9000) + whole[40:])
    check(spec()[1]['live'] is False, 'a spectrum that stopped says so')
    p.write_bytes(whole)
    f = work / 'live/status.json'
    good = f.read_text()
    f.write_text(json.dumps(dict(json.loads(good), state='fault', reason='/home/pi/secret/path failed')))
    st = json.loads(site.get('/flights/status')[1])
    check(st['state'] == 'fault' and 'secret' not in json.dumps(st) + site.get('/flights')[1], "a fault's details stay with the admin")
    f.write_text(json.dumps(dict(json.loads(good), updated=int(time.time()) - 61)))
    check(json.loads(site.get('/flights/status')[1])['state'] == 'off', 'a status older than a minute: not running')
    f.write_text('{')
    check(json.loads(site.get('/flights/status')[1])['state'] == 'off', 'a broken status file: not running')
    f.write_text(good)

    print('Languages')
    keys = {}
    for lang in LANGS:
        out = subprocess.run(['php', '-r', 'echo json_encode(include $argv[1]);', str(REPO / 'webpanel/App/Lang' / (lang + '.php'))],
                             capture_output=True, text=True).stdout
        keys[lang] = json.loads(out)
        code, html, _ = site.get('/flights', cookie='al1-lang=' + lang)
        check(code == 200 and not BAD.search(html) and keys[lang]['nav_flights'] in html, 'page in ' + lang)
        check(set(keys[lang]) == set(keys['en']) and all(keys[lang].values()), '%s has every text (%d)' % (lang, len(keys[lang])))
    used = set()
    for g in ('App/**/*.html', 'App/**/*.php', 'public/assets/js/*.js'):
        for p in (REPO / 'webpanel').glob(g):
            if '/Lang/' not in str(p):
                used |= set(re.findall(r"lang\['([a-z0-9_]+)'\]", p.read_text())) | set(re.findall(r"\btr\('([a-z0-9_]+)'\s*[,)]", p.read_text()))
    check(not used - set(keys['en']), 'every text used exists ' + ' '.join(sorted(used - set(keys['en']))))
    marks = {lang: sorted(re.findall(r'\{[a-z]+\}', ' '.join(v for _, v in sorted(k.items())))) for lang, k in keys.items()}
    check(all(m == marks['en'] for m in marks.values()), 'the same {placeholders} in every language')

    print('Sign-in')
    token = re.search(r'name="al1_csrf" value="([0-9a-f]+)"', site.get('/admin/login')[1]).group(1)
    code, _, _ = site.get('/admin/login', 'POST', {'al1_csrf': token, 'user': 'admin', 'password': '', 'next': '/messages'})
    check(code == 401, 'an empty password is refused')
    code, _, h = site.get('/admin/login', 'POST', {'al1_csrf': token, 'user': 'admin', 'password': 'geheim-123', 'next': '/messages'})
    check(code == 302 and h.get('Location') == '/messages', 'signing in leads back to the messages')
    site.cookie = h.get('Set-Cookie', '').split(';')[0]
    for bad in ('//evil.example', 'https://evil.example', '/messages\\@evil', '/admin/logout'):
        s2 = Site(site.port)
        loc = s2.get('/admin/login', 'POST', {'al1_csrf': token, 'user': 'admin', 'password': 'geheim-123', 'next': bad})[2].get('Location')
        check(loc == '/messages', 'next=%s is not followed' % bad)
    check(Site(site.port).get('/admin/login', 'POST', {'al1_csrf': token, 'user': 'admin', 'password': 'geheim-123', 'next': '/live'})[2].get('Location') == '/live', 'signing in from the live page leads back to it')
    pages(site, PRIVATE + public[:-1], 'signed in')
    html = site.get('/messages')[1]
    check('&lt;b&gt;x&lt;/b&gt;' in html and '<b>x</b>' not in html, 'a message with HTML is shown as text')
    check('Climb to flight level 370 (37,000 ft)' in html and 'Position report to air traffic control' in html and 'ATIS): Athens (LGAV)' in html,
          'messages in plain words')
    check(html.count('<pre>') == html.count('<article') and '<details open>' in html, 'the original is under every message, open where nothing is known')
    for lang, words in (('en', 'on the BRIX'), ('es', 'en el BRIX'), ('gr', 'στο BRIX')):
        html = site.get('/admin/settings', cookie='al1-lang=' + lang)[1]
        check(words in html and '{machine}' not in html, 'the machine by its name in ' + lang)
    html = site.get('/live')[1]
    check('id="live"' in html and 'Climb to flight level 370' in html, 'the live page shows the newest messages to the admin')
    check('/home/pi/secret/acarsdec: gone' in site.get('/admin/security')[1], "the admin sees why a receiver failed")
    look = lambda: {r['link']: r['check'] for r in json.loads(site.get('/live/data')[1])['receivers']}
    f, status = work / 'run/spectrum-vdl2.bin', work / 'live/status.json'
    whole, st0 = f.read_bytes(), status.read_text()
    def gain(clipped, level):
        f.write_bytes(whole[:32] + struct.pack('<QII', int(time.time() * 1000), clipped, level) + whole[48:])
        return look()['vdl2']['gain']
    check([gain(*x) for x in ((0, 9000), (5000, 60000), (0, 600), (0, 0))] == ['ok', 'high', 'low', ''], 'the gain check')
    f.write_bytes(whole[:32] + struct.pack('<QII', int(time.time() * 1000) - 60000, 5000, 60000) + whole[48:])
    check(look()['vdl2']['gain'] == '', 'no gain check from old samples')
    f.write_bytes(whole)
    s = json.loads(st0)
    s['updated'], s['receivers'][0]['quiet'] = int(time.time()), 9000
    status.write_text(json.dumps(s))
    check(look()['vdl2']['quiet'] == 150, 'heard nothing for 150 minutes')
    status.write_text(st0)
    fid = max(json.loads(site.get('/flights/data?q=-')[1])['flights'], key=lambda r: r['messages'])['id']
    ids = lambda q: [int(x) for x in re.findall(r'<article class="msg" data-id="(\d+)"', site.get('/flights/show?id=%d%s' % (fid, q))[1])]
    every = ids('')
    db = sqlite3.connect(work / 'panel.db')
    of = lambda w: {r[0] for r in db.execute('SELECT id FROM messages WHERE flight_id = ? AND ' + w, (fid,))}
    check(len(every) > 3 and ids('&order=old') == every[::-1], "a flight's messages, oldest first")
    check(set(ids('&dir=up')) == of("direction = 'up'") and set(ids('&dir=down')) == of("direction = 'down'") != set(every), "a flight's messages by direction")
    check(set(ids('&kind=acars')) == of("kind = 'acars'") != set(every) and set(ids('&kind=x&dir=x&order=x')) == set(every), "a flight's messages by kind")
    check(set(ids('&q=' + SECRET)) == of("text LIKE '%%%s%%'" % SECRET), "a search in a flight's messages")
    gr = site.get('/messages', cookie='al1-lang=gr')[1]
    check(keys['gr']['rd_adsc'] in gr and 'Position report to' not in gr, 'plain words in Greek')
    code, body, _ = site.get('/messages/data')
    check(code == 200 and SECRET in body, 'message data for the admin')
    top = json.loads(body)['messages'][0]['id']
    check(json.loads(site.get('/messages/data?after=%d' % top)[1])['messages'] == [], 'only newer messages with after=')
    code, _, _ = site.get('/admin/settings', 'POST', {'s[gain]': '10'})
    check(site.get('/admin/settings')[0] == 200 and not (REPO / 'config/settings.local.yml').exists(), 'a settings form without a token changes nothing')


BROWSER = {'User-Agent': 'Mozilla/5.0 (Linux; Android 15; Pixel 9) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Mobile Safari/537.36'}


def app(site, wp):
    print('Phone app')
    m = json.loads(site.get('/about/manifest')[1])
    check(m['start_url'].startswith('/flights') and m['display'] == 'standalone', 'the manifest')
    for i in m['icons']:
        png = (wp / 'public' / i['src'].lstrip('/')).read_bytes()
        check('%dx%d' % struct.unpack('>II', png[16:24]) == i['sizes'], 'icon %s %s' % (i['src'], i['sizes']))
    page = site.get('/about')[1]
    check('rel="manifest"' in page and 'id="pwa-card"' in page and 'property="og:title"' in page, 'the pages name the app, and what a link to them shows')
    odd = site.get('/about', headers={'Host': 'a"><script>x'})[1]
    check('"><script>x' not in odd, 'an odd host name stays text')
    check(all(site.get(p)[0] == 200 for p in ('/sw.js', '/offline.html')), 'the service worker and the offline page')
    n = json.loads(site.get('/about/news')[1])
    check(n['state'] == 'listening' and 'first' in n and 'secret' not in json.dumps(n), 'what the notifications ask')
    out = site.get('/about/news', cookie='al1-lang=gr')[1]
    check(json.loads(out)['state'] == 'listening', 'the state is a word for scripts in every language')


def analytics(site, work, wp):
    """The visitors' part, signed out."""
    print('Analytics')
    db = sqlite3.connect(work / 'panel.db', timeout=5)
    seen = lambda: [r[0] for r in db.execute('SELECT path FROM page_views ORDER BY id')]
    db.execute('DELETE FROM page_views')
    db.commit()
    for p in ('/', '/flights?q=x', '/flights/show?id=1', '/statistics', '/flights/data', '/live/data', '/flights/show?id=999999', '/admin/login', '/about/manifest'):
        site.get(p, headers=BROWSER)
    check(seen() == ['/flights', '/flights', '/flights/show', '/statistics'], 'pages are counted, not data, admin or missing ones %s' % seen())
    site.get('/about', headers={'User-Agent': 'Googlebot/2.1'})
    site.get('/about')
    check(len(seen()) == 4, 'bots are not counted')
    row = db.execute('SELECT device, browser, lan, country, visitor FROM page_views').fetchone()
    check(row[:4] == ('phone', 'Chrome', 1, None) and re.fullmatch('[0-9a-f]{16}', row[4]), 'what is kept about a visitor %s' % (row,))
    import geoip
    geoip.build(str(work / 'geoip.sqlite'), ['8.8.8.0,8.8.8.255,US\n2a02:587::,2a02:587:ffff:ffff:ffff:ffff:ffff:ffff,GR\n'], 'test')
    php = ("chdir($argv[1] . '/public'); require '../vendor/autoload.php'; $_SERVER = ['REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => $argv[2],"
           " 'HTTP_USER_AGENT' => $argv[3], 'HTTP_REFERER' => 'https://www.example.org/x?y=1']; Lib\\Analytics::record('about', 'index');")
    for ip in ('8.8.8.8', '2a02:587::5', '9.9.9.9'):
        subprocess.run(['php', '-r', php, str(wp), ip, BROWSER['User-Agent']], check=True)
    rows = db.execute('SELECT country, lan, referrer FROM page_views ORDER BY id DESC LIMIT 3').fetchall()
    check(rows == [(None, 0, 'example.org'), ('GR', 0, 'example.org'), ('US', 0, 'example.org')], 'the countries, looked up here %s' % rows)
    check('8.8.8.8' not in '\n'.join(db.iterdump()), 'no address is kept')
    db.execute("INSERT INTO login_fails (ts, ip, user, counted) VALUES (?, '8.8.8.8', 'root', 1)", (int(time.time()),))
    db.commit()


def admin_pages(site, work):
    """Signed in."""
    print('Admin pages')
    db = sqlite3.connect(work / 'panel.db', timeout=5)
    n = db.execute('SELECT COUNT(*) FROM page_views').fetchone()[0]
    site.get('/about', headers=BROWSER)
    check(db.execute('SELECT COUNT(*) FROM page_views').fetchone()[0] == n, "the owner's own views are not counted")
    html = site.get('/admin/analytics?days=7')[1]
    check('United States' in html and 'Greece' in html and 'example.org' in html and '/flights/show' in html, 'the analytics page')
    check(site.get('/admin/analytics?days[]=7')[0] == 200, 'an odd period')
    html = site.get('/admin/security')[1]
    check('8.8.8.8' in html and 'United States' in html, 'the country of a wrong sign-in')
    log = work / 'output.log'
    log.write_text('24-12-2026 04:23:01 listen WARN : <b>first</b>\n24-12-2026 04:23:02 backup INFO : second\n')
    t = json.loads(site.get('/admin/tail')[1])
    check('<b>first</b>' in t['text'] and t['offset'] == t['size'] == log.stat().st_size, 'the log')
    with log.open('a') as f:
        f.write('more\n')
    check(json.loads(site.get('/admin/tail?offset=%d' % t['offset'])[1])['text'] == 'more\n', 'only what is new')
    log.write_text('short\n')
    t = json.loads(site.get('/admin/tail?offset=5000')[1])
    check(t['reset'] and t['text'] == 'short\n', 'a new log after the rotation')
    check(json.loads(site.get('/admin/tail?offset[]=1')[1])['text'] == 'short\n', 'an odd offset')
    log.unlink()
    check(json.loads(site.get('/admin/tail')[1])['error'] == 'missing', 'no log yet')
    log.write_text('24-12-2026 04:23:01 listen WARN : VDL2 fault: no_dongle\n24-12-2026 04:23:02 update_check INFO : Update check done\nTraceback (most recent call last):\n')
    s = json.loads(site.get('/admin/stats')[1])
    check(s['mem_total'] > s['mem_used'] > 0 and s['disk_total'] > 0 and len(s['load']) == 3 and s['uptime'] > 0, 'the state of the machine')
    check([(r['link'], r['state'], r['serial']) for r in s['receivers']] == [('vdl2', 'listening', '777'), ('acars', 'fault', '888')], 'its receivers, with their serials')
    (work / 'live/alerts.json').write_text(json.dumps({'made': int(time.time()), 'alerts': [{'key': 'disk', 'since': 1, 'text': 'The disk is <i>full</i>'}]}))
    (work / 'live/backup.json').write_text(json.dumps({'made': int(time.time()), 'ok': True, 'text': '', 'file': 'raspberry-aerolink-x-20261224-0317.tar.gz', 'size': 3000000}))
    html = site.get('/admin/log')[1]
    check('The disk is &lt;i&gt;full' in html and 'raspberry-aerolink-x-20261224-0317.tar.gz' in html, 'the problems and the last backup')
    check('full' not in Site(site.port).get('/about')[1].split('app.min')[0] or 'The disk is' not in Site(site.port).get('/about')[1], 'the problems are the admin\'s')


def status_strip(site, work, wp):
    print('Status strip')
    live, now = work / 'live', int(time.time())
    kept = {n: (live / n).read_text() for n in ('status.json', 'alerts.json', 'backup.json', 'update.json')}
    base = json.loads(kept['status.json'])
    vdl2, acars = dict(base['receivers'][0]), dict(base['receivers'][1], state='listening', reason='')
    db = sqlite3.connect(work / 'panel.db', timeout=5)
    def strip(receivers=(vdl2,), alerts=(), made=now, updated=now + 86400, backup=None, lang='en'):
        (live / 'status.json').write_text(json.dumps(dict(base, updated=updated, receivers=list(receivers), state=receivers[0]['state'] if receivers else 'starting')))
        (live / 'alerts.json').write_text(json.dumps({'made': made, 'alerts': [{'key': k, 'since': made, 'text': k + ' <i>text'} for k in alerts]}))
        (live / 'backup.json').write_text(json.dumps(backup or {'made': now, 'ok': True, 'text': '', 'file': 'x', 'size': 1}))
        html = site.get('/admin/settings', cookie='al1-lang=' + lang)[1]
        m = re.search(r'<section class="as as-(\w+)".*?</section>', html, re.S)
        if not m or BAD.search(html):
            return None, [], [], html
        return m.group(1), re.findall(r'as-tile as-(\w+)', m.group(0)), re.findall(r'<li class="as-(\w+)">.*?<a href="([^"]+)"', m.group(0), re.S), m.group(0)
    level, tiles, todo, html = strip([vdl2, acars])
    check(level == 'ok' and tiles[0] == 'ok' and len(tiles) == 4 and not todo and 'All is well' in html, 'all is well: green, four tiles, nothing to do')
    last = db.execute('SELECT level FROM messages WHERE level IS NOT NULL ORDER BY ts DESC LIMIT 1').fetchone()[0]
    check('%.1f dB' % last in html and '30-day average' in html, 'the last signal and its average')
    n = db.execute('SELECT COUNT(*) FROM messages WHERE ts > ?', (now - 3600,)).fetchone()[0]
    check('<strong>%d</strong>' % n in html and SECRET not in html, 'how many messages in the last hour, none of their text')
    paused = dict(vdl2, state='paused', reason='meteor', until=now + 600)
    level, tiles, todo, html = strip([paused])
    check((level, tiles[:1], todo) == ('ok', ['none'], []) and 'Weather satellite pass' in html, 'a satellite pass is not a problem')
    level, tiles, todo, html = strip([vdl2, dict(acars, state='fault', reason='no_dongle')])
    check((level, tiles[:1], todo) == ('warn', ['warn'], [('warn', '/admin/log')]) and 'ACARS is not receiving' in html and 'no free RTL-SDR' in html, 'one of two receivers fails: orange')
    level, tiles, todo, html = strip([dict(vdl2, state='fault', reason='<b>gone')])
    check((level, tiles[:1], todo) == ('bad', ['bad'], [('bad', '/admin/log')]) and '&lt;b&gt;gone' in html, 'nothing is received: red, with the reason')
    check(strip([vdl2], updated=now - 61)[:3:2] == ('bad', [('bad', '/admin/log')]), 'the service is not running: red')
    check(strip([dict(vdl2, state='starting')])[0] == 'ok' and strip([])[0] == 'ok', 'the service just started, as after saving: no alarm')
    check(strip(made=now - 3700, alerts=['hot'])[:3:2] == ('warn', [('warn', '/admin/log')]), 'old checks are never green, and not shown as new')
    level, _, todo, html = strip(alerts=['quiet_vdl2', 'disk', 'hot', 'power', 'cert', 'fault_vdl2', 'service', 'odd'])
    check(level == 'bad' and [t[0] for t in todo] == ['bad'] + ['warn'] * 4 and ('warn', '/live') in todo and 'quiet_vdl2 &lt;i&gt;text' in html,
          'the worst first; what is read now is not taken from the old checks')
    check(strip(backup={'made': now, 'ok': False, 'text': 'no space'})[0] == 'warn' and 'no space' in site.get('/admin/settings')[1], 'the last backup failed')
    config, old = wp / 'Config/Config.php', {'made': now - 3 * 86400, 'ok': True, 'text': ''}
    text = config.read_text()
    check('const BACKUPS = false;' in text and strip(backup=old)[0] == 'ok', 'backups are off: an old one is no problem')
    config.write_text(text.replace('const BACKUPS = false;', 'const BACKUPS = true;'))
    time.sleep(2.5)                                     # OPcache looks at a file again after 2 s
    check(strip(backup=old)[0] == 'warn', 'no backup for days')
    config.write_text(text)
    time.sleep(2.5)
    (live / 'update.json').write_text(json.dumps(dict(json.loads(kept['update.json']), status='update', latest='99.0.0')))
    level, _, todo, html = strip()
    check((level, todo) == ('ok', [('info', '/about')]) and 'v99.0.0' in html, 'an update is listed and stays green')
    (live / 'update.json').write_text(kept['update.json'])
    db.execute('CREATE TABLE was AS SELECT * FROM messages')
    db.execute('DELETE FROM messages')
    db.commit()
    level, tiles, _, html = strip()
    check(level == 'ok' and tiles[1] == 'none' and '<strong>0</strong>' in html, 'a station that has heard nothing yet')
    db.executescript('INSERT INTO messages SELECT * FROM was; DROP TABLE was;')
    for lang in LANGS:
        level, _, todo, html = strip(alerts=['quiet_vdl2', 'hot'], lang=lang)
        check(level == 'warn' and len(todo) == 2 and not re.search(r'\{\w+\}', html), 'in ' + lang)
    check(all('class="as ' not in site.get(p)[1] for p in ('/admin/log', '/admin/security', '/about', '/live')), 'only on the first page of Admin')
    for n, text in kept.items():
        (live / n).write_text(text)


class Photos(http.server.BaseHTTPRequestHandler):
    """Stands in for airport-data.com: answers by registration, and counts what it is asked"""
    asked = []

    def do_GET(self):
        q = {k: v[0] for k, v in urllib.parse.parse_qs(urllib.parse.urlparse(self.path).query).items()}
        reg = q.get('r', '')
        Photos.asked.append(q.get('m', '') + reg)              # one of the two
        at = 'https://airport-data.com/'
        good = {'image': at + 'images/aircraft/thumbnails/1.jpg', 'link': at + 'aircraft/photo/1', 'photographer': 'Ann <b>Onym'}
        code, out = {'SX-DVG': (200, {'status': 200, 'count': 1, 'data': [good]}),
                     'G-EZBZ': (200, {'status': 200, 'count': 1, 'data': [dict(good, image='https://evil.example/1.jpg')]}),
                     'D-AIPA': (200, {'status': 200, 'count': 1, 'data': [dict(good, link='javascript:alert(1)//airport-data.com/')]}),
                     'TC-JVB': (500, {})}.get(reg, (404, {'status': 404, 'error': 'Aircraft thumbnail not found.'}))
        body = json.dumps(out).encode()
        self.send_response(code)
        self.send_header('Content-Type', 'application/json')
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, *a):
        pass


def photos(site, work):
    print('Photos and FlightAware')
    db = sqlite3.connect(work / 'panel.db', timeout=5)
    flight = lambda reg: db.execute('SELECT MAX(id) FROM flights WHERE reg = ?', (reg,)).fetchone()[0]
    photo = lambda reg: json.loads(site.get('/flights/photo?id=%s' % flight(reg))[1])
    Photos.asked.clear()
    db.execute('DELETE FROM photos')
    db.commit()
    first = photo('SX-DVG')
    check(first == {'image': 'https://airport-data.com/images/aircraft/thumbnails/1.jpg', 'link': 'https://airport-data.com/aircraft/photo/1', 'author': 'Ann <b>Onym'}, 'a photo with its page and photographer')
    check(photo('SX-DVG') == first and Photos.asked == ['SX-DVG'], 'it is asked for once')
    check(photo('G-EZBZ') == {} and photo('D-AIPA') == {}, 'an address elsewhere is not used')
    check(photo('EI-DWL') == {} and photo('EI-DWL') == {} and Photos.asked.count('EI-DWL') == 1, 'no photo is remembered too')
    check(photo('TC-JVB') == {}, 'the photo site is down')
    kept = dict(db.execute('SELECT aircraft, until - strftime(\'%s\') FROM photos'))
    check(kept['TC-JVB'] <= 900 < 86400 < kept['EI-DWL'] < kept['SX-DVG'], 'and is asked again soon, not at every view')
    check(site.get('/flights/photo?id=999999')[1] == '{}' and site.get('/flights/photo')[1] == '{}', 'no such flight')
    html = site.get('/flights/show?id=%s' % flight('SX-DVG'))[1]
    check('href="https://www.flightaware.com/live/modes/4691A2/redirect"' in html and 'data-photo="' in html, 'the flight page has the link and room for the photo')
    db.execute("INSERT INTO flights (hex, flight, reg, first, last, messages) VALUES ('', 'QQ1', 'D-AIPA', 1, 1, 0), ('', 'QQ2', NULL, 1, 1, 0), ('E48C69', 'QQ3', 'D-AIPA', 1, 1, 0), ('4691A2', 'QQ4', 'SXDVG', 1, 1, 0), ('ABC123', 'QQ5', NULL, 1, 1, 0)")
    db.commit()
    number = lambda no: db.execute('SELECT id FROM flights WHERE flight = ?', (no,)).fetchone()[0]
    page = lambda no: site.get('/flights/show?id=%s' % number(no))[1]
    Photos.asked.clear()
    check(json.loads(site.get('/flights/photo?id=%s' % number('QQ4'))[1]) == first and Photos.asked == [], 'a registration sent without its hyphen is the same aircraft')
    site.get('/flights/photo?id=%s' % number('QQ5'))
    check(Photos.asked == ['ABC123'], 'the address is asked for only without a registration: it can be wrong')
    check('href="https://www.flightaware.com/resources/registration/DAIPA"' in page('QQ1'), 'without an address the link goes by the registration')
    check('flightaware.com' not in page('QQ2') and 'data-photo' not in page('QQ2'), 'nothing to look for: no link and no photo')
    check('class="ac unknown"' in page('QQ2') and 'Type unknown' in page('QQ2') and 'class="ac unknown"' in site.get('/flights?q=QQ2')[1], 'an unknown type has a dashed outline that says so')
    check('A320' in page('QQ3') and 'class="ac"' in page('QQ3'), 'an address nobody knows: the type comes from the registration')
    check([r['type'] for r in json.loads(site.get('/flights/data?q=QQ3')[1])['flights']] == ['A320'], 'in the list too')
    db.execute("DELETE FROM flights WHERE flight LIKE 'QQ_'")
    db.commit()


def statistics(site, work):
    print('Statistics')
    db = sqlite3.connect(work / 'panel.db', timeout=5)
    page = site.get('/statistics?days=7')[1]
    day0 = int(time.mktime(time.strptime(time.strftime('%Y-%m-%d', time.localtime(time.time() - 6 * 86400)), '%Y-%m-%d')))
    got = [int(x) for x in re.findall(r'data-day-messages="(\d+)"', page)]
    want = db.execute('SELECT SUM(n) FROM hourly WHERE hour >= ?', (day0,)).fetchone()[0]
    check(len(got) == 7 and sum(got) == want, 'messages per day %s of %s' % (sum(got), want))
    got = [int(x) for x in re.findall(r'data-day-flights="(\d+)"', page)]
    want = db.execute('SELECT COUNT(*) FROM flights WHERE first >= ?', (day0,)).fetchone()[0]
    check(len(got) == 7 and sum(got) == want, 'flights per day %s of %s' % (sum(got), want))
    got = [int(x) for x in re.findall(r'data-hour-messages="(\d+)"', page)]
    check(len(got) == 24 and sum(got) == db.execute('SELECT SUM(n) FROM hourly WHERE hour >= ?', (day0,)).fetchone()[0], 'the hours of the day')
    check(len(re.findall(r'data-day-messages', site.get('/statistics')[1])) == 30, 'thirty days unless asked')
    check(all(len(re.findall(r'data-day-messages', site.get('/statistics?days=' + d)[1])) == 30 for d in ('9999', 'x')) and site.get('/statistics?days[]=7')[0] == 200, 'an odd period')
    check('id="records"' in page and 'SX-DVG' in page, 'the records and the aircraft heard most')


def forged(work, wp):
    """What someone could work out without the station's own secret."""
    print('Forged sign-ins')
    php = ("chdir($argv[1] . '/public'); require '../vendor/autoload.php'; use Lib\\Security; use Config\\Config;"
           "$old = Config::ADMIN_USER . \"\\0\" . Config::ADMIN_PASS . \"\\0\" . Config::AEROLINK_HOME;"
           "$e = time() + 1000; $n = str_repeat('a', 32);"
           "$_COOKIE['al1_admin'] = $e . '.' . $n . '.' . hash_hmac('sha256', 'al1-admin|' . $e . '|' . $n, $old);"
           "echo json_encode([Security::signedIn(), Security::token() === hash_hmac('sha256', 'al1-csrf-' . gmdate('Ymd'), $old),"
           " Security::token() === Security::token()]);")
    cfg = wp / 'Config/Config.php'
    good = cfg.read_text()
    for name, text in (('with a password', good), ('without a password', good.replace("ADMIN_PASS = 'geheim-123'", "ADMIN_PASS = ''"))):
        cfg.write_text(text)
        out = subprocess.run(['php', '-r', php, str(wp)], capture_output=True, text=True).stdout
        check(out == '[false,false,true]', 'a cookie made from the login alone is refused, and the form token gives nothing away, %s %s' % (name, out))
    # even the station's own signature is worth nothing while no password is set
    php2 = ("chdir($argv[1] . '/public'); require '../vendor/autoload.php'; use Lib\\Security;"
            "$m = new ReflectionMethod('Lib\\\\Security', 'sign'); $m->setAccessible(true); $e = time() + 1000; $n = str_repeat('a', 32);"
            "$_COOKIE['al1_admin'] = $e . '.' . $n . '.' . $m->invoke(null, $e, $n); echo json_encode(Security::signedIn());")
    out = subprocess.run(['php', '-r', php2, str(wp)], capture_output=True, text=True).stdout
    check(out == 'false', 'nobody is signed in while no password is set ' + out)
    cfg.write_text(good)


def shots(site, out):
    chrome = next((c for c in ('google-chrome', 'chromium', 'chromium-browser') if shutil.which(c)), None)
    if not chrome:
        check(False, 'Chrome or Chromium for the screenshots')
        return
    out.mkdir(parents=True, exist_ok=True)
    r = subprocess.run(['node', str(REPO / 'scripts/dev/shots.js'), str(site.port), site.cookie, str(out), shutil.which(chrome)])
    check(r.returncode == 0, 'every page fits its screen, light and dark, with no script errors')


def main():
    a = argparse.ArgumentParser()
    a.add_argument('-o', default='webpanel-test-output')
    a.add_argument('-k', action='store_true')
    a.add_argument('--no-shots', action='store_true')
    a = a.parse_args()
    work = Path(tempfile.mkdtemp(prefix='al1-webtest.'))
    php = None
    try:
        wp = prepare(work)
        seed(work)
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            port = s.getsockname()[1]
        stand_in = http.server.ThreadingHTTPServer(('127.0.0.1', 0), Photos)
        threading.Thread(target=stand_in.serve_forever, daemon=True).start()
        php = subprocess.Popen(['php', '-S', '127.0.0.1:%d' % port, '-t', str(wp / 'public')], stdout=subprocess.DEVNULL,
                               stderr=open(work / 'php.log', 'w'), env=dict(os.environ, PHP_CLI_SERVER_WORKERS='4', AL1_PHOTO_API='http://127.0.0.1:%d/' % stand_in.server_port))
        for _ in range(50):
            try:
                socket.create_connection(('127.0.0.1', port), 0.2).close()
                break
            except OSError:
                time.sleep(0.1)
        site = Site(port)
        app(site, wp)
        photos(site, work)
        analytics(site, work, wp)
        statistics(site, work)
        checks(site, work)
        admin_pages(site, work)
        status_strip(site, work, wp)
        forged(work, wp)
        errors = [x for x in (work / 'php.log').read_text().splitlines() if re.search(r'PHP (Fatal|Warning|Notice|Deprecated|Parse)', x)]
        check(not errors, 'no PHP errors in the log ' + ' | '.join(errors[:3]))
        if not a.no_shots:
            shots(site, Path(a.o))
        print('%d checks failed' % len(failures) if failures else 'All web panel checks passed')
        if a.k:
            print('http://127.0.0.1:%d  (admin / geheim-123)' % port)
            php.wait()
    finally:
        if php:
            php.kill()
        shutil.rmtree(work, ignore_errors=True)
    sys.exit(1 if failures else 0)


if __name__ == '__main__':
    main()

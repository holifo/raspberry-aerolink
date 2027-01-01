import http.server, json, os, sqlite3, subprocess, sys, tarfile, tempfile, threading, time, unittest
from pathlib import Path
ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / 'scripts/tools'))


class Station(unittest.TestCase):
    """A station's folders in a home of their own, with a stand-in for sudo."""
    def setUp(self):
        self.t = tempfile.TemporaryDirectory()
        self.home = Path(self.t.name)
        self.app = self.home / 'raspberry-aerolink'
        for d in ('db', 'config'):
            (self.app / d).mkdir(parents=True)
        for d in ('scripts', 'VERSION'):
            (self.app / d).symlink_to(ROOT / d)
        for d in ('live', 'usb', 'bin'):
            (self.home / d).mkdir()
        self.db = self.app / 'db/panel.db'
        self.sql("CREATE TABLE flights (flight text); INSERT INTO flights VALUES ('A3123')")
        (self.app / 'config/settings.local.yml').write_text('gain: 33\n')
        self.log = self.home / 'output.log'
        self.log.write_text('')
        self.conf(BACKUP_DIR=self.home / 'usb', BACKUP_KEEP=2)
        self.calls = self.home / 'sudo.log'
        self.calls.write_text('')
        (self.home / 'bin/sudo').write_text('#!/bin/bash\necho "$*" >> %s\n' % self.calls)
        (self.home / 'bin/sudo').chmod(0o755)

    def tearDown(self):
        self.t.cleanup()

    def conf(self, **kw):
        v = dict(AEROLINK_HOME=self.app, AEROLINK_LOG=self.log, DB_FILE=self.db, LIVE_PATH=self.home / 'live', LOG_LEVEL='INFO', **kw)
        (self.home / '.raspberry-aerolink.conf').write_text(''.join("%s='%s'\n" % x for x in v.items()))

    def sql(self, text):
        db = sqlite3.connect(self.db)
        db.executescript(text)
        db.close()

    def flights(self):
        db = sqlite3.connect(self.db)
        r = [x[0] for x in db.execute('SELECT flight FROM flights ORDER BY rowid')]
        db.close()
        return r

    def run_script(self, name, *a, **env):
        e = dict(os.environ, HOME=str(self.home), PATH='%s:%s' % (self.home / 'bin', os.environ['PATH']), no_proxy='*', NO_PROXY='*',
                 PYTHONDONTWRITEBYTECODE='1', **{k: str(v) for k, v in env.items()})
        return subprocess.run([str(ROOT / 'scripts' / name), *map(str, a)], capture_output=True, text=True, env=e)

    def state(self, name):
        return json.loads((self.home / 'live' / name).read_text())


class Backup(Station):
    def archives(self):
        return sorted((self.home / 'usb').glob('raspberry-aerolink-*.tar.gz'))

    def test_a_backup_holds_the_database_and_the_settings_for_the_owner_only(self):
        r = self.run_script('backup.sh')
        self.assertEqual(r.returncode, 0, r.stderr)
        f, = self.archives()
        self.assertEqual(f.stat().st_mode & 0o777, 0o600)
        with tarfile.open(f) as t:
            self.assertTrue({'db/panel.db', 'config/settings.local.yml', 'BACKUP_INFO'} <= set(t.getnames()))
        self.assertTrue(self.state('backup.json')['ok'])

    def test_only_the_newest_stay(self):
        for n in range(3):
            old = self.home / 'usb' / ('raspberry-aerolink-x-2026010%d-0000.tar.gz' % (n + 1))
            old.write_text('x')
            os.utime(old, (n, n))
        (self.home / 'usb/holiday.tar.gz').write_text('mine')
        self.run_script('backup.sh')
        self.assertEqual(len(self.archives()), 2)
        self.assertIn('raspberry-aerolink-x-20260103-0000.tar.gz', [f.name for f in self.archives()])
        self.assertTrue((self.home / 'usb/holiday.tar.gz').exists())

    def test_off_without_a_folder(self):
        self.conf(BACKUP_DIR='')
        self.assertEqual(self.run_script('backup.sh').returncode, 0)
        self.assertFalse((self.home / 'live/backup.json').exists())

    def test_a_missing_stick_is_said(self):
        self.conf(BACKUP_DIR=self.home / 'nowhere', BACKUP_KEEP=2)
        self.assertEqual(self.run_script('backup.sh').returncode, 1)
        self.assertFalse(self.state('backup.json')['ok'])
        self.assertIn('ERROR', self.log.read_text())

    def test_restore_puts_both_back_and_keeps_what_was_there(self):
        self.run_script('backup.sh')
        self.sql("DELETE FROM flights; INSERT INTO flights VALUES ('NEW1')")
        (self.app / 'config/settings.local.yml').write_text('gain: 10\n')
        r = self.run_script('restore.sh', self.archives()[0], '-y')
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertEqual(self.flights(), ['A3123'])
        self.assertEqual((self.app / 'config/settings.local.yml').read_text(), 'gain: 33\n')
        self.assertEqual(len(list((self.app / 'db').glob('panel.db.before-restore-*'))), 1)
        self.assertEqual(self.calls.read_text().split('\n')[:2], ['systemctl stop al1-listen', 'systemctl start al1-listen'])

    def test_a_damaged_or_foreign_file_changes_nothing(self):
        bad = self.home / 'bad.tar.gz'
        broken = self.home / 'panel.db'
        broken.write_bytes(b'not a database' * 100)
        with tarfile.open(bad, 'w:gz') as t:
            t.add(broken, 'db/panel.db')
        for f in (bad, self.log):
            self.assertNotEqual(self.run_script('restore.sh', f, '-y').returncode, 0)
        self.assertEqual(self.flights(), ['A3123'])
        self.assertNotIn('stop', self.calls.read_text())


class Discord(Station):
    def setUp(self):
        super().setUp()
        self.posts, self.code = [], 204
        case = self

        class Hook(http.server.BaseHTTPRequestHandler):
            def do_POST(self):
                case.posts.append(json.loads(self.rfile.read(int(self.headers['Content-Length']))))
                self.send_response(case.code)
                self.end_headers()

            def log_message(self, *a):
                pass
        self.hook = http.server.HTTPServer(('127.0.0.1', 0), Hook)
        threading.Thread(target=self.hook.serve_forever, daemon=True).start()
        self.url = 'http://127.0.0.1:%d/api/webhooks/1/geheim-token' % self.hook.server_port
        self.conf(DISCORD_WEBHOOK=self.url, DISCORD_ALERTS='true', STATION_TITLE='My station')
        self.status()

    def tearDown(self):
        self.hook.shutdown()
        self.hook.server_close()
        super().tearDown()

    def status(self, age=0, **vdl2):
        r = dict({'link': 'vdl2', 'state': 'listening', 'reason': '', 'quiet': 0}, **vdl2)
        (self.home / 'live/status.json').write_text(json.dumps({'state': r['state'], 'updated': int(time.time()) - age, 'receivers': [r]}))


class Alerts(Discord):
    def check(self):
        r = self.run_script('alerts.sh')
        self.assertEqual((r.returncode, r.stderr), (0, ''))
        out = [p['content'] for p in self.posts]
        self.posts.clear()
        return out

    def keys(self):
        return [a['key'] for a in self.state('alerts.json')['alerts'] if a['key'] not in ('disk', 'hot', 'power')]

    def test_nothing_is_said_while_all_is_well(self):
        self.assertEqual(self.check(), [])
        self.assertEqual(self.keys(), [])

    def test_a_problem_is_posted_once_and_again_when_it_is_fixed(self):
        self.status(age=900)
        first = self.check()
        self.assertEqual(len(first), 1)
        self.assertIn('My station', first[0])
        self.assertIn('not running', first[0])
        self.assertEqual(self.check(), [])
        self.assertEqual(self.keys(), ['service'])
        self.status()
        self.assertIn('Fixed', self.check()[0])
        self.assertEqual(self.keys(), [])

    def test_a_faults_reason_is_not_posted(self):
        self.status(state='fault', reason='/home/pi/secret/dumpvdl2: gone')
        text, = self.check()
        self.assertIn('VDL2', text)
        self.assertNotIn('secret', text)

    def test_hours_of_silence_and_a_failed_backup_are_problems(self):
        self.status(quiet=7 * 3600)
        (self.home / 'live/backup.json').write_text(json.dumps({'ok': False, 'text': 'x is not there', 'made': 1}))
        self.check()
        self.assertEqual(sorted(self.keys()), ['backup', 'quiet_vdl2'])

    def test_a_post_that_failed_is_tried_again(self):
        self.code = 500
        self.status(age=900)
        self.assertEqual(len(self.check()), 1)
        self.code = 204
        self.assertEqual(len(self.check()), 1)
        self.assertEqual(self.check(), [])

    def test_it_is_said_again_after_a_day(self):
        self.status(age=900)
        self.check()
        f = self.home / 'live/alerts.json'
        d = json.loads(f.read_text())
        d['told']['service']['sent'] -= 86400
        f.write_text(json.dumps(d))
        self.assertIn('Still', self.check()[0])

    def test_without_discord_the_problems_are_still_known(self):
        self.conf(DISCORD_WEBHOOK=self.url, DISCORD_ALERTS='false')
        self.status(age=900)
        self.assertEqual(self.check(), [])
        self.assertEqual(self.keys(), ['service'])

    def test_the_webhook_stays_out_of_the_log(self):
        self.code = 500
        self.status(age=900)
        self.check()
        r = self.run_script('alerts.sh', 'test')
        self.assertNotEqual(r.returncode, 0)
        self.assertNotIn('geheim', self.log.read_text() + r.stdout + r.stderr)

    def test_a_test_message(self):
        self.assertEqual(self.run_script('alerts.sh', 'test').returncode, 0)
        self.assertIn('My station', self.posts[0]['content'])
        self.assertEqual(self.posts[0]['allowed_mentions'], {'parse': []})


class Countries(unittest.TestCase):
    def test_an_address_gives_its_country(self):
        import geoip
        with tempfile.TemporaryDirectory() as t:
            f = Path(t) / 'geoip.sqlite'
            self.assertEqual(geoip.build(str(f), ['8.8.8.0,8.8.8.255,US\n2a02:587::,2a02:587:ffff:ffff:ffff:ffff:ffff:ffff,GR\nbad\n'], 'test'), 2)
            look = [geoip.lookup(str(f), a) for a in ('8.8.8.8', '8.8.9.1', '::ffff:8.8.8.8', '2a02:587::1', 'x')]
            self.assertEqual(look, ['US', None, 'US', 'GR', None])

    def test_nothing_read_keeps_the_old_table(self):
        import geoip
        with tempfile.TemporaryDirectory() as t:
            f = Path(t) / 'geoip.sqlite'
            f.write_text('old')
            self.assertEqual(geoip.build(str(f), ['nonsense'], 'test'), 0)
            self.assertEqual(f.read_text(), 'old')



class Watch(Discord):
    """watch_aircraft: a post when one of them is heard"""
    def setUp(self):
        super().setUp()
        (self.app / 'webpanel').symlink_to(ROOT / 'webpanel')
        self.db.unlink()
        sys.path.insert(0, str(ROOT / 'scripts'))
        from aerolink.store import Store
        Store(self.db).close()
        self.sql("""INSERT OR REPLACE INTO aircraft (hex, reg, type, model, operator) VALUES
          ('896180', 'A6-EPA', 'B77W', 'BOEING 777-300ER', NULL), ('468001', '502', 'F16', 'F-16C', NULL), ('3C6495', 'D-AIDU', 'A321', 'AIRBUS A-321', NULL),
          ('4BAA01', 'TC-JVB', 'B738', 'BOEING 737-800', NULL), ('3C61F9', 'D-AHOY', 'F900', 'FALCON 900', NULL)""")

    def heard(self, hex_, flight, reg, age=60, dest=None):
        db = sqlite3.connect(self.db)
        t = int(time.time()) - age
        db.execute('INSERT INTO flights (hex, flight, reg, dest, first, last, messages) VALUES (?,?,?,?,?,?,1)', (hex_, flight, reg, dest, t - 60, t))
        db.commit()
        db.close()

    def watch(self, what, **conf):
        self.conf(**dict(dict(DISCORD_WEBHOOK=self.url, DISCORD_ALERTS='true', STATION_TITLE='My station', WATCH_AIRCRAFT=what), **conf))
        r = self.run_script('alerts.sh', 'watch')
        self.assertEqual((r.returncode, r.stderr), (0, ''))
        out = [p['content'] for p in self.posts]
        self.posts.clear()
        return out

    def test_each_way_to_name_one(self):
        self.heard('896180', 'EK0105', 'A6-EPA', dest='LGAV')
        self.heard('468001', None, '502')
        self.heard('3C6495', 'LH077H', 'D-AIDU')
        for what, has in (('A6-EPA', 'A6-EPA'), ('a6epa', 'A6-EPA'), ('896180', 'A6-EPA'), ('b77w', 'A6-EPA'), ('Emirates', 'A6-EPA'), ('EK105', 'A6-EPA'), ('EK*', 'A6-EPA'),
                          ('military', '502'), ('Nobody, D-AI*; XYZ', 'D-AIDU')):
            (self.home / 'live/watch.json').unlink(missing_ok=True)
            got = self.watch(what)
            self.assertEqual(len(got), 1, what)
            self.assertIn(has, got[0], what)
            self.assertEqual(got[0].count('\n'), 1, (what, got))          # the station's name and one aircraft
        (self.home / 'live/watch.json').unlink()
        self.assertIn('Athens (LGAV)', self.watch('B77W')[0])

    def test_what_is_not_watched_is_not_posted(self):
        self.heard('896180', 'EK0105', 'A6-EPA')
        self.heard('3C61F9', 'TK0001', 'D-AHOY')                    # a business jet with an airline's code is not the airline's
        self.assertEqual(self.watch('TC-JVB, A388, Turkish, *, E, helicopter'), [])

    def test_zeros_count_in_a_registration_and_a_type_but_not_in_a_flight_number(self):
        self.sql("INSERT INTO aircraft (hex, reg, type) VALUES ('A00001', 'N10004', 'A306')")
        self.heard('A00001', 'A30612', 'N10004')
        self.assertEqual(self.watch('N14, A36'), [])
        self.assertEqual(len(self.watch('A306')), 1)
        (self.home / 'live/watch.json').unlink()
        self.assertEqual(len(self.watch('A3 612')), 1)

    def test_once_a_visit_not_at_every_look(self):
        self.heard('896180', 'EK0105', 'A6-EPA')
        self.assertEqual(len(self.watch('A6-EPA')), 1)
        self.assertEqual(self.watch('A6-EPA'), [])
        f = self.home / 'live/watch.json'
        f.write_text(json.dumps({k: v - 4 * 3600 for k, v in json.loads(f.read_text()).items()}))
        self.assertEqual(len(self.watch('A6-EPA')), 1)

    def test_an_old_flight_is_no_news(self):
        self.heard('896180', 'EK0105', 'A6-EPA', age=3600)
        self.assertEqual(self.watch('A6-EPA'), [])

    def test_a_failed_watch_post_is_tried_again_and_the_webhook_stays_secret(self):
        self.heard('896180', 'EK0105', 'A6-EPA')
        self.code = 500
        self.assertEqual(len(self.watch('A6-EPA')), 1)
        self.code = 204
        self.assertEqual(len(self.watch('A6-EPA')), 1)
        self.assertNotIn('geheim', self.log.read_text())

    def test_many_at_once_are_one_short_post(self):
        for i in range(30):
            self.heard('3C6%03d' % i, 'LH%04d' % i, 'D-AB%02d' % i)
        text, = self.watch('LH*')
        self.assertLess(len(text), 2000)
        self.assertIn('+ 15', text)

    def test_nothing_watched_or_no_webhook_does_nothing(self):
        self.heard('896180', 'EK0105', 'A6-EPA')
        self.assertEqual(self.watch(''), [])
        self.assertEqual(self.watch('A6-EPA', DISCORD_WEBHOOK=''), [])
        self.assertFalse((self.home / 'live/watch.json').exists())

    def test_the_flights_page_is_linked_when_the_address_is_known(self):
        self.heard('896180', 'EK0105', 'A6-EPA')
        self.assertIn('<https://air.example.com/flights/show?id=1>', self.watch('A6-EPA', PUBLIC_HOST='air.example.com')[0])


if __name__ == '__main__':
    unittest.main()

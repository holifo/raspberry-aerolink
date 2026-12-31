import gzip, sys, tempfile, unittest
from dataclasses import replace
from pathlib import Path
ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / 'scripts'))
from aerolink.parse import parse_line
from aerolink.store import Store
from aerolink import aircraft

FIX = Path(__file__).parent / 'fixtures'
MSG = parse_line((FIX / 'acars.json').read_text())

POA = parse_line((FIX / 'poa.json').read_text())


class Base(unittest.TestCase):
    def setUp(self):
        self.t = tempfile.TemporaryDirectory()
        self.path = Path(self.t.name) / 'a.db'
        self.s = Store(self.path)

    def tearDown(self):
        self.s.close()
        self.t.cleanup()

    def one(self, sql, *a):
        return self.s.db.execute(sql, a).fetchone()


class Flights(Base):
    def test_44_minutes_same_flight_46_a_new_one(self):
        a = self.s.add(replace(MSG, ts=1000))
        b = self.s.add(replace(MSG, ts=1000 + 44 * 60))
        c = self.s.add(replace(MSG, ts=1000 + 90 * 60))
        self.assertEqual(a, b)
        self.assertNotEqual(b, c)

    def test_a_new_flight_number_starts_a_flight(self):
        a = self.s.add(replace(MSG, ts=1000))
        b = self.s.add(replace(MSG, ts=1060, flight='A30124'))
        self.assertNotEqual(a, b)

    def test_two_numbers_in_turn_are_two_flights(self):
        # RA73211, 26/12/2026: FV5961 and FV5962 every few minutes; each change was a new flight
        got = [self.s.add(replace(MSG, ts=1000 + 60 * i, flight=('FV5961', 'FV5962')[i % 2])) for i in range(6)]
        self.assertEqual((len(set(got)), got[0], got[1]), (2, got[2], got[5]))
        self.assertNotIn(self.s.add(replace(MSG, ts=1000 + 60 * 60, flight='FV5961')), got)

    def test_no_number_joins_and_a_late_number_fills_in(self):
        a = self.s.add(replace(MSG, ts=1000, flight=None, reg=None))
        b = self.s.add(replace(MSG, ts=1010))
        c = self.s.add(replace(MSG, ts=1020, flight=None, reg=None))
        self.assertEqual({a}, {b, c, a})
        self.assertEqual(tuple(self.one('SELECT flight, reg, messages FROM flights')), ('A30123', 'SX-DVG', 3))

    def classic(self, **kw):
        return replace(POA, **dict(dict(ts=1000), **kw))

    def test_classic_acars_finds_the_address_by_registration(self):
        self.s.db.execute("INSERT INTO aircraft (hex, reg, type) VALUES ('4691A2', 'SX-DVG', 'A320')")
        a = self.s.add(replace(MSG, ts=1000))
        self.assertEqual(self.s.add(self.classic(ts=1100)), a)
        self.assertEqual(tuple(self.one('SELECT COUNT(*), MIN(hex) FROM flights')), (1, '4691A2'))

    def test_classic_acars_finds_a_flight_the_database_doesnt_know(self):
        a = self.s.add(replace(MSG, ts=1000))
        self.assertEqual(self.s.add(self.classic(ts=1100)), a)

    def test_an_unknown_registration_gets_its_address_later(self):
        a = self.s.add(self.classic(flight=None))
        self.assertEqual(self.one('SELECT hex FROM flights')[0], '')
        self.assertEqual(self.s.add(self.classic(ts=1010)), a)
        self.assertEqual(self.s.add(replace(MSG, ts=1020)), a)
        self.assertEqual(tuple(self.one('SELECT hex, reg, flight, messages FROM flights')), ('4691A2', 'SX-DVG', 'A30123', 3))

    def test_two_unknown_aircraft_stay_two(self):
        self.assertNotEqual(self.s.add(self.classic(reg='XA-AAA')), self.s.add(self.classic(reg='XA-BBB')))
        self.assertNotEqual(self.s.add(self.classic(reg='XA-AAA', ts=1000 + 46 * 60)), 1)

    def test_a_clock_going_back_never_makes_a_negative_flight(self):
        self.s.add(replace(MSG, ts=5000))
        self.s.add(replace(MSG, ts=4000))
        first, last = self.one('SELECT first, last FROM flights')
        self.assertEqual((first, last), (4000, 5000))

    def test_a_far_wrong_clock_starts_a_new_flight(self):
        a = self.s.add(replace(MSG, ts=2_000_000_000))
        b = self.s.add(replace(MSG, ts=1_798_000_000))
        self.assertNotEqual(a, b)

    def test_best_level_is_the_strongest(self):
        for lv in (-30.0, -12.5, -40.0):
            self.s.add(replace(MSG, level=lv))
        self.assertEqual(self.one('SELECT best_level FROM flights')[0], -12.5)

    def test_link_frames_keep_the_flight_alive_but_arent_messages(self):
        self.s.add(replace(MSG, ts=1000))
        self.s.add(replace(MSG, ts=1500, kind='link', text=''))
        self.assertEqual(tuple(self.one('SELECT last, messages FROM flights')), (1500, 1))
        self.assertEqual(self.one('SELECT COUNT(*) FROM messages')[0], 1)

    def test_positions(self):
        x = parse_line((FIX / 'xid.json').read_text())
        self.s.add(x); self.s.add(x)
        self.assertEqual(self.one('SELECT COUNT(*) FROM positions')[0], 1)
        self.assertEqual(tuple(self.one('SELECT lat, lon, alt, coarse FROM positions')), (37.9, 23.9, 7000, 1))
        self.assertEqual(self.one('SELECT dest FROM flights')[0], 'LGAV')

    def test_a_restart_carries_the_flight_on(self):
        a = self.s.add(replace(MSG, ts=1000))
        self.s.close()
        self.s = Store(self.path)
        self.assertEqual(self.s.add(replace(MSG, ts=1100)), a)


class Rest(Base):
    def test_prune_keeps_flights_and_positions(self):
        self.s.add(replace(MSG, ts=1000, lat=36.0, lon=28.0, alt=100, coarse=False))
        self.s.add(replace(MSG, ts=40 * 86400))
        self.s.prune(41 * 86400, 30)
        self.assertEqual(self.one('SELECT COUNT(*) FROM messages')[0], 1)
        self.assertEqual(self.one('SELECT COUNT(*) FROM flights')[0], 2)
        self.assertEqual(self.one('SELECT COUNT(*) FROM positions')[0], 1)

    def test_statistics_outlive_the_messages(self):
        self.s.add(replace(MSG, ts=7200)); self.s.add(replace(MSG, ts=7300))
        self.s.prune(90 * 86400, 30)
        self.assertEqual(tuple(self.one('SELECT hour, freq, n FROM hourly')), (7200, 136975000, 2))

    def test_pauses(self):
        i = self.s.pause(100, 'meteor')
        self.s.resume(i, 900)
        self.assertEqual(tuple(self.one('SELECT start, end, reason FROM pauses')), (100, 900, 'meteor'))

    def test_open_pauses_are_closed_after_a_crash(self):
        self.s.pause(100, 'meteor')
        self.s.close_open_pauses(500)
        self.assertEqual(self.one('SELECT end FROM pauses')[0], 500)


class Aircraft(Base):
    SAMPLE = '4691A2;SX-DVG;A320;00;AIRBUS A-320;2010;Aegean Airlines;\n;;;\n4007F0;G-ABCD;B738;;BOEING 737-800;;;\nzz;bad\n'

    def test_import_and_lookup(self):
        f = Path(self.t.name) / 'a.csv.gz'
        f.write_bytes(gzip.compress(self.SAMPLE.encode()))
        self.assertEqual(aircraft.load(self.path, f, minimum=2), 2)
        self.assertEqual(self.s.lookup('4691A2'),
                         {'reg': 'SX-DVG', 'type': 'A320', 'operator': 'Aegean Airlines', 'model': 'AIRBUS A-320'})
        self.assertEqual(self.s.lookup('000000'), {})

    def test_aircraft_the_download_lacks_are_added(self):
        f = Path(self.t.name) / 'a.csv.gz'
        f.write_bytes(gzip.compress((self.SAMPLE + 'A4155F;N362SW;;00;;;SOMEBODY;\n5000A5;S5-BBV;ZZZZ;00;ELSE;;;\n').encode()))
        aircraft.load(self.path, f, minimum=2)
        self.assertEqual(self.s.lookup('A4155F')['type'], 'B733')                   # known, but without its type
        self.assertEqual(self.s.lookup('A4155F')['operator'], 'SOMEBODY')
        self.assertEqual(self.s.lookup('5000A5')['type'], 'ZZZZ')                   # the download knows better
        self.assertEqual(self.s.lookup('896703')['type'], 'A359')                   # not in it at all

    def test_a_broken_download_keeps_the_old_rows(self):
        f = Path(self.t.name) / 'a.csv.gz'
        f.write_bytes(gzip.compress(self.SAMPLE.encode()))
        aircraft.load(self.path, f, minimum=2)
        good = f.read_bytes()
        for bad in (good[:30], b'403 forbidden', gzip.compress(b'4007F0;G-ABCD;B738;;x;;;\n')):
            f.write_bytes(bad)
            with self.assertRaises(ValueError):
                aircraft.load(self.path, f, minimum=2)
            self.assertEqual(self.s.lookup('4691A2')['reg'], 'SX-DVG')

    def test_registration_from_the_database_fills_a_flight(self):
        f = Path(self.t.name) / 'a.csv.gz'
        f.write_bytes(gzip.compress(self.SAMPLE.encode()))
        aircraft.load(self.path, f, minimum=2)
        self.s.add(replace(MSG, reg=None))
        self.assertEqual(self.one('SELECT reg FROM flights')[0], 'SX-DVG')


if __name__ == '__main__':
    unittest.main()

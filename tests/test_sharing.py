import json, os, sys, tempfile, unittest
from pathlib import Path
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'scripts'))
from aerolink import sharing as S

PASS = {"serial": "777", "passes": [{"sat": "METEOR-M2 4", "start": 1000, "end": 1900}]}
DEV = [{"index": 0, "serial": "777"}, {"index": 1, "serial": "888"}]


class Base(unittest.TestCase):
    def setUp(self):
        self.t = tempfile.TemporaryDirectory()
        self.d = Path(self.t.name)

    def tearDown(self):
        self.t.cleanup()

    def put(self, name, obj):
        (self.d / name).write_text(obj if isinstance(obj, str) else json.dumps(obj))


class Decide(Base):
    def ask(self, now, serial="777", index=0, **kw):
        return S.decide(self.d, serial, index, now, **kw)

    def test_stops_two_minutes_before_a_pass_and_resumes_30_s_after(self):
        self.put('satwx-passes.json', PASS)
        self.assertTrue(self.ask(879).listen)
        d = self.ask(880)
        self.assertEqual((d.listen, d.reason, d.until), (False, 'meteor', 1930))
        self.assertFalse(self.ask(1929).listen)
        self.assertTrue(self.ask(1930).listen)

    def test_another_dongle_never_pauses(self):
        self.put('satwx-passes.json', PASS)
        self.put('satwx-live.json', {"index": "0", "start": 900, "end": 1900})
        self.assertTrue(self.ask(1500, serial="888", index=1).listen)

    def test_a_live_recording_pauses_without_a_pass_list(self):
        self.put('satwx-live.json', {"index": "0", "start": 1, "end": 5000})
        d = self.ask(100)
        self.assertEqual((d.listen, d.reason, d.until), (False, 'meteor', 5030))

    def test_a_stale_live_file_is_ignored(self):
        self.put('satwx-live.json', {"index": "0", "start": 1, "end": 5000})
        self.assertFalse(self.ask(5059).listen)
        self.assertTrue(self.ask(5061).listen)

    def test_live_file_without_an_index_counts(self):
        self.put('satwx-live.json', {"index": "-", "start": 1, "end": 5000})
        self.assertFalse(self.ask(100).listen)

    def test_broken_or_missing_pass_lists_dont_stop_it(self):
        self.assertTrue(self.ask(1500).listen)
        for bad in ('{"serial"', '', '[]', '{"serial": "777", "passes": null}',
                    '{"serial":"777","passes":[{"start":"x"}, 5]}'):
            self.put('satwx-passes.json', bad)
            self.assertTrue(self.ask(1500).listen, bad)
            self.put('satwx-live.json', {"index": "0", "start": 1, "end": 5000})
            self.assertFalse(self.ask(1500).listen, bad)
            (self.d / 'satwx-live.json').unlink()

    def test_a_pass_list_without_a_serial_counts_for_every_dongle(self):
        # Raspberry-SatWX's setting names a dongle that isn't there: it records with the one it finds
        self.put('satwx-passes.json', dict(PASS, serial=''))
        self.assertFalse(self.ask(900).listen)
        self.assertTrue(self.ask(100).listen)

    def test_our_own_hold_never_stops_us(self):
        S.hold(self.d, os.getpid(), 0, '')
        self.assertEqual((self.d / 'holds' / str(os.getpid())).read_text().split(), ['0', '-', 'aerolink'])
        self.assertTrue(self.ask(100, serial='').listen)
        S.hold(self.d, os.getpid(), 0, 'my dongle 1')
        self.assertEqual((self.d / 'holds' / str(os.getpid())).read_text().split(), ['0', 'my_dongle_1', 'aerolink'])
        self.assertTrue(self.ask(100, serial='my dongle 1').listen)

    def test_overlapping_passes_wait_for_the_last(self):
        self.put('satwx-passes.json', {"serial": "777", "passes": [
            {"start": 1000, "end": 1900}, {"start": 1800, "end": 2500}, {"start": 9000, "end": 9900}]})
        self.assertEqual(self.ask(1000).until, 2530)

    def test_a_scan_pauses(self):
        self.put('satwx-scan.json', {"index": "0", "start": 1, "end": 700})
        d = self.ask(100)
        self.assertEqual((d.listen, d.reason, d.until), (False, 'scan', 730))

    def test_a_note_left_by_a_killed_scan_is_ignored(self):
        self.put('satwx-scan.json', {"index": "0", "start": 1, "end": 700, "pid": 2 ** 22 + 1})
        self.assertTrue(self.ask(100).listen)
        self.put('satwx-scan.json', {"index": "0", "start": 1, "end": 700, "pid": os.getpid()})
        self.assertFalse(self.ask(100).listen)

    def test_downlink_passes_count_only_on_its_dongle(self):
        self.put('downlink-passes.json', {"passes": [{"start": 1000, "end": 1900}]})
        self.assertTrue(self.ask(1500).listen)
        self.put('claims-downlink.json', {"dongles": [{"role": "iss", "serial": "888"}]})
        self.assertTrue(self.ask(1500).listen)
        self.assertEqual(self.ask(1500, serial="888", index=1).reason, 'downlink')

    def test_downlink_passes_that_name_their_dongles(self):
        self.put('claims-downlink.json', {"dongles": [{"serial": "777"}, {"serial": "888"}]})
        def on(*serials):
            self.put('downlink-passes.json', {"passes": [{"start": 1000, "end": 1900, "serials": list(serials)}]})
            return self.ask(1500).listen, self.ask(1500, serial="888", index=1).listen
        self.assertEqual(on('888'), (True, False))            # 70 cm only: the 2 m dongle is free
        self.assertEqual(on('777', '888'), (False, False))
        self.assertEqual(on(), (False, False))                # it doesn't say: both wait
        self.assertEqual(on('999'), (False, False))           # that one isn't Downlink's any more: old plan
        self.put('downlink-passes.json', {"passes": [{"start": 1000, "end": 1900, "serials": "888"}]})
        self.assertFalse(self.ask(1500).listen)

    def test_a_downlink_pass_that_doesnt_borrow(self):
        self.put('claims-downlink.json', {"dongles": [{"serial": "888"}]})
        self.put('satwx-passes.json', {"serial": "777", "passes": []})
        self.put('downlink-passes.json', {"passes": [{"start": 1000, "end": 1900, "serials": ["888"]}]})
        self.assertTrue(self.ask(1500, borrows=True).listen)
        self.put('downlink-passes.json', {"passes": [{"start": 1000, "end": 1900, "serials": ["888", "777"]}]})
        self.assertFalse(self.ask(1500, borrows=True).listen)

    def test_downlink_borrowing_the_meteor_dongle(self):
        self.put('downlink-passes.json', {"passes": [{"start": 1000, "end": 1900}]})
        self.put('satwx-passes.json', {"serial": "777", "passes": []})
        self.assertEqual(self.ask(1500, borrows=True).reason, 'downlink')
        self.assertTrue(self.ask(1500, serial="888", index=1, borrows=True).listen)

    def test_someone_elses_hold_pauses(self):
        (self.d / 'holds').mkdir()
        (self.d / 'holds' / str(os.getpid())).write_text('0 777\n')
        self.assertEqual(self.ask(100).reason, 'downlink')
        self.assertTrue(self.ask(100, serial="888", index=1).listen)
        S.hold(self.d, os.getpid(), 0, '777')
        self.assertTrue(self.ask(100).listen)          # our own


class Dongle(Base):
    def test_default_is_satwx_dongle(self):
        self.put('satwx-passes.json', dict(PASS, serial='888'))
        self.assertEqual(S.choose_dongle('', DEV, self.d)['serial'], '888')

    def test_default_without_satwx_is_the_first_unclaimed(self):
        self.put('claims-downlink.json', {"dongles": [{"serial": "777"}]})
        self.assertEqual(S.choose_dongle('', DEV, self.d)['serial'], '888')
        self.put('claims-other.json', {"dongles": [{"serial": "888"}]})
        self.assertIsNone(S.choose_dongle('', DEV, self.d))

    def test_our_own_claim_doesnt_count(self):
        self.put('claims-aerolink.json', {"dongles": [{"serial": "777"}]})
        self.assertEqual(S.choose_dongle('', DEV, self.d)['serial'], '777')

    def test_a_named_dongle(self):
        self.assertEqual(S.choose_dongle('888', DEV, self.d)['index'], 1)
        self.assertIsNone(S.choose_dongle('999', DEV, self.d))

    def second(self, want='', first=0, dev=None):
        d = S.choose_second(want, DEV if dev is None else dev, self.d, first)
        return d and d['serial']

    def test_the_second_dongle(self):
        self.assertEqual((DEV[0]['serial'], self.second()), ('777', '888'))
        self.assertEqual(self.second(first=1), '777')
        self.assertIsNone(self.second(dev=DEV[:1]))
        self.assertEqual(self.second('888'), '888')
        self.assertIsNone(self.second('777'))                 # the first receiver has it

    def test_the_second_is_never_satwx_or_downlinks(self):
        (self.d / 'satwx-passes.json').write_text('{"serial": "888", "passes": []}')
        self.assertIsNone(self.second())
        self.assertIsNone(self.second('888'))                 # not even when it is asked for
        (self.d / 'satwx-passes.json').unlink()
        (self.d / 'claims-downlink.json').write_text('{"dongles": [{"role": "iss", "serial": "888"}]}')
        self.assertIsNone(self.second())

    def test_two_dongles_with_the_same_serial(self):
        dev = [{'index': 0, 'serial': '1'}, {'index': 1, 'serial': '1'}]
        self.assertEqual(S.choose_second('1', dev, self.d, 0)['index'], 1)
        self.assertEqual(S.choose_second('', dev, self.d, 0)['index'], 1)

    def test_satwx_dongle_unplugged_never_takes_downlinks(self):
        self.put('satwx-passes.json', dict(PASS, serial='555'))
        self.put('claims-downlink.json', {"dongles": [{"serial": "777"}]})
        self.assertEqual(S.choose_dongle('', DEV, self.d)['serial'], '888')


class Holds(Base):
    def test_hold_and_release(self):
        S.hold(self.d, 42, 0, '777')
        self.assertEqual((self.d / 'holds' / '42').read_text().strip(), '0 777 aerolink')
        S.release(self.d, 42)
        S.release(self.d, 42)
        self.assertFalse((self.d / 'holds' / '42').exists())

    def test_borrows_reads_downlinks_settings(self):
        f = self.d / 'conf'
        self.assertFalse(S.downlink_borrows(f))
        f.write_text("SDR_2M_DEVICE=meteor\n"); self.assertTrue(S.downlink_borrows(f))
        f.write_text("SDR_2M_DEVICE='00000002'\n"); self.assertFalse(S.downlink_borrows(f))


if __name__ == '__main__':
    unittest.main()

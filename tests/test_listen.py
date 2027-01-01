import gzip, json, os, shutil, signal, sqlite3, subprocess, sys, tempfile, time, unittest
from pathlib import Path
ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / 'scripts'))
from aerolink import listener as L


def wait(cond, secs=6):
    end = time.time() + secs
    while time.time() < end:
        r = cond()
        if r:
            return r
        time.sleep(0.05)
    return None


def alive(pid):
    try:
        with open('/proc/%d/stat' % pid) as f:
            return f.read().rsplit(')', 1)[1].split()[0] != 'Z'
    except OSError:
        return False


class Small(unittest.TestCase):
    def test_backoff(self):
        self.assertEqual([L.backoff(n) for n in range(1, 9)], [5, 10, 20, 40, 80, 160, 300, 300])

    def test_centre_stays_off_every_channel(self):
        for ch in (L.CHANNELS, [136975000], [136850000, 136875000, 136900000], [136725000, 136975000]):
            c = L.centre(ch)
            self.assertTrue(all(12500 <= abs(f - c) <= 500000 for f in ch), (ch, c))
        self.assertEqual(L.centre(L.CHANNELS), 136800000)

    def test_channels(self):
        self.assertEqual(L.channels('136.675 136.975'), [136675000, 136975000])
        self.assertEqual(L.channels(''), L.CHANNELS)
        for bad in ('136.9x', '118.0 136.975', '1 2 3', ' '.join(['136.975'] * 0 + ['136.%03d' % (n * 25) for n in range(9)])):
            with self.assertRaises(ValueError):
                L.channels(bad)
        self.assertEqual(L.acars_channels(''), [131525000, 131550000, 131725000, 131825000])
        self.assertEqual(L.acars_channels('129.125 131.125'), [129125000, 131125000])
        for bad in ('136.975', '129.125 131.850', 'x'):
            with self.assertRaises(ValueError):
                L.acars_channels(bad)

    def test_the_acars_centre_stays_off_every_channel(self):
        for ch in (L.ACARS_CHANNELS, [131725000], [131525000, 131725000, 131825000], [129125000, 131125000], [131525000, 131675000, 131825000]):
            c = L.centre(ch, L.ACARS_REACH)
            self.assertTrue(all(12500 <= abs(f - c) <= L.ACARS_REACH for f in ch), (ch, c))

    def test_raw_files_are_packed_and_old_ones_go(self):
        with tempfile.TemporaryDirectory() as t:
            t = Path(t)
            for n in ('2026-01-01.jsonl', '2026-02-10.jsonl', '2026-02-11.jsonl', 'notes.txt'):
                (t / n).write_text('x\n')
            L.tidy_raw(t, '2026-02-11', 30)
            self.assertEqual(sorted(p.name for p in t.iterdir()), ['2026-02-10.jsonl.gz', '2026-02-11.jsonl', 'notes.txt'])
            self.assertEqual(gzip.open(t / '2026-02-10.jsonl.gz').read(), b'x\n')


class Paused(unittest.TestCase):
    def test_a_pause_leaves_the_usb_bus_alone(self):
        with tempfile.TemporaryDirectory() as t:
            t = Path(t)
            for n in ('shared', 'live', 'raw'):
                (t / n).mkdir()
            lst = L.Listener({'LIVE_PATH': str(t / 'live'), 'RAW_PATH': str(t / 'raw'), 'AEROLINK_LOG': str(t / 'log'),
                              'DB_FILE': str(t / 'a.db'), 'SHARED_DIR': str(t / 'shared'), 'HOME': str(t), 'DUMPVDL2': '/bin/false'})
            asked = []
            old = L.dongles.devices
            L.dongles.devices = lambda: asked.append(1) or [{'index': 0, 'serial': '777'}]
            try:
                (t / 'shared/satwx-live.json').write_text(json.dumps({'index': '0', 'end': time.time() + 100}))
                for _ in range(5):
                    lst.step()
            finally:
                L.dongles.devices = old
                lst.store.close()
            self.assertEqual((lst.state, len(asked)), ('paused', 1))


class FullDisk(Paused):
    def test_a_pause_leaves_the_usb_bus_alone(self):
        pass

    def test_no_hold_no_listening(self):
        with tempfile.TemporaryDirectory() as t:
            t = Path(t)
            for n in ('shared', 'live', 'raw'):
                (t / n).mkdir()
            lst = L.Listener({'LIVE_PATH': str(t / 'live'), 'RAW_PATH': str(t / 'raw'), 'AEROLINK_LOG': str(t / 'log'),
                              'DB_FILE': str(t / 'a.db'), 'SHARED_DIR': str(t / 'shared'), 'HOME': str(t),
                              'DUMPVDL2': str(ROOT / 'scripts/dev/fake_dumpvdl2.py')})
            devices, hold = L.dongles.devices, L.sharing.hold
            pids = []

            def full(shared, pid, *a):
                pids.append(pid)
                raise OSError(28, 'No space left on device')
            L.dongles.devices, L.sharing.hold = lambda: [{'index': 0, 'serial': '777'}], full
            try:
                lst.step()
            finally:
                L.dongles.devices, L.sharing.hold = devices, hold
                lst.store.close()
            self.assertEqual((lst.state, lst.receivers[0].proc), ('fault', None))
            self.assertFalse(alive(pids[0]))

    def test_the_hand_over_waits_at_most_a_second_for_the_database(self):
        self.assertLessEqual(L.Listener({'LIVE_PATH': '/', 'RAW_PATH': '/', 'AEROLINK_LOG': '/dev/null', 'DB_FILE': '/'}).db_timeout, 1)


class Service(unittest.TestCase):
    def setUp(self):
        self.t = tempfile.TemporaryDirectory()
        self.d = Path(self.t.name)
        for n in ('shared', 'live', 'raw'):
            (self.d / n).mkdir()
        self.p = None

    def tearDown(self):
        if self.p and self.p.poll() is None:
            self.p.kill(); self.p.wait()
        for pid in self.decoders():
            if alive(pid):
                os.kill(pid, signal.SIGKILL)
        self.t.cleanup()

    def start(self, mode='normal', **env):
        e = dict(os.environ, AEROLINK_HOME=str(ROOT), DB_FILE=str(self.d / 'a.db'), LIVE_PATH=str(self.d / 'live'),
                 RAW_PATH=str(self.d / 'raw'), AEROLINK_LOG=str(self.d / 'log'), SHARED_DIR=str(self.d / 'shared'),
                 DUMPVDL2=str(ROOT / 'scripts/dev/fake_dumpvdl2.py'), AL1_FAKE_RTLSDR='Realtek|Blog V4|777',
                 ACARSDEC=str(ROOT / 'scripts/dev/fake_acarsdec.py'), FAKE_ACARS_LOG=str(self.d / 'acars_starts'),
                 FAKE_VDL2=mode, FAKE_VDL2_LOG=str(self.d / 'starts'), FLUSH_SECONDS='0.2', DOWNLINK_CONF='/nonexistent')
        e.update(env)
        self.p = subprocess.Popen([sys.executable, str(ROOT / 'scripts/listen.py')], env=e)

    def status(self):
        try:
            return json.loads((self.d / 'live/status.json').read_text())
        except (OSError, ValueError):
            return {}

    def starts(self):
        try:
            return [json.loads(x) for x in (self.d / 'starts').read_text().splitlines()]
        except OSError:
            return []

    def holds(self):
        h = self.d / 'shared/holds'
        return [int(p.name) for p in h.iterdir()] if h.exists() else []

    decoders = holds

    def count(self):
        try:
            c = sqlite3.connect('file:%s?mode=ro' % (self.d / 'a.db'), uri=True)
            n = c.execute('SELECT COUNT(*) FROM messages').fetchone()[0]
            c.close()
            return n
        except sqlite3.Error:
            return 0

    def live(self, end):
        (self.d / 'shared/satwx-live.json').write_text(json.dumps({"index": "0", "start": time.time(), "end": end}))

    def test_messages_reach_the_database_and_the_raw_file(self):
        self.start()
        self.assertTrue(wait(lambda: self.count() > 3))
        self.assertTrue(wait(lambda: self.status().get('last_message')))
        s = self.status()
        self.assertEqual((s['state'], s['serial']), ('listening', '777'))
        self.assertEqual((self.d / 'shared/holds' / str(self.holds()[0])).read_text().split(), ['0', '777', 'aerolink'])
        self.assertTrue(json.loads(next((self.d / 'raw').glob('*.jsonl')).read_text().splitlines()[0])['vdl2'])
        a = self.starts()[0]['argv']
        self.assertEqual(a[:2], ['--rtlsdr', '0'])
        self.assertIn('decoded:json:file:path=-', a)

    def test_a_meteor_recording_stops_it_and_it_comes_back(self):
        self.start()
        pid = wait(self.holds)[0]
        self.live(time.time() + 600)
        t = time.time()
        self.assertTrue(wait(lambda: not alive(pid), 2.5))
        self.assertLess(time.time() - t, 2)
        self.assertTrue(wait(lambda: self.status().get('state') == 'paused' and not self.holds()))
        self.assertEqual(self.status()['reason'], 'meteor')
        (self.d / 'shared/satwx-live.json').unlink()
        self.assertTrue(wait(lambda: self.status().get('state') == 'listening' and self.holds()))
        c = sqlite3.connect(self.d / 'a.db')
        self.assertTrue(wait(lambda: c.execute('SELECT 1 FROM pauses WHERE reason = "meteor" AND end IS NOT NULL').fetchone()))
        c.close()

    def spectrum(self):
        """What the service needs for the live spectrum: a library (this one does nothing) and /run/aerolink."""
        (self.d / 'run').mkdir()
        lib = self.d / 'al1-spectrum.so'
        subprocess.run(['gcc', '-shared', '-o', lib, '-x', 'c', '/dev/null'], check=True)
        return {'SPECTRUM_LIB': str(lib), 'RUNTIME_DIRECTORY': str(self.d / 'run')}

    @unittest.skipUnless(shutil.which('gcc'), 'gcc')
    def test_the_spectrum_goes_into_the_decoder_and_a_pass_still_ends_it_at_once(self):
        env = self.spectrum()
        self.start(**env)
        pid = wait(self.holds)[0]
        a = wait(self.starts)[0]
        self.assertEqual((a['preload'], a['spectrum']), (env['SPECTRUM_LIB'], str(self.d / 'run/spectrum-vdl2.bin')))
        self.live(time.time() + 600)
        self.assertTrue(wait(lambda: not alive(pid), 2.5))
        self.assertTrue(wait(lambda: self.status().get('state') == 'paused' and not self.holds()))

    @unittest.skipUnless(shutil.which('gcc'), 'gcc')
    def test_no_spectrum_when_it_is_off_or_not_built(self):
        env = self.spectrum()
        self.start(LIVE_SPECTRUM='false', **env)
        self.assertEqual([wait(self.starts)[0][k] for k in ('preload', 'spectrum')], [None, None])
        self.p.terminate(); self.p.wait()
        (self.d / 'starts').unlink()
        env['SPECTRUM_LIB'] = '/nonexistent/x.so'
        self.start(**env)
        self.assertEqual([wait(self.starts)[0][k] for k in ('preload', 'spectrum')], [None, None])

    @unittest.skipUnless(shutil.which('gcc'), 'gcc')
    def test_a_decoder_that_crashes_goes_on_without_the_spectrum(self):
        self.start('crash', BACKOFF_SCALE='0.02', **self.spectrum())
        self.assertTrue(wait(lambda: self.count() > 0))
        self.assertEqual([bool(a['spectrum']) for a in self.starts()], [True, False])
        self.assertIn('without the live spectrum', (self.d / 'log').read_text())

    def test_it_counts_how_long_it_hears_nothing(self):
        self.start('silent', QUIET_WARN='1')
        q = lambda: self.status()['receivers'][0]['quiet'] if self.status() else 0
        self.assertTrue(wait(lambda: q() >= 2, 12))
        self.assertEqual((self.d / 'log').read_text().count('has heard nothing'), 1)

    def test_hearing_something_starts_the_count_again(self):
        self.start(QUIET_WARN='1')
        self.assertTrue(wait(lambda: self.count() > 3))
        time.sleep(2.5)
        self.assertEqual(self.status()['receivers'][0]['quiet'], 0)
        self.assertNotIn('has heard nothing', (self.d / 'log').read_text())

    def test_a_stubborn_decoder_is_killed(self):
        self.start('stubborn')
        pid = wait(self.holds)[0]
        wait(lambda: self.count() > 0)
        t = time.time()
        self.live(time.time() + 600)
        self.assertTrue(wait(lambda: not alive(pid), 8))
        self.assertGreater(time.time() - t, 4)
        self.assertTrue(wait(lambda: not self.holds()))

    def test_a_failing_decoder_waits_longer_each_time(self):
        self.start('fails', BACKOFF_SCALE='0.05')
        self.assertTrue(wait(lambda: len(self.starts()) >= 4))
        ts = [s['t'] for s in self.starts()]
        gaps = [b - a for a, b in zip(ts, ts[1:])]
        self.assertGreater(gaps[2], gaps[0] * 2)
        s = self.status()
        self.assertEqual(s['state'], 'fault')
        self.assertIn('usb_claim_interface', s['reason'])
        self.assertTrue(wait(lambda: not self.holds()))       # not while the next try is on

    def test_no_dongle_is_a_fault_not_a_crash(self):
        self.start(AL1_FAKE_RTLSDR='')
        self.assertTrue(wait(lambda: self.status().get('state') == 'fault'))
        self.assertEqual(self.status()['reason'], 'no_dongle')
        self.assertIsNone(self.p.poll())

    def test_a_locked_database_loses_nothing_and_logs_once(self):
        self.start(DB_TIMEOUT='0.1')
        self.assertTrue(wait(lambda: self.count() > 0))
        c = sqlite3.connect(self.d / 'a.db', isolation_level=None, timeout=5)
        c.execute('BEGIN IMMEDIATE')
        before, starts = c.execute('SELECT COUNT(*) FROM messages').fetchone()[0], len(self.starts())
        time.sleep(2)
        self.assertEqual(len(self.starts()), starts)
        self.assertIsNone(self.p.poll())
        c.execute('ROLLBACK'); c.close()
        self.assertTrue(wait(lambda: self.count() > before + 25))
        self.assertEqual(sum('database' in x for x in (self.d / 'log').read_text().splitlines()), 1)

    def test_a_message_the_database_refuses_does_not_end_it_or_hold_up_the_others(self):
        self.start(FAKE_VDL2='odd')
        self.assertTrue(wait(lambda: self.count() > 3))
        self.assertIsNone(self.p.poll())
        self.assertEqual(len(self.starts()), 1)

    def test_stopping_the_service_leaves_nothing_behind(self):
        self.start()
        pid = wait(self.holds)[0]
        self.p.terminate()
        self.assertEqual(self.p.wait(8), 0)
        self.assertFalse(alive(pid))
        self.assertEqual(self.holds(), [])
        c = sqlite3.connect(self.d / 'a.db')
        self.assertEqual(c.execute('SELECT reason, end FROM pauses').fetchall(), [('stopped', None)])
        c.close()


class TwoReceivers(Service):
    TWO = 'Realtek|Blog V4|777;Realtek|Blog V4|888'

    def receiver(self, link):
        return next((r for r in self.status().get('receivers', []) if r['link'] == link), {})

    def hold_of(self, serial):
        h = self.d / 'shared/holds'
        for p in (h.iterdir() if h.exists() else []):
            if p.read_text().split()[1:2] == [serial]:
                return int(p.name)

    def freqs(self):
        try:
            c = sqlite3.connect('file:%s?mode=ro' % (self.d / 'a.db'), uri=True)
            r = {x[0] for x in c.execute('SELECT DISTINCT freq FROM messages')}
            c.close()
            return r
        except sqlite3.Error:
            return set()

    def test_both_decode_into_one_flight(self):
        self.start(AL1_FAKE_RTLSDR=self.TWO, ACARS_GAIN='30', ACARS_PPM='2')
        self.assertTrue(wait(lambda: self.freqs() == {136975000, 131725000}))
        c = sqlite3.connect(self.d / 'a.db')
        self.assertEqual(c.execute('SELECT COUNT(*) FROM flights').fetchone()[0], 1)
        c.close()
        self.assertTrue(wait(lambda: self.receiver('acars').get('state') == 'listening'))
        self.assertEqual((self.receiver('vdl2')['serial'], self.receiver('acars')['serial']), ('777', '888'))
        self.assertEqual({x['serial'] for x in json.loads((self.d / 'shared/claims-aerolink.json').read_text())['dongles']}, {'777', '888'})
        a = json.loads((self.d / 'acars_starts').read_text().splitlines()[0])['argv']
        self.assertEqual(a[:2], ['--rtlsdr', '1'])
        self.assertEqual(a[-4:], ['131.525', '131.550', '131.725', '131.825'])
        self.assertEqual((a[a.index('-g') + 1], a[a.index('-p') + 1]), ('30', '2'))
        self.assertIn('json:file:path=-', a)

    def test_a_pass_pauses_only_its_own_dongle(self):
        self.start(AL1_FAKE_RTLSDR=self.TWO)
        vdl2, acars = wait(lambda: self.hold_of('777')), wait(lambda: self.hold_of('888'))
        self.live(time.time() + 600)
        self.assertTrue(wait(lambda: not alive(vdl2), 2.5))
        self.assertTrue(wait(lambda: self.receiver('vdl2').get('state') == 'paused'))
        time.sleep(0.6)
        self.assertTrue(alive(acars))
        self.assertEqual((self.receiver('vdl2')['reason'], self.receiver('acars')['state'], self.status()['state']), ('meteor', 'listening', 'listening'))

    def test_one_that_fails_leaves_the_other_alone(self):
        self.start(AL1_FAKE_RTLSDR=self.TWO, FAKE_ACARS='fails')
        pid = wait(lambda: self.hold_of('777'))
        self.assertTrue(wait(lambda: self.receiver('acars').get('state') == 'fault'))
        self.assertIn('Failed to open', self.receiver('acars')['reason'])
        time.sleep(1)
        self.assertTrue(alive(pid))
        self.assertEqual(self.status()['state'], 'listening')

    def test_one_dongle_or_off_is_vdl2_only_and_no_fault(self):
        for env in ({}, {'AL1_FAKE_RTLSDR': self.TWO, 'ACARS_SDR_DEVICE': 'off'}):
            self.start(**env)
            self.assertTrue(wait(lambda: self.count() > 3))
            time.sleep(0.6)
            self.assertEqual([r['link'] for r in self.status()['receivers']], ['vdl2'])
            self.assertFalse((self.d / 'acars_starts').exists())
            self.p.terminate(); self.p.wait(8)

    def test_a_named_second_dongle_that_is_missing_is_a_fault(self):
        self.start(ACARS_SDR_DEVICE='999')
        self.assertTrue(wait(lambda: self.receiver('acars').get('reason') == 'no_dongle'))
        self.assertTrue(wait(lambda: self.status().get('state') == 'listening'))

    def test_a_dongle_named_for_acars_is_left_to_it(self):
        self.start(AL1_FAKE_RTLSDR=self.TWO, ACARS_SDR_DEVICE='777')
        self.assertTrue(wait(lambda: self.receiver('acars').get('state') == 'listening'))
        self.assertEqual((self.receiver('vdl2')['serial'], self.receiver('acars')['serial']), ('888', '777'))

    def test_stopping_ends_both(self):
        self.start(AL1_FAKE_RTLSDR=self.TWO)
        a, b = wait(lambda: self.hold_of('777')), wait(lambda: self.hold_of('888'))
        self.p.terminate()
        self.assertEqual(self.p.wait(8), 0)
        self.assertFalse(alive(a) or alive(b))
        self.assertEqual(self.holds(), [])

    def test_the_signal_of_every_channel(self):
        self.start(AL1_FAKE_RTLSDR=self.TWO, SIGNAL_SECONDS='0.2')
        def got():
            try:
                return {c['freq']: c for c in json.loads((self.d / 'live/signal.json').read_text())['channels']}
            except (OSError, ValueError):
                return {}
        self.assertTrue(wait(lambda: got().get(131725000, {}).get('n') and got().get(136975000, {}).get('n')))
        s = got()
        self.assertEqual(len(s), 12)
        self.assertEqual((s[131725000]['level'], s[131725000]['noise'], s[131725000]['link']), (-9.8, -77.1, 'acars'))
        self.assertIsNone(s[131550000]['level'])
        self.assertLessEqual(len(s[131725000]['recent']), 60)


# the tests of one receiver run once, in Service
for _n in [n for n in dir(Service) if n.startswith('test_')]:
    setattr(TwoReceivers, _n, None)


if __name__ == '__main__':
    unittest.main()

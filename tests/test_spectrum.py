"""The spectrum library (native/spectrum.c) inside a stand-in decoder with a stand-in RTL-SDR."""
import os, shutil, struct, subprocess, tempfile, unittest
from pathlib import Path
ROOT = Path(__file__).resolve().parents[1]

RTL = r'''
#include <stdint.h>
#include <math.h>
#include <stdlib.h>
typedef void (*cb_t)(unsigned char *, uint32_t, void *);
uint32_t rtlsdr_get_sample_rate(void *d) { return 1050000; }
uint32_t rtlsdr_get_center_freq(void *d) { return 136800000; }
/* 1.6 s: noise, a tone at +175 kHz (136.975 MHz) and one 20 ms burst at -75 kHz (136.725) */
int rtlsdr_read_async(void *d, cb_t cb, void *ctx, uint32_t n, uint32_t len) {
  unsigned char *b = malloc(len); double t = 0; srand(1);
  for (int k = 0; k < 11; k++) {
    for (uint32_t i = 0; i + 1 < len; i += 2, t += 1 / 1050000.0) {
      if (getenv("FAKE_LOUD")) { b[i] = k % 2 ? 255 : 0; b[i + 1] = 127 + rand() % 2; continue; }
      double a = 2 * M_PI * 175000 * t, c = 2 * M_PI * -75000 * t, on = t > 0.6 && t < 0.62 ? 30 : 0;
      b[i] = 127.5 + 30 * cos(a) + on * cos(c) + (rand() % 5 - 2);
      b[i + 1] = 127.5 + 30 * sin(a) + on * sin(c) + (rand() % 5 - 2);
    }
    cb(b, len, ctx);
  }
  free(b); return 0;
}
'''
HOST = r'''
#include <stdint.h>
#include <stdio.h>
int rtlsdr_read_async(void *, void (*)(unsigned char *, uint32_t, void *), void *, uint32_t, uint32_t);
static uint64_t sum = 0, got = 0;
static void cb(unsigned char *b, uint32_t n, void *c) { for (uint32_t i = 0; i < n; i++) sum = sum * 31 + b[i]; got += n; if (c != &sum) sum = 0; }
int main(void) { int r = rtlsdr_read_async((void *)1, cb, &sum, 15, 320000); printf("%d %llu %llu\n", r, (unsigned long long)got, (unsigned long long)sum); return 0; }
'''


def read(path):
    raw = Path(path).read_bytes()
    magic, bins, ring, rate, centre, seq, ms = struct.unpack_from('<4sIIIQQQ', raw)
    rows = [raw[64 + (i % ring) * bins:64 + (i % ring + 1) * bins] for i in range(max(0, seq - ring), seq)]
    return magic, bins, rate, centre, seq, ms, rows


@unittest.skipUnless(shutil.which('gcc'), 'gcc')
class Library(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.t = tempfile.TemporaryDirectory()
        d = cls.d = Path(cls.t.name)
        (d / 'rtl.c').write_text(RTL)
        (d / 'host.c').write_text(HOST)
        subprocess.run(['gcc', '-O2', '-shared', '-fPIC', '-o', d / 'librtlsdr.so', d / 'rtl.c', '-lm'], check=True)
        subprocess.run(['gcc', '-O2', '-o', d / 'host', d / 'host.c', '-L', d, '-lrtlsdr', '-Wl,-rpath,' + str(d)], check=True)
        subprocess.run([ROOT / 'scripts/tools/build_spectrum.sh', d / 'lib'], check=True, stdout=subprocess.DEVNULL)
        cls.lib = d / 'lib/al1-spectrum.so'
        cls.plain = cls.host()
        cls.out = cls.host(LD_PRELOAD=str(cls.lib), AL1_SPECTRUM=str(d / 's.bin'))

    @classmethod
    def tearDownClass(cls):
        cls.t.cleanup()

    @classmethod
    def host(cls, **env):
        return subprocess.run([cls.d / 'host'], env=dict(os.environ, **env), capture_output=True, text=True, check=True).stdout

    def test_the_decoder_gets_exactly_the_same_samples(self):
        self.assertEqual(self.out, self.plain)
        self.assertNotIn(' 0\n', self.plain)

    def test_the_signals_are_where_they_belong(self):
        magic, bins, rate, centre, seq, ms, rows = read(self.d / 's.bin')
        self.assertEqual((magic, bins, rate, centre), (b'AL1S', 1024, 1050000, 136800000))
        self.assertEqual(seq, 3)                                    # two a second
        at = lambda hz: round((hz - centre) / rate * bins) + bins // 2
        for n, r in enumerate(rows):
            self.assertLessEqual(min(abs(i - at(136975000)) for i in range(bins) if r[i] >= max(r) - 2), 1, n)
            floor = sorted(r)[bins // 2]
            self.assertGreater(max(r[at(136975000) - 1:at(136975000) + 2]) - floor, 60)          # half dB
        burst = [max(r[at(136725000) - 1:at(136725000) + 2]) - sorted(r)[bins // 2] for r in rows]
        self.assertGreater(burst[1], 60)                              # 20 ms is enough to be seen
        self.assertLess(max(burst[0], burst[2]), 20)
        level = rows[0][at(136975000)] / 2 - 120
        self.assertAlmostEqual(level, -12.6, delta=2)                 # 30 of 127.5 = -12.6 dB

    def level(self, path):
        return struct.unpack_from('<II', Path(path).read_bytes(), 40)

    def test_the_level_and_the_clipping_are_measured(self):
        clipped, rms = self.level(self.d / 's.bin')
        self.assertEqual(clipped, 0)
        self.assertAlmostEqual(rms / 1000, 30 / 2 ** .5, delta=2)       # of the 127.5 steps it has
        self.host(LD_PRELOAD=str(self.lib), AL1_SPECTRUM=str(self.d / 'loud.bin'), FAKE_LOUD='1')
        clipped, rms = self.level(self.d / 'loud.bin')
        self.assertAlmostEqual(clipped, 500000, delta=20000)            # every I, no Q: half, in millionths

    def test_without_a_place_to_write_nothing_changes(self):
        self.assertEqual(self.host(LD_PRELOAD=str(self.lib)), self.plain)
        self.assertEqual(self.host(LD_PRELOAD=str(self.lib), AL1_SPECTRUM='/nonexistent/x'), self.plain)

    def test_everyone_may_read_the_file(self):
        self.assertEqual((self.d / 's.bin').stat().st_mode & 0o777, 0o644)

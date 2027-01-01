import calendar, json, sys, unittest
from pathlib import Path
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'scripts'))
from aerolink import places
from aerolink.parse import parse_line

FIX = Path(__file__).parent / 'fixtures'


def ts(h, m):
    return calendar.timegm((2027, 1, 1, h, m, 0))


# the texts of scripts/dev/test_readable.php, published examples
GOOD = [
    ('H1 M1', 'POSN33225W079428,SCOOB,232933,340,ENEME,235712,FETAL,M42,003051,15857F6', (23, 30), (33.375, -79.71333, 34000)),
    ('H1 M1', 'POSN37542E023565,ATVIM', (8, 1), (37.90333, 23.94167, None)),
    ('21', 'POSN 36.214W 97.402, 248,061105,36010,25812, 94,-55,072930,KDEN', (6, 12), (36.214, -97.402, 36010)),
    ('27', 'POS01AFL1234 /08080612UUEEULLI FUEL 72 TEMP- 52 WDIR29012 WSPD 64 LATN 57.105 LONE 32.877 ETA0648 TUR ALT 35002', (6, 13), (57.105, 32.877, 35002)),
    ('H1 M1', '(POS-KLM123 -5112N00412E/061204 F360 RMK/FUEL 7.2 M0.80)', (6, 12), (51.2, 4.2, 36000)),
    ('80', '3N01 POSRPT 0123/08 MROC/KJFK .N999AV/01F 06:12 /WYP GUBAR /POS N3110.4W07702.6/FL 370/TAS 465', (6, 12), (31.17333, -77.04333, 37000)),
    ('3A', '/ETA 0905/LAT N 49.194/LON E 14.547/ALT 29999/FB 70', (1, 1), (49.194, 14.547, 29999)),
]


class Places(unittest.TestCase):
    def test_where_it_says_it_is(self):
        for label, text, at, want in GOOD:
            got = places.find(label, text, ts(*at))
            self.assertEqual((got.get('lat'), got.get('lon'), got.get('alt')), want, text)

    def test_an_old_report_is_not_where_it_is_now(self):
        for label, text, at, _ in GOOD[:1] + GOOD[2:5]:
            self.assertEqual(places.find(label, text, ts((at[0] + 2) % 24, at[1])), {}, text)
        self.assertTrue(places.find('H1', 'POSN37542E023565,ATVIM,235900', ts(0, 3)))

    def test_what_is_none_gives_none(self):
        for label, text in (('H1 M1', 'POSN37992E023565,ATVIM,080100'), ('80', 'POSITIVE BAGS 214'), ('80', 'POSN37542E023565,ATVIM'),
                            ('3A', '/LAT N 99.194/LON E 14.547/ALT 29999/'), ('H1 M1', 'POSN37542E023565,ATVIM,997100'), ('H1 M1', 'POSN00000E000000,ATVIM')):
            self.assertEqual(places.find(label, text, ts(8, 1)), {}, text)

    def line(self, up=False):
        v = json.loads((FIX / 'acars.json').read_text())
        a = v['vdl2']['avlc']
        a['acars'].update(label='H1', sublabel='M1', msg_text='POSN37542E023565,ATVIM,080100,370')
        a['acars'].pop('mfi', None)
        v['vdl2']['t']['sec'] = ts(8, 2)
        if up:
            a['src'], a['dst'] = a['dst'], a['src']
        return parse_line(json.dumps(v))

    def test_it_goes_to_the_map_from_the_aircraft_only(self):
        m = self.line()
        self.assertEqual((m.kind, m.lat, m.lon, m.alt, m.coarse), ('acars', 37.90333, 23.94167, 37000, False))
        up = self.line(up=True)
        self.assertEqual((up.direction, up.lat), ('up', None))

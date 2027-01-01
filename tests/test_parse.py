import json, sys, unittest
from pathlib import Path
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'scripts'))
from aerolink.parse import clean, parse_line, signal

FIX = Path(__file__).parent / 'fixtures'


def fix(name):
    return parse_line((FIX / (name + '.json')).read_text())


class Parse(unittest.TestCase):
    def test_a_real_recording(self):
        m = fix('bundled')
        self.assertEqual((m.hex, m.direction, m.freq, m.kind), ('A23721', 'up', 136975000, 'data'))
        self.assertAlmostEqual(m.level, -9.840716)
        self.assertTrue(m.text.startswith('TAF AMD KROC'))

    def test_acars(self):
        m = fix('acars')
        self.assertEqual((m.hex, m.direction, m.kind, m.label), ('4691A2', 'down', 'acars', 'H1'))
        self.assertEqual((m.flight, m.reg, m.ts), ('A30123', 'SX-DVG', 1000.5))
        self.assertEqual(m.text, 'POSN37542E023565,ATVIM,080100\nETA 0815')
        self.assertIsNone(m.lat)

    def test_classic_acars_has_a_registration_but_no_address(self):
        m = fix('poa')
        self.assertEqual((m.hex, m.reg, m.flight, m.direction, m.kind, m.label), (None, 'SX-DVG', 'A30123', 'down', 'acars', 'H1 DF'))
        self.assertEqual((m.ts, m.freq, m.level, m.noise), (1000.5, 131725000, -9.8, -77.1))
        m = fix('poa_up')
        self.assertEqual((m.direction, m.flight, m.text, m.freq), ('up', None, 'ATIS LGAV', 131525000))

    def test_classic_acars_carries_controllers_and_positions_too(self):
        v = json.loads((FIX / 'poa.json').read_text())
        v['libacars'] = {k: x for k, x in json.loads((FIX / 'adsc.json').read_text())['vdl2']['avlc']['acars'].items() if k == 'arinc622'}
        m = parse_line(json.dumps(v))
        self.assertEqual((m.kind, m.lat, m.alt), ('adsc', 37.90245, 31000))

    def test_classic_acars_without_a_registration_or_broken(self):
        v = json.loads((FIX / 'poa.json').read_text())
        for change in ({'tail': ''}, {'tail': None}, {'freq': 'x'}, {'timestamp': None}):
            self.assertIsNone(parse_line(json.dumps(dict(v, **change))), change)

    def test_every_frame_has_a_signal_even_a_ground_stations(self):
        self.assertEqual(signal((FIX / 'squitter.json').read_text()), (136975000, -20.0, -45.0))
        self.assertEqual(signal((FIX / 'poa.json').read_text()), (131725000, -9.8, -77.1))
        for bad in ('', '{}', '[]', '{"vdl2": 1}', '{"vdl2": {"freq": 1}}'):
            self.assertIsNone(signal(bad))

    def test_h1_keeps_its_subtype(self):
        v = json.loads((FIX / 'acars.json').read_text())
        v['vdl2']['avlc']['acars'].update(sublabel='M1')
        self.assertEqual(parse_line(json.dumps(v)).label, 'H1 M1')
        v['vdl2']['avlc']['acars'].update(mfi='B1')
        self.assertEqual(parse_line(json.dumps(v)).label, 'H1 M1/B1')

    def test_cpdlc_numbers_are_short(self):
        v = json.loads((FIX / 'cpdlc.json').read_text())
        e = v['vdl2']['avlc']['x25']['clnp']['cpdlc']['atc_uplink_message']['msg_data']['msg_elements']
        e[0]['msg_element']['data'] = {'level': {'choice': 'singleLevel', 'data': {'val': 9000.0, 'unit': ' ft'}}}
        e[1]['msg_element']['data'] = {'f': {'val': 132.7, 'unit': 'MHz'}}
        self.assertEqual(parse_line(json.dumps(v)).text, 'CLIMB TO [level] (9000 ft)\nCONTACT [unitname] [frequency] (132.7 MHz)')

    def test_acars_without_text_is_only_a_sign_of_life(self):
        m = fix('acars_nodata')
        self.assertEqual((m.kind, m.flight, m.text), ('link', 'A30123', ''))

    def test_uplink_belongs_to_the_aircraft_it_goes_to(self):
        m = fix('acars_up')
        self.assertEqual((m.hex, m.direction, m.flight), ('4691A2', 'up', None))

    def test_a_destination_that_is_none_is_left_out(self):
        for bad in ('....', 'LG', 'LGAV1', 'lgav', '1234'):
            self.assertIsNone(parse_line((FIX / 'xid.json').read_text().replace('LGAV', bad)).dest, bad)

    def test_damaged_numbers_and_text_are_no_message_or_a_clean_one(self):
        line = (FIX / 'acars.json').read_text()
        v = json.loads(line)
        for k in ('freq', 'sig_level'):
            self.assertIsNone(parse_line(json.dumps({'vdl2': dict(v['vdl2'], **{k: float('inf')})})), k)
        self.assertIsNone(parse_line(json.dumps({'vdl2': dict(v['vdl2'], t={'sec': 10 ** 30})})))
        self.assertIsNone(signal(json.dumps({'vdl2': dict(v['vdl2'], freq=float('inf'))})))
        self.assertEqual(clean('A\ud800B'), 'AB')

    def test_logon_position_is_coarse(self):
        m = fix('xid')
        self.assertEqual((m.kind, m.lat, m.lon, m.alt, m.coarse, m.dest), ('xid', 37.9, 23.9, 7000, True, 'LGAV'))

    def test_adsc_position_is_exact(self):
        m = fix('adsc')
        self.assertEqual((m.kind, m.lat, m.lon, m.alt, m.coarse), ('adsc', 37.90245, 23.98141, 31000, False))

    def test_adsc_keeps_speed_wind_and_the_next_point(self):
        v = json.loads((FIX / 'adsc.json').read_text())
        tags = v['vdl2']['avlc']['acars']['arinc622']['adsc']['tags']
        tags += [{'earth_ref_data': {'true_trk_deg': 263.671875, 'true_trk_valid': True, 'gnd_spd_kts': 516.0, 'vspd_ftmin': 0}},
                 {'air_ref_data': {'true_hdg_deg': 266.8, 'true_hdg_valid': False, 'spd_mach': 0.8555, 'vspd_ftmin': 0.0}},
                 {'meteo_data': {'wind_spd_kts': 43.5, 'wind_dir_true_deg': 46.40625, 'wind_dir_valid': True, 'temp_c': -62.75}},
                 {'predicted_route': {'next_wpt': {'lat': 36.5, 'lon': 28.1, 'alt': 36000, 'eta_sec': 840}, 'next_next_wpt': {'lat': 0.0, 'lon': 0.0, 'alt': 0}}}]
        m = parse_line(json.dumps(v))
        self.assertEqual((m.kind, m.lat), ('adsc', 37.90245))
        self.assertEqual(m.text.split('\n'), ['/ATHAXXA.ADS.SX-DVG0724', 'TRACK 263.7', 'GROUND SPEED 516', 'VERTICAL RATE 0', 'MACH 0.8555',
                                              'WIND 46.4 43.5', 'TEMPERATURE -62.75', 'NEXT 36.5 28.1 36000 840'])

    def test_broken_adsc_gives_no_position(self):
        for where, change in (('adsc', {'err': True}), ('arinc622', {'crc_ok': False})):
            v = json.loads((FIX / 'adsc.json').read_text())
            a = v['vdl2']['avlc']['acars']['arinc622']
            (a if where == 'arinc622' else a['adsc']).update(change)
            m = parse_line(json.dumps(v))
            self.assertEqual((m.kind, m.lat, m.label), ('acars', None, 'B6'), change)

    def test_adsc_request_says_how_often(self):
        v = json.loads((FIX / 'adsc.json').read_text())
        v['vdl2']['avlc']['acars']['arinc622']['adsc']['tags'] = [{'periodic_contract_req': {'contract_num': 0, 'groups': [{'report_interval': {'interval_secs': 576}}]}}]
        m = parse_line(json.dumps(v))
        self.assertEqual((m.kind, m.text), ('acars', '/ATHAXXA.ADS.SX-DVG0724\nREPORT EVERY 576'))

    def test_a_packed_message_is_opened(self):
        v = json.loads((FIX / 'acars.json').read_text())
        a = v['vdl2']['avlc']['acars']
        inner = {'label': 'H1', 'sublabel': 'DF', 'message': {'text': 'A350,000456,1,1/REP081,01,01'}}
        a.update(label='MA', msg_text='T12!<<+b/k.E', miam={'single_transfer': {'miam_core': {'version': 1, 'pdu_type': 0, 'data': {'acars': inner}}}})
        m = parse_line(json.dumps(v))
        self.assertEqual((m.kind, m.label, m.text, m.flight), ('acars', 'H1 DF', 'A350,000456,1,1/REP081,01,01', 'A30123'))
        inner['message'] = {'octet_string': [1, 2]}          # not text: as it came
        m = parse_line(json.dumps(v))
        self.assertEqual((m.label, m.text), ('MA', 'T12!<<+b/k.E'))

    def test_cpdlc_reads_like_the_controller_said_it(self):
        m = fix('cpdlc')
        self.assertEqual((m.kind, m.direction), ('cpdlc', 'up'))
        self.assertEqual(m.text, 'CLIMB TO [level] (370)\nCONTACT [unitname] [frequency]')

    def test_cpdlc_times_and_zeros(self):
        s = json.loads((FIX / 'cpdlc.json').read_text())
        el = s['vdl2']['avlc']['x25']['clnp']['cpdlc']['atc_uplink_message']['msg_data']['msg_elements']
        el[:] = [{'msg_element': {'choice_label': 'EXPECT CLIMB AT [time]', 'choice': 'uM7Time', 'data': {'time': {'hour': h, 'min': m}}}}
                 for h, m in ((1, 0), (10, 0), (0, 10))]
        el.append({'msg_element': {'choice_label': 'OFFSET [n]', 'choice': 'uM64', 'data': {'n': 0, 'flag': True}}})
        self.assertEqual(parse_line(json.dumps(s)).text, 'EXPECT CLIMB AT [time] (01:00)\nEXPECT CLIMB AT [time] (10:00)\n'
                         'EXPECT CLIMB AT [time] (00:10)\nOFFSET [n] (0)')

    def test_link_frames_and_squitters(self):
        self.assertEqual(fix('rr').kind, 'link')
        self.assertIsNone(fix('squitter'))

    def test_rubbish(self):
        for s in ('', '{', '{"vdl2":{}}', '[]', 'null', '5', '{"vdl2":{"avlc":{"src":5}}}', '{"vdl2":null}'):
            self.assertIsNone(parse_line(s), s)

    def test_impossible_positions_are_dropped(self):
        s = (FIX / 'xid.json').read_text().replace('37.9', '137.9')
        self.assertIsNone(parse_line(s).lat)
        self.assertIsNone(parse_line((FIX / 'adsc.json').read_text().replace('37.90245', '0.0').replace('23.98141', '0.0')).lat)

    def test_control_characters_go(self):
        s = (FIX / 'acars.json').read_text().replace('ATVIM', 'A\\u0003\\u001bB<b>')
        self.assertIn('AB<b>', parse_line(s).text)


if __name__ == '__main__':
    unittest.main()

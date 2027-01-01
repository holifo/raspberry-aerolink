<?php
# The sentences made from messages (webpanel/Lib/Readable.php): php scripts/dev/test_readable.php
require __DIR__ . '/../../webpanel/Lib/Readable.php';

$en = include __DIR__ . '/../../webpanel/App/Lang/en.php';
$bad = 0;
function t($what, $m, $say, $facts = array(), $lang = null) {
  global $en, $bad;
  $r = \Lib\Readable::of($m + array('kind' => 'acars', 'label' => '', 'text' => '', 'direction' => 'down', 'lat' => null, 'lon' => null, 'alt' => null), $lang ?: $en);
  $f = array();
  foreach ($r['facts'] as $x) { $f[$x[0]] = $x[1]; }
  if ($r['say'] === $say && $f === $facts) { return; }
  $bad++;
  echo "FAIL $what\n  wanted " . json_encode(array($say, $facts), JSON_UNESCAPED_UNICODE) . "\n  got    " . json_encode(array($r['say'], $f), JSON_UNESCAPED_UNICODE) . "\n";
}
$own = array($en['rd_airline']);

# positions from the flight computer
$pos = "POSN37542E023565,ATVIM,080100\nETA 0815";
t('position', array('label' => 'H1 M1', 'text' => $pos), array('Position report near ATVIM'),
  array('Position' => '37.90° N, 23.94° E', 'Time' => '08:01 UTC', 'Expected arrival' => '08:15'));
t('position, stored before the subtype was kept', array('label' => 'H1', 'text' => $pos), array('Position report near ATVIM'),
  array('Position' => '37.90° N, 23.94° E', 'Time' => '08:01 UTC', 'Expected arrival' => '08:15'));
t('position with altitude and next point', array('label' => 'H1 M1', 'text' => 'POSN33225W079428,SCOOB,232933,340,ENEME,235712,FETAL,M42,003051,15857F6'),
  array('Position report near SCOOB'),
  array('Position' => '33.38° N, 79.71° W', 'Altitude' => '34,000 ft', 'Time' => '23:29 UTC', 'Next waypoint' => 'ENEME (23:57 UTC)', 'Then' => 'FETAL', 'Temperature' => '-42 °C', 'Wind' => '3°, 51 kt'));
t('position without a waypoint', array('label' => 'H1 M1', 'text' => 'POSS10300W060300,,120000'), array('Position report'),
  array('Position' => '10.50° S, 60.50° W', 'Time' => '12:00 UTC'));
t('impossible minutes', array('label' => 'H1 M1', 'text' => 'POSN37992E023565,ATVIM,080100'), $own);
t('impossible time', array('label' => 'H1 M1', 'text' => 'POSN37542E023565,ATVIM,997100'), array('Position report near ATVIM'), array('Position' => '37.90° N, 23.94° E'));

# H1 subtypes
t('systems', array('label' => 'H1 DF', 'text' => 'A02,1,2'), array($en['rd_sys']));
t('maintenance', array('label' => 'H1 CF', 'text' => 'BLEED 1234'), array($en['rd_maint']));
t('flight plan', array('label' => 'H1 M1', 'text' => 'FPN/RI:DA:LGAV:AA:LTFM'), array($en['rd_fplan']), array('Route' => 'Athens (LGAV) → Istanbul (LTFM)'));
t('H1 from nowhere', array('label' => 'H1', 'text' => 'QWERTY'), $own);
t('POSITIVE is no position', array('label' => '80', 'text' => 'POSITIVE BAGS 214'), $own);

# air traffic services and airports
t('ATIS', array('label' => 'A9', 'text' => 'ATIS LGAV', 'direction' => 'up'), array('Airport information (ATIS): Athens (LGAV)'));
t('ATIS asked', array('label' => 'B9', 'text' => '/KLAX.TI2/024KLAXA91A1'), array('The crew asks for airport information (ATIS): Los Angeles (KLAX)'));
t('clearance', array('label' => 'A3', 'text' => 'CLD 0815', 'direction' => 'up'), array($en['rd_dcl']));
t('oceanic by its inner label', array('label' => 'H1 M1/B1', 'text' => 'x'), array($en['rd_ocl_ask']));
t('disputed label', array('label' => 'A2', 'text' => 'x'), $own);
t('cockpit printer', array('label' => 'C1', 'text' => 'GATE B14'), array($en['rd_printer']));
t('CA is no printer number', array('label' => 'CA', 'text' => 'x'), $own);

# gate and runway times
t('take-off', array('label' => 'QQ', 'text' => 'LGAVLTFM0815    0276'), array($en['rd_off']), array('Route' => 'Athens (LGAV) → Istanbul (LTFM)', 'Time' => '08:15 UTC'));
t('gate, own format', array('label' => 'QP', 'text' => 'ZZ 12 QX'), array($en['rd_out']));
t('take-off, no time', array('label' => 'QQ', 'text' => 'LGAVLTFM9915'), array($en['rd_off']), array('Route' => 'Athens (LGAV) → Istanbul (LTFM)'));

# weather
t('METAR', array('label' => '30', 'text' => 'METAR LGAV 230820Z 24012G25KT 9999 FEW025 M02/M08 Q1015', 'direction' => 'up'), array('Weather report: Athens (LGAV)'),
  array('Wind' => '240°, 12–25 kt', 'Temperature' => '-2 °C', 'Pressure' => '1015 hPa'));
t('two METARs: no single values', array('text' => "METAR LGAV 230820Z 24012KT 14/08 Q1015\nMETAR LTFM 230820Z 01002KT 09/08 Q1019"), array('Weather report: Athens (LGAV), Istanbul (LTFM)'));
t('forecast without a label', array('kind' => 'data', 'text' => 'TAF AMD KROG 081242Z 0813/1312 04012KT'), array('Weather forecast: KROG'));
t('calm, variable, inches', array('text' => 'METAR KJFK 230820Z VRB03KT 10SM 14/08 A2992'), array('Weather report: New York (KJFK)'),
  array('Wind' => '3 kt', 'Temperature' => '14 °C', 'Pressure' => '29.92 inHg'));
t('SIGMET', array('text' => 'LGGG SIGMET 2 VALID 230800/231200 LGAT-'), array($en['rd_sigmet']));
t('unknown', array('label' => '36', 'text' => '#DFB 0417 A2 /77 0031 QX'), $own);
t('arrival time in an airline message', array('label' => '80', 'text' => 'PAX 143 ETA 0815 GATE?'), $own, array('Expected arrival' => '08:15'));
t('BETA 2100 is no time', array('label' => '80', 'text' => 'BETA 2100 ETA 9900'), $own);

# controllers
$c = function ($text, $d = 'up') { return array('kind' => 'cpdlc', 'text' => $text, 'direction' => $d); };
t('climb', $c('CLIMB TO [level] (370)'), array('Climb to flight level 370 (37,000 ft)'));
t('descend, feet', $c('DESCEND TO AND MAINTAIN [altitude] (9000 ft)'), array('Descend to 9,000 ft'));
t('maintain, metres', $c('MAINTAIN [level] (8100 m)'), array('Stay at 8,100 m'));
t('stored before numbers were tidied', $c('DESCEND TO [level] (9000.0 ft)'), array('Descend to 9,000 ft'));
t('a condition is not dropped', $c('AT [position] CLIMB TO [level] (ATVIM 370)'), array('At ATVIM: Climb to flight level 370 (37,000 ft)'));
t('a block is not a level', $c('MAINTAIN [level] (350 370)'), array('MAINTAIN [level] (350 370)'));
t('several', $c("CLIMB TO [level] (370)\nCONTACT [unitname] [frequency] (LGGG center 132.7 MHz)"), array('Climb to flight level 370 (37,000 ft)', 'Contact the next controller on 132.700 MHz'));
t('contact without a value', $c('CONTACT [unitname] [frequency]'), array('CONTACT [unitname] [frequency]'));
t('direct', $c('PROCEED DIRECT TO [position] (ATVIM)'), array('Fly directly to ATVIM'));
t('squawk', $c('SQUAWK [code] (1 2 3 4)'), array('Set transponder code 1234'));
t('no such code', $c('SQUAWK [code] (1289)'), array('SQUAWK [code] (1289)'));
t('reply', $c('WILCO', 'down'), array($en['rd_c_wilco']));
t('request', $c('REQUEST CLIMB TO [level] (390)', 'down'), array('The crew asks for flight level 390 (39,000 ft)'));
t('unknown element', $c('HOLD AT [position] AS PUBLISHED MAINTAIN [level] (ATVIM 370)'), array('HOLD AT [position] AS PUBLISHED MAINTAIN [level] (ATVIM 370)'));
foreach (array(
  array('REPORT PASSING [position] (ATVIM)', 'Report when passing ATVIM'),
  array('AT TIME [time] DESCEND TO [level] (08:15 9000 ft)', 'At 08:15 UTC: Descend to 9,000 ft'),
  array('AFTER PASSING [position ATW] CLIMB TO [level] (ATVIM 370)', 'After ATVIM: Climb to flight level 370 (37,000 ft)'),
  array('AT [altitude] PROCEED DIRECT TO [position] (240 ATVIM)', 'At flight level 240 (24,000 ft): Fly directly to ATVIM'),
  array('AT [position] HOLD (ATVIM)', 'AT [position] HOLD (ATVIM)'),
  array('AT [position] CLIMB TO [level] (ATVIM)', 'AT [position] CLIMB TO [level] (ATVIM)'),
  array('CROSS [position] AT AND MAINTAIN [altitude] (ATVIM 370)', 'Cross ATVIM at flight level 370 (37,000 ft)'),
  array('CROSS [position] AT OR ABOVE [level] (ATVIM 370)', 'Cross ATVIM at flight level 370 (37,000 ft) or higher'),
  array('CROSS [position] AT OR BEFORE [time] (ATVIM 08:15)', 'Cross ATVIM at 08:15 UTC or earlier'),
  array('CROSS [position] AT [speed] (ATVIM 280 kts)', 'Cross ATVIM at 280 kt'),
  array('CROSS [position] BETWEEN [time] AND [time] (KLAX 12:00 13:30)', 'CROSS [position] BETWEEN [time] AND [time] (KLAX 12:00 13:30)'),
  array('PROCEED DIRECT TO [position] (ROSLY 41 12.3 north 70 0.6 west)', 'Fly directly to ROSLY'),
  array('CLIMB TO REACH [level] BY [time] (370 08:15)', 'Climb to flight level 370 (37,000 ft) and reach it by 08:15 UTC'),
  array('MAINTAIN BLOCK [altitude] TO [altitude] (350 370)', 'Stay between flight level 350 (35,000 ft) and flight level 370 (37,000 ft)'),
  array('MAINTAIN [speed] OR GREATER (0.78)', 'Fly at Mach 0.78 or faster'),
  array('REDUCE SPEED TO [speed] (250 kts)', 'Slow down to 250 kt'),
  array('MAINTAIN [speed] (0.0)', 'MAINTAIN [speed] (0.0)'),
  array('REQUEST [speed] (0.8)', 'The crew asks for Mach 0.80'),
  array('TURN [direction] HEADING [degrees] (left 90 deg)', 'Turn left to heading 90°'),
  array('TURN [direction] HEADING [degrees] (eitherSide 90 deg)', 'TURN [direction] HEADING [degrees] (eitherSide 90 deg)'),
  array('FLY HEADING [degrees] (400 deg)', 'FLY HEADING [degrees] (400 deg)'),
  array('OFFSET [distanceoffset] [direction] OF ROUTE (5 nm right)', 'Fly 5 NM to the right of the route'),
  array('REQUEST WEATHER DEVIATION UP TO [distance] [direction] OF ROUTE (20 nm left)', 'The crew asks to leave the route by up to 20 NM to the left because of the weather'),
  array('CLIMB AT [verticalrate] MINIMUM (1500 ft/min)', 'Climb at 1,500 ft/min or faster'),
  array('IMMEDIATELY DESCEND TO [level] (340)', 'Descend to flight level 340 (34,000 ft) at once'),
  array('RESUME OWN NAVIGATION', 'Navigate on your own again'),
  array('CONFIRM ASSIGNED ALTITUDE', 'Which level are you cleared to?'),
  array('TOP OF DESCENT [time] (08:15)', 'The descent starts at 08:15 UTC'),
  array('DUE TO WEATHER', 'Because of the weather'),
  array('NEXT DATA AUTHORITY [icaofacilitydesignation] (LTBB)', $en['rd_c_auto']),
  array('FREE TEXT (GOOD MORNING (ALL))', 'GOOD MORNING (ALL)'),
  array('[freetext] (NO CHANGE)', 'NO CHANGE'),
) as $x) { t($x[0], $c($x[0]), array($x[1])); }

# positions to controllers, log-ons
t('ADS-C', array('kind' => 'adsc', 'label' => 'B6', 'text' => '/ATHAXXA.ADS.SX-DVG07', 'lat' => 37.90245, 'lon' => 23.98141, 'alt' => 31000), array($en['rd_adsc']),
  array('Position' => '37.90° N, 23.98° E', 'Altitude' => '31,000 ft'));
t('log-on', array('kind' => 'xid', 'label' => 'XID_CMD_LE', 'text' => 'Link Establishment'), array($en['rd_x_le']));
t('log-on accepted', array('kind' => 'xid', 'label' => 'XID_RSP_LE', 'text' => 'Link Establishment Response', 'direction' => 'up'), array($en['rd_x_le_ok']));
t('odd link message', array('kind' => 'xid', 'label' => 'XID_CMD_LPM', 'text' => 'Link Parameter Modification'), array('Link Parameter Modification'));
t('nothing but bytes', array('text' => "\xff\xfe"), $own);

t('ADS-C, everything in it', array('kind' => 'adsc', 'label' => 'B6', 'text' => "/ATHAXXA.ADS.SX-DVG07\nTRACK 263.7\nGROUND SPEED 516\nVERTICAL RATE -512\nHEADING 266.8\nMACH 0.8555\nWIND 46.4 43.5\nTEMPERATURE -62.75\nNEXT 36.5 28.1 36000 840",
  'lat' => 37.90245, 'lon' => 23.98141, 'alt' => 31000), array($en['rd_adsc']),
  array('Track' => '264°', 'Ground speed' => '516 kt', 'Climb or descent' => '-512 ft/min', 'Heading' => '267°', 'Mach' => '0.86', 'Wind' => '46°, 44 kt', 'Temperature' => '-63 °C',
    'Next waypoint' => '36.50° N, 28.10° E, 36,000 ft (+14 min)', 'Position' => '37.90° N, 23.98° E', 'Altitude' => '31,000 ft'));
t('ADS-C asked for, how often', array('label' => 'A6', 'direction' => 'up', 'text' => "/ATHAXXA.ADS.SX-DVG07\nREPORT EVERY 576"), array($en['rd_adsc_ask']), array('Every' => '9 min 36 s'));

# the flight computer, by its fields; the last four characters are a checksum when they fit
t('flight plan with its waypoints', array('label' => 'H1 M1', 'text' => 'FPN/FNUAL1187/RP:DA:KSFO:AA:KPHX:F:KAYEX,N36292W120569..LOSHN,N35509W120000..BOILE,N34253W118016..BLH,N33358W114457DDFB'),
  array($en['rd_fplan']), array('Route' => 'San Francisco (KSFO) → Phoenix (KPHX)', 'Waypoints' => 'KAYEX – LOSHN – BOILE – BLH'));
t('flight plan with procedures', array('label' => 'H1 M1', 'text' => 'FPN/RI:DA:KEWR:AA:KDFW:CR:EWRDFW01(17L)..SAAME.J6.HVQ.Q68.LITTR..MEEOW..FEWWW:A:SEEVR4.FEWWW:F:VECTOR..DISCO..RIVET:AP:ILS 17L.RIVET:F:TACKEC8B5'),
  array($en['rd_fplan']), array('Route' => 'Newark (KEWR) → Dallas-Fort Worth (KDFW)', 'Arrival route' => 'SEEVR4', 'Approach' => 'ILS 17L', 'Waypoints' => 'SAAME – HVQ – LITTR – MEEOW – FEWWW – DISCO – RIVET – TACKE'));
t('flight plan cut short: the last point may be half a name', array('label' => 'H1 M1', 'text' => 'FPN/RP:DA:KSFO:AA:KPHX:F:KAYEX,N36292W120569..LOSHN,N35509W120000..BOI'),
  array($en['rd_fplan']), array('Route' => 'San Francisco (KSFO) → Phoenix (KPHX)', 'Waypoints' => 'KAYEX – LOSHN'));
t('progress', array('label' => 'H1 M1', 'text' => 'PRG/TS055901,081226/DTEGLL,27L,1215,070001,116/FNTST39JA495'), array($en['rd_progress']),
  array('Destination' => 'London Heathrow (EGLL)', 'Landing runway' => '27L', 'Expected arrival' => '07:00 UTC'));
t('winds', array('label' => 'H1 MD', 'direction' => 'up', 'text' => 'PWI/WD350,HECTO,277055,350M45.STILE,269059,350M45/DD300250067.238257052.175260040:,,,,/CB300246040.24024601751A4'), array($en['rd_winds']),
  array('Wind at FL350' => 'HECTO 277° 55 kt – STILE 269° 59 kt', 'Winds for the descent' => 'FL300 250° 67 kt – FL238 257° 52 kt – FL175 260° 40 kt', 'Winds for the climb' => 'FL300 246° 40 kt – FL240 246° 17 kt'));
t('answer', array('label' => 'H1 M1', 'text' => 'RESPWI/AC,55/TS055917,081226/DI055915,055917,055917F626'), array($en['rd_fmc_ok']));
t('received', array('label' => 'H1 M1', 'text' => 'RESREQ/AK,1158AF6'), array($en['rd_fmc_got']));
t('position asked', array('label' => 'H1 MD', 'direction' => 'up', 'text' => 'REQPOS037B'), array($en['rd_pos_ask']));
t('winds asked', array('label' => 'H1 M1', 'text' => 'REQPWI/WQ350'), array($en['rd_wind_ask']));

# faults and the A350's packed reports
t('fault', array('label' => 'H1 CF', 'text' => 'FLR/FR24030411230034583106FWC2 :NO DATA FROM GPS1 /IDECAM 2 ,ECAM 1'), array($en['rd_fault']), array('Fault' => 'FWC2 :NO DATA FROM GPS1 (11:23 UTC)'));
t('warning', array('label' => 'H1 CF', 'text' => 'WRN/PNRC12860AA07/WN24030322050027000002F/CTL ELAC 1 FAULT'), array($en['rd_warn']), array('Warning' => 'F/CTL ELAC 1 FAULT (22:05 UTC)'));
t('post-flight report', array('label' => 'H1 CF', 'text' => "MPF/               /AN.N182UW/FIAAL9794   /DM261207233600/DAKSEA/DSKPHL/WN26120801280077000006ENG 1 SHUT DOWN\n,26120801280028000006FUEL ENG 1 LP VALVE OPEN\n/FR26120801280076120006MASTER LEVER, HMU  ENG1B\n/IDEIU1FADEC"),
  array($en['rd_pfr']), array('Route' => 'Seattle–Tacoma (KSEA) → Philadelphia (KPHL)', 'Warning' => 'ENG 1 SHUT DOWN (01:28 UTC) – FUEL ENG 1 LP VALVE OPEN (01:28 UTC)', 'Fault' => 'MASTER LEVER, HMU ENG1B (01:28 UTC)'));
t('A350', array('label' => 'H1 DF', 'text' => 'A350,000456,1,1,TB000000/REP081,01,01;A06/NX,KMCO LFPG/0,7,+143400'), array($en['rd_sys']), array('Route' => 'Orlando (KMCO) → Paris Charles de Gaulle (LFPG)'));
t('A350 fault', array('label' => 'H1 DF', 'text' => 'A350,000123,1,1,TB000000/REP216,81,01;H01,216/H02,---------,----------,S0385/H03,FAILURE: TOO MUCH WASTE IN LEFT HAND TANK/A01,0'), array($en['rd_sys']), array('Fault' => 'TOO MUCH WASTE IN LEFT HAND TANK'));
t('packed and not opened', array('label' => 'MA', 'text' => 'T12!<<+b/k.E'), array($en['rd_packed']));

# clearances, airport information, load sheets, links
t('departure clearance', array('label' => 'A3', 'direction' => 'up', 'text' => "/SPLCDYA.DC1/CLD 0642 261201 EHAM PDC\n 422\nCFE90F CLRD TO EGLC OFF\n 18L VIA VALK5E\nSQUAWK 6264 NEXT FREQ\n 121.655 ATIS P\n CLRD FL060\n0A8A"), array($en['rd_dcl']),
  array('Destination' => 'London City (EGLC)', 'Take-off runway' => '18L', 'Departure route' => 'VALK5E', 'Transponder code' => '6264', 'Next frequency' => '121.655 MHz', 'ATIS letter' => 'P'));
t('oceanic clearance', array('label' => 'A1', 'direction' => 'up', 'text' => "/PIKCLYA.OC1/CLX 1020 261201 EGGX\nCLRNCE 775\nUAL902 CLRD TO KIAD VIA\nGOMUP\nRANDOM ROUTE\nFM GOMUP/1134 MNTN F360\nM080\nEND OF MESSAGE673B"), array($en['rd_ocl']),
  array('Destination' => 'Washington Dulles (KIAD)', 'Altitude' => '36,000 ft', 'Mach' => '0.80'));
t('refused', array('label' => 'A4', 'direction' => 'up', 'text' => "/WAWDLYA.FS1/FSM 1803 261130 EPWA\nSWR9GD RCD REJECTED\nERROR IN MESSAGE4700"), array($en['rd_fsm_no']), array('Time' => '18:03 UTC'));
t('taken in', array('label' => 'A4', 'direction' => 'up', 'text' => "/WAWDLYA.FS1/FSM 1803 261130 EPWA\nSWR9GD RCD RECEIVED\nREQUEST BEING PROCESSED\nSTANDBY4700"), array($en['rd_fsm_ok']), array('Time' => '18:03 UTC'));
t('ATIS with its values', array('label' => 'A9', 'direction' => 'up', 'text' => "/SOFATYA.TI2/LBSF ATIS J 1300Z\nEXP ILS Z APPROACH ARR RWY27 DEP RWY27\nRCR\nRWY 09 AT TIME 0946\nTMS3 DPMS7 QNH 1032HPA TREND NOSIG\nCONFIRM ATIS J\n69C8"), array('Airport information (ATIS): Sofia (LBSF)'),
  array('ATIS letter' => 'J', 'Landing runway' => '27', 'Take-off runway' => '27', 'Temperature' => '-3 °C', 'Pressure' => '1032 hPa'));
t('ATIS of an airport that is not on the short list', array('label' => 'A9', 'direction' => 'up', 'text' => "/BGOATYA.TI2/ENVA DEP ATIS G 0550Z"), array('Airport information (ATIS): Trondheim (ENVA)'), array('ATIS letter' => 'G'));
t('load sheet', array('label' => 'C1', 'direction' => 'up', 'text' => "001A LOADSHEET PRELIM 1732\nAY061/21 21NOV26\nZFW 185363  MAX 195700\nTOF  83800\nTOW 269163  MAX 275000  L\nTIF  76319\nLAW 192844  MAX 207000\nPAX/43/23/209 TTL 278\nALL WEIGHTS IN KGS"), array($en['rd_load_p']),
  array('Passengers' => '278', 'Weight without fuel' => '185,363 kg', 'Fuel at take-off' => '83,800 kg', 'Take-off weight' => '269,163 kg', 'Landing weight' => '192,844 kg'));
t('load sheet, no unit said', array('label' => 'C1', 'direction' => 'up', 'text' => "LOADSHEET FINAL 1732\nTOW 269163  MAX 275000"), array($en['rd_load_f']), array('Take-off weight' => '269,163'));
t('links', array('label' => 'SA', 'text' => '0EV123324V2S'), array($en['rd_link']), array('Connected by' => 'VHF ACARS', 'Time' => '12:33 UTC', 'Also available' => 'VDL2, Satcom'));
t('link lost', array('label' => 'SA', 'text' => '0L2123324V/x'), array($en['rd_link']), array('Connection lost' => 'VDL2', 'Time' => '12:33 UTC', 'Also available' => 'VHF ACARS'));

# airlines' formats that say themselves what each value is
t('16', array('label' => '16', 'text' => '061814,37010,0912, 204,N 47.512 E 3.284'), array('Position report'), array('Position' => '47.51° N, 3.28° E', 'Altitude' => '37,010 ft', 'Time' => '06:18 UTC', 'Expected arrival' => '09:12 UTC'));
t('21', array('label' => '21', 'text' => 'POSN 36.214W 97.402, 248,061105,36010,25812, 94,-55,072930,KDEN'), array('Position report'),
  array('Position' => '36.21° N, 97.40° W', 'Altitude' => '36,010 ft', 'Time' => '06:11 UTC', 'Temperature' => '-55 °C', 'Expected arrival' => '07:29 UTC', 'Destination' => 'Denver (KDEN)'));
t('27', array('label' => '27', 'text' => 'POS01AFL1234 /08080612UUEEULLI FUEL 72 TEMP- 52 WDIR29012 WSPD 64 LATN 57.105 LONE 32.877 ETA0648 TUR ALT 35002'), array('Position report'),
  array('Route' => 'Moscow Sheremetyevo (UUEE) → Saint Petersburg (ULLI)', 'Position' => '57.10° N, 32.88° E', 'Altitude' => '35,002 ft', 'Time' => '06:12 UTC', 'Temperature' => '-52 °C', 'Wind' => '290°, 64 kt', 'Expected arrival' => '06:48 UTC'));
t('(POS', array('label' => 'H1 M1', 'text' => '(POS-KLM123 -5112N00412E/061204 F360 RMK/FUEL 7.2 M0.80)'), array('Position report'), array('Position' => '51.20° N, 4.20° E', 'Altitude' => '36,000 ft', 'Time' => '06:12 UTC', 'Mach' => '0.80'));
t('80', array('label' => '80', 'text' => '3N01 POSRPT 0123/08 MROC/KJFK .N999AV/01F 06:12 /WYP GUBAR /NWYP SAVVY /HDG 041/MCH 788 /POS N3110.4W07702.6/FL 370/TAS 465/SAT -052 /SWND 088/DWND 262/FOB N006120/ETA 08:05.3'), array('Position report near GUBAR'),
  array('Route' => 'San José (MROC) → New York (KJFK)', 'Position' => '31.17° N, 77.04° W', 'Altitude' => '37,000 ft', 'Next waypoint' => 'SAVVY', 'Temperature' => '-52 °C', 'Wind' => '262°, 88 kt', 'Expected arrival' => '08:05 UTC'));
t('impossible place', array('label' => '16', 'text' => '061814,37010,0912, 204,N 97.512 E 3.284'), $own);
t('landed', array('label' => '23', 'text' => 'ONN01YX4501/08080557KORDKMSN055718 35'), array($en['rd_on']), array('Route' => 'Chicago (KORD) → Madison (KMSN)', 'Time' => '05:57 UTC'));
t('landed, another airline', array('label' => '14', 'text' => "INN01UAE179    /21211019OMDBEPWA\n1017 1761011"), array($en['rd_in']), array('Route' => 'Dubai (OMDB) → Warsaw (EPWA)', 'Time' => '10:17 UTC'));
t('80, written differently', array('label' => '80', 'text' => "3N01 POSRPT 5891/04 KIAH/MMGL .XA-VOI\n/POS N29395W095133/ALT +15608/MCH 558/FOB 0100/ETA 0410"), array('Position report'),
  array('Route' => 'Houston George Bush Intercontinental (KIAH) → Guadalajara (MMGL)', 'Position' => '29.66° N, 95.22° W', 'Altitude' => '15,608 ft', 'Expected arrival' => '04:10 UTC'));
t('3A', array('label' => '3A', 'text' => '/ETA 0905/LAT N 49.194/LON E 14.547/ALT 29999/FB 70'), array('Position report'), array('Position' => '49.19° N, 14.55° E', 'Altitude' => '29,999 ft', 'Expected arrival' => '09:05 UTC'));
t('1L', array('label' => '1L', 'text' => '000000070LOWW,KEWR,0932,1744,N 49.223,E 12.038,0659'), array('Position report'), array('Route' => 'Vienna (LOWW) → Newark (KEWR)', 'Position' => '49.22° N, 12.04° E'));
t('A320 family', array('label' => 'H1 DF', 'text' => 'A320,012345,1,1,TB000000/REP286,00,00,4//WX02EN08LGAVLGRP'), array($en['rd_sys']));
t('A319 engine report', array('label' => 'H1 DF', 'text' => 'A01/A31901,1,1/CCN712US,NOV30,151054,LGAV,LGIR,2218/C106,00438'), array($en['rd_sys']), array('Route' => 'Athens (LGAV) → Heraklion (LGIR)'));
t('measured on the way', array('label' => 'H2', 'text' => '02E20HEGNLKPRN40359E02208116253601M627259020G    QN41179E02134316323599M617247037G'), array($en['rd_air']), array('Route' => 'Hurghada (HEGN) → Prague (LKPR)'));
t('clearance inside H1', array('label' => 'H1', 'text' => "CLD 0642 261201 EHAM PDC\n 422\nCFE90F CLRD TO EGLC OFF\n 18L VIA VALK5E\nSQUAWK 6264"), array($en['rd_dcl']), array('Destination' => 'London City (EGLC)', 'Take-off runway' => '18L', 'Departure route' => 'VALK5E', 'Transponder code' => '6264'));
t('Finnair', array('label' => '12', 'text' => '/AY1173/OFF01/081226/EFHK/EPKK//2JK0 0601/71/0151/0000/'), array($en['rd_off']), array('Route' => 'Helsinki (EFHK) → Krakow (EPKK)', 'Time' => '06:01 UTC'));

# every language makes a sentence of everything
foreach (glob(__DIR__ . '/../../webpanel/App/Lang/*.php') as $f) {
  $l = include $f;
  foreach ($en as $k => $v) {
    if (strpos($k, 'rd_') !== 0 || empty($l[$k])) { continue; }
    preg_match_all('/\{\w+\}/', $v, $a); preg_match_all('/\{\w+\}/', $l[$k], $b);
    sort($a[0]); sort($b[0]);
    if ($a[0] !== $b[0]) { $bad++; echo 'FAIL ' . basename($f) . " $k has other values than in English\n"; }
  }
  foreach ($en as $k => $v) { if (strpos($k, 'rd_') === 0 && empty($l[$k])) { $bad++; echo 'FAIL ' . basename($f) . " has no $k\n"; } }
}
echo $bad ? "readable messages: $bad failed\n" : "readable messages: passed\n";
exit($bad ? 1 : 0);

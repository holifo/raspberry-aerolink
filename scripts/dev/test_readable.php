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
  array('Position' => '33.38° N, 79.71° W', 'Altitude' => '34,000 ft', 'Time' => '23:29 UTC', 'Next waypoint' => 'ENEME (23:57 UTC)'));
t('position without a waypoint', array('label' => 'H1 M1', 'text' => 'POSS10300W060300,,120000'), array('Position report'),
  array('Position' => '10.50° S, 60.50° W', 'Time' => '12:00 UTC'));
t('impossible minutes', array('label' => 'H1 M1', 'text' => 'POSN37992E023565,ATVIM,080100'), $own);
t('impossible time', array('label' => 'H1 M1', 'text' => 'POSN37542E023565,ATVIM,997100'), array('Position report near ATVIM'), array('Position' => '37.90° N, 23.94° E'));

# H1 subtypes
t('systems', array('label' => 'H1 DF', 'text' => 'A02,1,2'), array($en['rd_sys']));
t('maintenance', array('label' => 'H1 CF', 'text' => 'FLR/FR1234'), array($en['rd_maint']));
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
t('a condition is not dropped', $c('AT [position] CLIMB TO [level] (ATVIM 370)'), array('AT [position] CLIMB TO [level] (ATVIM 370)'));
t('a block is not a level', $c('MAINTAIN [level] (350 370)'), array('MAINTAIN [level] (350 370)'));
t('several', $c("CLIMB TO [level] (370)\nCONTACT [unitname] [frequency] (LGGG center 132.7 MHz)"), array('Climb to flight level 370 (37,000 ft)', 'Contact the next controller on 132.700 MHz'));
t('contact without a value', $c('CONTACT [unitname] [frequency]'), array('CONTACT [unitname] [frequency]'));
t('direct', $c('PROCEED DIRECT TO [position] (ATVIM)'), array('Fly directly to ATVIM'));
t('squawk', $c('SQUAWK [code] (1 2 3 4)'), array('Set transponder code 1234'));
t('no such code', $c('SQUAWK [code] (1289)'), array('SQUAWK [code] (1289)'));
t('reply', $c('WILCO', 'down'), array($en['rd_c_wilco']));
t('request', $c('REQUEST CLIMB TO [level] (390)', 'down'), array('The crew asks for flight level 390 (39,000 ft)'));
t('unknown element', $c('REPORT PASSING [position] (ATVIM)'), array('REPORT PASSING [position] (ATVIM)'));

# positions to controllers, log-ons
t('ADS-C', array('kind' => 'adsc', 'label' => 'B6', 'text' => '/ATHAXXA.ADS.SX-DVG07', 'lat' => 37.90245, 'lon' => 23.98141, 'alt' => 31000), array($en['rd_adsc']),
  array('Position' => '37.90° N, 23.98° E', 'Altitude' => '31,000 ft'));
t('log-on', array('kind' => 'xid', 'label' => 'XID_CMD_LE', 'text' => 'Link Establishment'), array($en['rd_x_le']));
t('log-on accepted', array('kind' => 'xid', 'label' => 'XID_RSP_LE', 'text' => 'Link Establishment Response', 'direction' => 'up'), array($en['rd_x_le_ok']));
t('odd link message', array('kind' => 'xid', 'label' => 'XID_CMD_LPM', 'text' => 'Link Parameter Modification'), array('Link Parameter Modification'));
t('nothing but bytes', array('text' => "\xff\xfe"), $own);

# every language makes a sentence of everything
foreach (glob(__DIR__ . '/../../webpanel/App/Lang/*.php') as $f) {
  $l = include $f;
  foreach ($en as $k => $v) { if (strpos($k, 'rd_') === 0 && empty($l[$k])) { $bad++; echo 'FAIL ' . basename($f) . " has no $k\n"; } }
}
echo $bad ? "readable messages: $bad failed\n" : "readable messages: passed\n";
exit($bad ? 1 : 0);

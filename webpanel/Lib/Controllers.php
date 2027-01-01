<?php

namespace Lib;

# What controllers and pilots send each other (CPDLC), one element at a time: 'CLIMB TO [level] (370)'.
# An element is replaced only when all of it is known and every value reads as what it has to be; anything
# else is shown as sent, so that no condition gets lost.
class Controllers {
  # the two decoders and the two standards (FANS 1/A, ATN) write the same thing in different words => one of them
  const SAME = array(
    '/\[(?:altitude|level)\]/' => '[level]', '/\[position(?:R| ATW| ground air)?\]/' => '[position]',
    '/\[(?:time|RTA timesec)\]/' => '[time]', '/\b(AT|AFTER) TIME \[time\]/' => '$1 [time]',
    '/\bBEFORE (?:TIME \[time\]|PASSING \[position\])$/' => 'BY [when]', '/\bBY \[(?:time|position)\]$/' => 'BY [when]',
    '/\[(?:icao)?unit ?name(?:R)?\]/' => '[unit]', '/\(?\[frequencyR?\]\)?/' => '[freq]',
    '/\[distance(?: ?offset|R)?\] ?\[direction(?: side)?\]/' => '[distance] [side]', '/\[direction(?: side)?\]/' => '[side]',
    '/\[vertical ?rate\]/' => '[rate]', '/\[(?:beacon)?code\]/' => '[code]',
    '/^(CLIMB|DESCEND) TO AND MAINTAIN /' => '$1 TO ', '/ AT AND MAINTAIN \[level\]/' => ' AT [level]',
    '/ MINIMUM$/' => ' OR GREATER', '/ MAXIMUM$/' => ' OR LESS', '/ALTITUDE$/' => 'LEVEL',
    '/^EXPEDITE DESCENT TO/' => 'EXPEDITE DESCEND TO', '/^NEXT DATA AUTHORITY .*$/' => 'NEXT DATA AUTHORITY',
  );
  # element => text (rd_c_*), the values in it. A * in the text's name is the side: l or r
  const SAID = array(
    'CLIMB TO [level]' => array('climb', 'level'), 'DESCEND TO [level]' => array('desc', 'level'), 'MAINTAIN [level]' => array('keep', 'level'),
    'EXPEDITE CLIMB TO [level]' => array('climb_fast', 'level'), 'EXPEDITE DESCEND TO [level]' => array('desc_fast', 'level'),
    'IMMEDIATELY CLIMB TO [level]' => array('climb_now', 'level'), 'IMMEDIATELY DESCEND TO [level]' => array('desc_now', 'level'),
    'CLIMB TO REACH [level] BY [when]' => array('climb_by', 'level when'), 'DESCEND TO REACH [level] BY [when]' => array('desc_by', 'level when'),
    'CLIMB AT [rate] OR GREATER' => array('climb_min', 'rate'), 'CLIMB AT [rate] OR LESS' => array('climb_max', 'rate'),
    'DESCEND AT [rate] OR GREATER' => array('desc_min', 'rate'), 'DESCEND AT [rate] OR LESS' => array('desc_max', 'rate'),
    'MAINTAIN BLOCK [level] TO [level]' => array('block', 'level level'),
    'EXPECT [level]' => array('exp_level', 'level'), 'EXPECT DIRECT TO [position]' => array('exp_direct', 'point'),
    'EXPECT CLIMB AT [time]' => array('exp_climb', 'time'), 'EXPECT CLIMB AT [position]' => array('exp_climb', 'point'),
    'EXPECT HIGHER AT [time]' => array('exp_climb', 'time'), 'EXPECT HIGHER AT [position]' => array('exp_climb', 'point'),
    'EXPECT DESCENT AT [time]' => array('exp_desc', 'time'), 'EXPECT DESCENT AT [position]' => array('exp_desc', 'point'),
    'EXPECT LOWER AT [time]' => array('exp_desc', 'time'), 'EXPECT LOWER AT [position]' => array('exp_desc', 'point'),
    'CROSS [position] AT [level]' => array('cross', 'point level'), 'CROSS [position] AT [time]' => array('cross', 'point time'),
    'CROSS [position] AT [speed]' => array('cross', 'point speed'),
    'CROSS [position] AT OR ABOVE [level]' => array('cross_above', 'point level'), 'CROSS [position] AT OR BELOW [level]' => array('cross_below', 'point level'),
    'CROSS [position] AT OR BEFORE [time]' => array('cross_before', 'point time'), 'CROSS [position] AT OR AFTER [time]' => array('cross_after', 'point time'),
    'PROCEED DIRECT TO [position]' => array('direct', 'point'), 'REQUEST DIRECT TO [position]' => array('req_direct', 'point'),
    'RESUME OWN NAVIGATION' => array('own_nav', ''), 'REJOIN ROUTE' => array('back', ''), 'PROCEED BACK ON ROUTE' => array('back', ''),
    'FLY HEADING [degrees]' => array('hdg', 'deg'), 'FLY PRESENT HEADING' => array('hdg_now', ''), 'CONTINUE PRESENT HEADING' => array('hdg_now', ''),
    'TURN [side] HEADING [degrees]' => array('turn_*', 'side deg'),
    'OFFSET [distance] [side] OF ROUTE' => array('off_*', 'dist side'), 'CLEARED TO DEVIATE UP TO [distance] [side] OF ROUTE' => array('dev_*', 'dist side'),
    'REQUEST WEATHER DEVIATION UP TO [distance] [side] OF ROUTE' => array('req_dev_*', 'dist side'),
    'MAINTAIN [speed]' => array('spd', 'speed'), 'ADJUST SPEED TO [speed]' => array('spd', 'speed'), 'MAINTAIN PRESENT SPEED' => array('spd_now', ''),
    'MAINTAIN [speed] OR GREATER' => array('spd_min', 'speed'), 'MAINTAIN [speed] OR LESS' => array('spd_max', 'speed'), 'DO NOT EXCEED [speed]' => array('spd_max', 'speed'),
    'INCREASE SPEED TO [speed]' => array('spd_up', 'speed'), 'REDUCE SPEED TO [speed]' => array('spd_down', 'speed'),
    'RESUME NORMAL SPEED' => array('spd_free', ''), 'NO SPEED RESTRICTION' => array('spd_none', ''),
    'REQUEST [level]' => array('req', 'level'), 'REQUEST [speed]' => array('req', 'speed'),
    'REQUEST CLIMB TO [level]' => array('req', 'level'), 'REQUEST DESCENT TO [level]' => array('req', 'level'),
    'CONTACT [unit] [freq]' => array('contact', 'freq'), 'MONITOR [unit] [freq]' => array('monitor', 'freq'),
    'SQUAWK [code]' => array('squawk', 'code'), 'SQUAWK IDENT' => array('ident', ''), 'CHECK STUCK MICROPHONE [freq]' => array('mic', 'freq'),
    'REPORT LEAVING [level]' => array('rep_leave', 'level'), 'REPORT REACHING [level]' => array('rep_reach', 'level'),
    'REPORT LEVEL [level]' => array('rep_reach', 'level'), 'REPORT MAINTAINING [level]' => array('rep_reach', 'level'),
    'REPORT PASSING [position]' => array('rep_pass', 'point'),
    'LEAVING [level]' => array('leave', 'level'), 'REACHING [level]' => array('reach', 'level'), 'CLIMBING TO [level]' => array('climbing', 'level'),
    'DESCENDING TO [level]' => array('descending', 'level'), 'PASSING [position]' => array('passing', 'point'),
    'PRESENT LEVEL [level]' => array('level', 'level'), 'PRESENT ALTITUDE [level]' => array('level', 'level'),
    'MAINTAINING [level]' => array('level', 'level'), 'LEVEL [level]' => array('level', 'level'),
    'ASSIGNED LEVEL [level]' => array('assigned', 'level'), 'ASSIGNED ALTITUDE [level]' => array('assigned', 'level'), 'PREFERRED LEVEL [level]' => array('pref', 'level'),
    'CONFIRM ASSIGNED LEVEL' => array('ask_level', ''), 'ADVISE PREFERRED LEVEL' => array('ask_pref', ''),
    'STATE TOP OF DESCENT' => array('ask_tod', ''), 'TOP OF DESCENT [time]' => array('tod', 'time'), 'TOP OF DESCENT [position]' => array('tod', 'point'),
    'WHEN READY' => array('ready', ''), 'AT PILOTS DISCRETION' => array('own_time', ''),
    'DUE TO WEATHER' => array('why_wx', ''), 'DUE TO AIRCRAFT PERFORMANCE' => array('why_perf', ''),
    'DUE TO AIRSPACE RESTRICTION' => array('why_air', ''), 'DUE TO TRAFFIC' => array('why_traffic', ''),
    'WILCO' => array('wilco', ''), 'ROGER' => array('roger', ''), 'UNABLE' => array('unable', ''), 'STANDBY' => array('standby', ''),
    'AFFIRM' => array('affirm', ''), 'NEGATIVE' => array('negative', ''),
    'REQUEST DEFERRED' => array('later', ''), 'REQUEST FORWARDED' => array('passed', ''), 'SERVICE UNAVAILABLE' => array('no_svc', ''),
    'DISREGARD' => array('ignore', ''), 'MESSAGE NOT SUPPORTED BY THIS ATC UNIT' => array('unsupp', ''),
    'MAYDAY MAYDAY MAYDAY' => array('mayday', ''), 'PAN PAN PAN' => array('pan', ''), 'CANCEL EMERGENCY' => array('calm', ''),
    'CURRENT DATA AUTHORITY' => array('auto', ''), 'LOGICAL ACKNOWLEDGEMENT' => array('auto', ''), 'END SERVICE' => array('auto', ''),
    'NEXT DATA AUTHORITY' => array('auto', 'any'), 'NOT CURRENT DATA AUTHORITY' => array('auto', ''),
  );
  # what stands in front of another element: 'AT [position] CLIMB TO [level]'
  const WHEN = array('AT [position]' => array('at', 'point'), 'AT [time]' => array('at', 'time'), 'AT [level]' => array('at', 'level'),
    'AFTER PASSING [position]' => array('after', 'point'), 'AFTER [time]' => array('after', 'time'));
  # how each value is written; a point can have its coordinates behind its name
  const VALUE = array(
    'level' => '\d{2,3}(?:\.0+)?|\d+(?:\.0+)? ?(?:ft|m)', 'time' => '\d\d:\d\d', 'speed' => '\d{2,3} kts?|0?\.\d+', 'deg' => '\d{1,3} deg',
    'dist' => '\d+(?:\.\d+)? (?:nm|km)', 'side' => 'left|right', 'rate' => '\d+ (?:ft|m)/min', 'freq' => '.*', 'code' => '[0-7](?: ?[0-7]){3}', 'any' => '.*',
    'point' => '[A-Z]{2,5}(?: [\d.]+){0,3}(?: (?:north|south)(?: [\d.]+){1,3} (?:east|west))?',
  );

  public static function say($line, $lang) {
    # the values are in the last brackets: '[unit nameR] ([frequencyR]) (LGGG 132.7 MHz)'
    preg_match('/^(.*?)(?: \(([^\[\]]*)\))?$/', trim($line), $x);
    $what = $x[1] ?? '';
    $v = isset($x[2]) ? trim(preg_replace('/\s+/', ' ', $x[2])) : '';
    if (preg_match('/^\[?free ?text\]?$/i', $what) && $v !== '') { return $v; }
    $what = preg_replace(array_keys(self::SAME), array_values(self::SAME), $what);
    foreach (array('' => null) + self::WHEN as $when => $w) {
      if ($when !== '' && strpos($what, $when . ' ') !== 0) { continue; }
      $rest = $when === '' ? $what : substr($what, strlen($when) + 1);
      if (!isset(self::SAID[$rest])) { continue; }
      list($key, $want) = self::SAID[$rest];
      $values = self::values(trim(($w ? $w[1] . ' ' : '') . $want), $v, $lang);
      if ($values === null) { continue; }
      $first = $w ? array_shift($values) : null;
      if (substr($key, -1) === '*') {
        $side = array_search('left', $values, true);
        if ($side === false) { $side = array_search('right', $values, true); }
        $key = substr($key, 0, -1) . $values[$side][0];
        array_splice($values, $side, 1);
      }
      $say = strtr($lang['rd_c_' . $key], array('{v}' => $values[0] ?? '', '{w}' => $values[1] ?? ''));
      return $w ? strtr($lang['rd_c_' . $w[0]], array('{v}' => $first, '{rest}' => $say)) : $say;
    }
    return $line;
  }

  # the values in order, or null when they don't read as what is wanted
  private static function values($want, $v, $lang) {
    if ($want === '') { return $v === '' ? array() : null; }
    $re = array();
    $want = explode(' ', $want);
    foreach ($want as $k) { $re[] = '(' . ($k === 'when' ? self::VALUE['time'] . '|' . self::VALUE['point'] : self::VALUE[$k]) . ')'; }
    if (!preg_match('~^' . implode(' ', $re) . '$~', $v, $x)) { return null; }
    $out = array();
    foreach ($want as $i => $k) {
      $s = self::value($k, $x[$i + 1], $lang);
      if ($s === null) { return null; }
      $out[] = $s;
    }
    return $out;
  }

  private static function value($k, $v, $lang) {
    if ($k === 'when') { $k = strpos($v, ':') ? 'time' : 'point'; }
    if ($k === 'point') { return strtok($v, ' '); }
    if ($k === 'time') { return Readable::time(str_replace(':', '', $v)) ? $v . ' UTC' : null; }
    if ($k === 'side' || $k === 'any') { return $v; }
    if ($k === 'code') { return str_replace(' ', '', $v); }
    if ($k === 'freq') { return preg_match_all('/\b(1\d\d(?:\.\d+)?) ?MHz\b/', $v, $x) === 1 ? number_format($x[1][0], 3) . ' MHz' : null; }
    $n = (float) $v;
    if ($k === 'level') {
      if (preg_match('/(ft|m)$/', $v, $x)) { return number_format($n) . ' ' . $x[1]; }
      return strtr($lang['rd_fl'], array('{n}' => (int) $v, '{ft}' => number_format($n * 100)));
    }
    if ($k === 'speed') { return strpos($v, 'kt') ? $n . ' kt' : ($n >= 0.3 && $n < 1 ? 'Mach ' . number_format($n, 2) : null); }
    if ($k === 'deg') { return $n <= 360 ? $n . '°' : null; }
    if ($k === 'dist') { return $n . (strpos($v, 'nm') ? ' NM' : ' km'); }
    return number_format($n) . strstr($v, ' ');                  # rate
  }
}

<?php

namespace Lib;

# The formats of airline messages whose fields are public: flight computers (ARINC 702), Airbus fault reports, clearances
# and ATIS (ARINC 623), load sheets, link reports, and airlines' position reports that say themselves what is what.
# Each reader returns false when the text isn't that. Fuel from a flight computer is left out: some send pounds, some kilograms.
class Formats {
  const WAYPOINTS = 12;       # so many, then …
  const ANSWERS = array('RESAC' => 'fmc_ok', 'RESAK' => 'fmc_got', 'REJ' => 'fmc_no');
  const ASKS = array('POS' => 'pos_ask', 'PWI' => 'wind_ask');
  const LINKS = array('V' => 'VHF ACARS', '2' => 'VDL2', 'H' => 'HF', 'S' => 'Satcom', 'X' => 'Inmarsat', 'I' => 'Iridium', 'G' => 'Globalstar', 'C' => 'ICO');
  const TIMES = array('OUT' => array('out', 'plane-departure'), 'OFF' => array('off', 'plane-departure'), 'ONN' => array('on', 'plane-arrival'), 'INN' => array('in', 'plane-arrival'));

  private static function fact(&$r, $lang, $name, $value) {
    if ($value !== '' && $value !== null) { $r['facts'][] = array($lang['rd_f_' . $name], $value); }
  }
  private static function start(&$r, $icon, $say) { $r['icon'] = $icon; $r['say'][] = $say; }
  private static function utc($s) { $t = Readable::time($s); return $t ? $t . ' UTC' : ''; }
  private static function wind($dir, $kt) { return $dir <= 360 && $kt <= 300 ? (int) $dir . '°, ' . (int) $kt . ' kt' : ''; }
  private static function airport($code) { return Airports::name($code); }
  private static function few($list) {
    return implode(' – ', array_slice($list, 0, self::WAYPOINTS)) . (count($list) > self::WAYPOINTS ? ' …' : '');
  }

  # --- the flight computer: FPN/RP:DA:KSFO:AA:KPHX:F:…/TS…, then four characters of checksum ---

  # (the text without its checksum, true when that fits: then nothing is missing at the end)
  private static function whole($text) {
    foreach (array($text, str_replace("\n", "\r\n", $text)) as $s) {
      $sum = substr($s, -4);
      if (!preg_match('/^[0-9A-F]{4}$/', $sum)) { break; }
      $crc = 0xffff;
      for ($i = 0, $n = strlen($s) - 4; $i < $n; $i++) {
        $crc ^= ord($s[$i]);
        for ($b = 0; $b < 8; $b++) { $crc = $crc & 1 ? ($crc >> 1) ^ 0x8408 : $crc >> 1; }
      }
      if (strrev(sprintf('%04X', $crc ^ 0xffff)) === $sum) {  # its four digits come in the other order
        return array(substr($text, 0, -4), true); }
    }
    return array($text, false);
  }

  # (type, fields, whole) or null
  private static function fields($text) {
    $text = preg_replace('/^(?:- )?[A-Z0-9]{0,10}#M[0-9D]B?/', '', $text);
    if (!preg_match('/^(FPN|PRG|PWI|POS|REQ|RES|REJ|PER|LDI)/', $text, $x)) { return null; }
    list($body, $whole) = self::whole($text);
    return array($x[1], explode('/', str_replace("\n", '', $body)), $whole);
  }

  # what a position report has behind the next waypoint: the one after it, temperature, wind, ground speed
  public static function more(&$r, $text, $lang) {
    $m = self::fields($text);
    if (!$m) { return; }
    $p = explode(',', $m[1][0]);
    $n = count($p);
    if (!$m[2] && count($m[1]) === 1) { array_pop($p); }                      # maybe cut: not the last one
    if ($n < 10 || $n > 14 || !preg_match('/^(\d{6})?$/', $p[5])) { return; }
    $p += array_fill(0, 14, '');
    if (preg_match('/^[A-Z]{2,5}$/', $p[6])) { self::fact($r, $lang, 'then', $p[6]); }
    if (preg_match('/^([MP])(\d{1,2})$/', $p[7], $x)) { self::fact($r, $lang, 'temp', ($x[1] === 'M' && $x[2] > 0 ? '-' : '') . (int) $x[2] . ' °C'); }
    if (preg_match('/^(\d{3})(\d{2,3})$/', $p[8], $x)) { self::fact($r, $lang, 'wind', self::wind($x[1], $x[2])); }
    if (preg_match('/^\d{2,3}$/', $p[10]) && $p[10] <= 750) { self::fact($r, $lang, 'gs', (int) $p[10] . ' kt'); }
  }

  public static function computer(&$r, $text, $lang) {
    $m = self::fields($text);
    if (!$m || $m[0] === 'POS') { return false; }
    list($type, $fields, $whole) = $m;
    if ($type === 'REQ' || $type === 'RES' || $type === 'REJ') {
      $of = substr($fields[0], 3, 3);
      $key = $type === 'REQ' ? (self::ASKS[$of] ?? 'fmc_ask') : (self::ANSWERS[$type . ($type === 'RES' ? substr($fields[1] ?? '', 0, 2) : '')] ?? '');
      if ($key === '') { return false; }
      self::start($r, 'route', $lang['rd_' . $key]);
      return true;
    }
    self::start($r, 'route', $lang['rd_' . Readable::FMC[$type]]);
    $last = count($fields) - 1;
    foreach ($fields as $i => $f) {
      if ($i === 0) { continue; }
      $end = $whole || $i < $last;                         # is this field all there?
      $id = substr($f, 0, 2);
      if (preg_match('/^R[PIFMS]/', $f)) { self::plan($r, $f, $end, $lang); }
      elseif ($id === 'DT') { self::destination($r, explode(',', substr($f, 2)), $end, $lang); }
      elseif ($id === 'WD' && preg_match('/^WD(\d{3}),(.*)$/', $f, $x)) {
        $list = array();
        foreach (explode('.', $x[2]) as $w) {
          if (preg_match('/^([A-Z0-9]{2,7}|[NS]\d{5}[EW]\d{6}),(\d{3})(\d{2,3})(?=,|$)/', $w, $y) && $y[2] <= 360) { $list[] = self::point($y[1]) . ' ' . (int) $y[2] . '° ' . (int) $y[3] . ' kt'; }
        }
        if ($list) { $r['facts'][] = array(strtr($lang['rd_f_winds'], array('{fl}' => 'FL' . $x[1])), self::few($list)); }
      } elseif ($id === 'CB' || $id === 'DD') {
        $list = array();
        foreach (explode('.', strtok(substr($f, 2), ':')) as $w) {
          if (preg_match('/^(\d{3})(\d{3})(\d{3})$/', $w, $y) && $y[2] <= 360) { $list[] = 'FL' . $y[1] . ' ' . (int) $y[2] . '° ' . (int) $y[3] . ' kt'; }
        }
        if ($list) { self::fact($r, $lang, $id === 'CB' ? 'winds_up' : 'winds_down', self::few($list)); }
      }
    }
    return true;
  }

  private static function destination(&$r, $p, $end, $lang) {
    $p = array_map('trim', $p);
    if (count($p) === 9) { array_shift($p); }              # one airline sends an empty field first
    if (count($p) < 4 || !Airports::valid($p[0])) { return; }
    self::fact($r, $lang, 'dest', self::airport($p[0]));
    if (preg_match('/^(\d\d)([LRCO]?)$/', $p[1], $x)) { self::fact($r, $lang, 'rwy_in', $x[1] . ($x[2] === 'O' ? '' : $x[2])); }
    if (($end || count($p) > 4) && strlen($p[3]) === 6) { self::fact($r, $lang, 'eta', self::utc($p[3])); }
  }

  private static function point($s) {
    if (preg_match('/^([NS])(\d\d)(\d{3})([EW])(\d{3})(\d{3})$/', $s, $x)) {
      return sprintf('%s%d°%s %s%d°%s', $x[1], $x[2], $x[3] > 0 ? round($x[3] / 10) . "'" : '', $x[4], $x[5], $x[6] > 0 ? round($x[6] / 10) . "'" : '');
    }
    return $s;
  }

  # RP:DA:KSFO:AA:KPHX:F:A..B.AIRWAY.C: two dots go straight to the next point, one dot names the airway
  private static function plan(&$r, $f, $end, $lang) {
    $p = explode(':', $f);
    $at = $way = array();
    for ($i = 1, $n = count($p); $i < $n; $i += 2) {
      $v = $p[$i + 1] ?? '';
      $legs = explode('..', $v);
      if ($p[$i] === 'DA' || $p[$i] === 'AA') {
        if (preg_match('/^[A-Z]{4}\b/', $v, $x)) { $at[$p[$i]] = $x[0]; }
      } elseif ($p[$i] === 'R' && preg_match('/^(\d\d[LRCO]?)(?:\((\d\d[LRCO]?)\))?$/', $v, $x)) {
        $at['R'] = rtrim($x[1], 'O');
        $at['RA'] = rtrim($x[2] ?? '', 'O');
      } elseif (in_array($p[$i], array('D', 'A', 'AP'), true) && preg_match('/^[A-Z0-9 -]{3,10}(?=\.|\(|$)/', $v, $x)) { $at[$p[$i]] = $x[0]; }
      if ($p[$i] !== 'F') {
        if (!in_array($p[$i], array('AA', 'CR', 'D', 'A', 'AP'), true)) { continue; }
        array_shift($legs);
      }
      $new = array();
      foreach ($legs as $leg) {
        foreach (explode('.', $leg) as $k => $s) {
          $s = strtok($s, ',');
          if ($k % 2 === 0 && $s !== 'VECTOR' && preg_match('/^(?:[A-Z]{2,5}\d{0,3}[A-Z]?|[NS]\d{5}[EW]\d{6})$/', (string) $s)) { $new[] = self::point($s); }
        }
      }
      if (!$end && $i + 2 >= $n) { array_pop($new); }      # may be half a name
      foreach ($new as $s) { if ($s !== end($way)) { $way[] = $s; } }
    }
    if (isset($at['DA'], $at['AA'])) { self::fact($r, $lang, 'route', self::airport($at['DA']) . ' → ' . self::airport($at['AA'])); }
    self::fact($r, $lang, 'rwy_out', $at['R'] ?? '');
    self::fact($r, $lang, 'sid', $at['D'] ?? '');
    self::fact($r, $lang, 'star', $at['A'] ?? '');
    self::fact($r, $lang, 'appr', $at['AP'] ?? '');
    self::fact($r, $lang, 'rwy_in', $at['RA'] ?? '');
    if ($way) { self::fact($r, $lang, 'via', self::few($way)); }
  }

  # --- faults: FLR/FR 2403041123 0034 583106 text /ID who; WRN/WN the same ---

  public static function fault(&$r, $text, $lang) {
    if (preg_match('/^(?:#CFB)?(FLR|WRN|MPF)\//', $text, $k)) {
      self::start($r, 'cog', $lang['rd_' . array('FLR' => 'fault', 'WRN' => 'warn', 'MPF' => 'pfr')[$k[1]]]);
      if (preg_match('~/DA([A-Z]{4})/DS([A-Z]{4})\b~', $text, $x)) { self::fact($r, $lang, 'route', self::airport($x[1]) . ' → ' . self::airport($x[2])); }
      $found = array('WN' => array(), 'FR' => array());
      # up to the next field; a slash inside (F/CTL) belongs to the text
      preg_match_all('~/(WN|FR)(\d{20}.*?)(?=\s*/(?:WN\d|FR\d|ID)|$)~s', $text, $all, PREG_SET_ORDER);
      foreach ($all as $x) {
        foreach (preg_split('/\s*,\s*(?=\d{20})/', $x[2]) as $one) {
          if (preg_match('/^\d{6}(\d{4})\d{10}(\S.*)$/s', $one, $y) && self::utc($y[1])) { $found[$x[1]][] = trim(preg_replace('/\s+/', ' ', $y[2])) . ' (' . self::utc($y[1]) . ')'; }
        }
      }
      if ($found['WN']) { self::fact($r, $lang, 'warn', self::few($found['WN'])); }
      if ($found['FR']) { self::fact($r, $lang, 'fault', self::few($found['FR'])); }
      return true;
    }
    # Airbus's monitoring reports: A320,012345,1,1,…/REP081, or A01/A31901,1,1/CC…
    if (!preg_match('~^(?:A3\d\d,\d+,|[A-Z]\d\d/A3\d{4},)~', $text)) { return false; }
    self::start($r, 'cog', $lang['rd_sys']);
    if (preg_match('~/H02,([A-Z]{4}) ([A-Z]{4})\b|;A06/\w+,([A-Z]{4}) ([A-Z]{4})\b|/CC[A-Z0-9. -]+,[A-Z]{3}\d\d,\d{6},([A-Z]{4}),([A-Z]{4}),~', $text, $x)) {
      $x = array_values(array_filter($x));
      self::fact($r, $lang, 'route', self::airport($x[1]) . ' → ' . self::airport($x[2]));
    }
    if (preg_match('~/H03,FAILURE: ([^/]+)/~', $text, $x)) { self::fact($r, $lang, 'fault', trim($x[1])); }
    return true;
  }

  # --- the values in a clearance, an ATIS and a load sheet; the sentence is there already ---

  public static function clearance(&$r, $text, $lang) {
    $t = preg_replace('/\s+/', ' ', $text);
    if (preg_match('/\bCLRD TO ([A-Z]{4})\b(?: OFF (\d\d[LRC]?) VIA ([A-Z0-9]{3,8})\b)?/', $t, $x)) {
      self::fact($r, $lang, 'dest', self::airport($x[1]));
      self::fact($r, $lang, 'rwy_out', $x[2] ?? '');
      self::fact($r, $lang, 'sid', $x[3] ?? '');
    }
    if (preg_match('/\bSQUAWK ([0-7]{4})\b/', $t, $x)) { self::fact($r, $lang, 'code', $x[1]); }
    if (preg_match('/\bNEXT FREQ (1[1-3]\d\.\d{1,3})(?!\d)/', $t, $x)) { self::fact($r, $lang, 'freq', number_format($x[1], 3) . ' MHz'); }
    if (preg_match('/\bATIS ([A-Z])\b/', $t, $x)) { self::fact($r, $lang, 'atis', $x[1]); }
    if (preg_match('/\bMNTN F(\d{3}) M(\d{3})/', $t, $x)) {
      self::fact($r, $lang, 'alt', number_format($x[1] * 100) . ' ft');
      self::fact($r, $lang, 'mach', number_format($x[2] / 100, 2));
    }
  }

  # FSM 1803 261130 EPWA … RCD REJECTED: the answer to a clearance request, under a label whose meaning is disputed
  public static function answer(&$r, $text, $lang) {
    if (!preg_match('~^(?:/\w{7}\.FS1/)?FSM (\d{4}) \d{6} [A-Z]{4}\s+\S+ RCD (REJECTED|RECEIVED)\b~', $text, $x)) { return false; }
    self::start($r, 'headset', $lang[$x[2] === 'REJECTED' ? 'rd_fsm_no' : 'rd_fsm_ok']);
    self::fact($r, $lang, 'time', self::utc($x[1]));
    return true;
  }

  public static function atis(&$r, $text, $lang) {
    $t = preg_replace('/\s+/', ' ', $text);
    if (preg_match('/\bATIS (?:INFO )?([A-Z])\b/', $t, $x)) { self::fact($r, $lang, 'atis', $x[1]); }
    $rwy = ' (?:RWY|RUNWAY)(?: IN USE)?:? ?(\d{1,2}[LRC]?)\b/';
    if (preg_match('/\b(?:ARR|ARRIVAL|LDG|LANDING)' . $rwy, $t, $x)) { self::fact($r, $lang, 'rwy_in', $x[1]); }
    if (preg_match('/\b(?:DEP|DEPG|DEPARTURE|TKOF|TAKE-?OFF)' . $rwy, $t, $x)) { self::fact($r, $lang, 'rwy_out', $x[1]); }
    if (preg_match('/ (\d{3})(\d\d)(?:G(\d\d))?KT\b/', $t, $x)) { self::fact($r, $lang, 'wind', (int) $x[1] . '°, ' . (int) $x[2] . (isset($x[3]) ? '–' . (int) $x[3] : '') . ' kt'); }
    if (preg_match('/\b(?:TMP: ?|T)(MS?)?(\d{1,2}) (?=DP|QNH)/', $t, $x)) { self::fact($r, $lang, 'temp', ($x[1] !== '' ? '-' : '') . (int) $x[2] . ' °C'); }
    if (preg_match('/\bQNH:? ?(1[01]\d\d|0?9\d\d)/', $t, $x)) { self::fact($r, $lang, 'press', (int) $x[1] . ' hPa'); }
  }

  public static function load(&$r, $text, $lang) {
    if (!preg_match('/\bLOADSHEET(?: (FINAL|PRELIM))?/', $text, $x)) { return false; }
    self::start($r, 'balance-scale', $lang['rd_load' . (isset($x[1]) ? '_' . strtolower($x[1][0]) : '')]);
    if (preg_match('/\bPAX\b[^\n]*\bTTL +(\d{1,3})\b/', $text, $x)) { self::fact($r, $lang, 'pax', (string) (int) $x[1]); }
    $unit = preg_match('/\bALL WEIGHTS IN (KG|LB)/', $text, $x) ? ' ' . strtolower($x[1]) : '';
    foreach (array('ZFW' => 'zfw', 'TOF' => 'tof', 'TOW' => 'tow', 'LAW' => 'law') as $k => $name) {
      if (preg_match('/^\s*' . $k . ' +(\d{4,6})\b/m', $text, $x)) { self::fact($r, $lang, $name, number_format($x[1]) . $unit); }
    }
    return true;
  }

  # 0EV123324V2S: established (E) or lost (L), which link, when, which others there are
  public static function link(&$r, $text, $lang) {
    if (!preg_match('/^0([EL])([VSHGC2XI])(\d{6})([VSHGC2XI]*)(?=\/|$)/', $text, $x) || !self::utc($x[3])) { return; }
    self::fact($r, $lang, $x[1] === 'E' ? 'link_on' : 'link_off', self::LINKS[$x[2]]);
    self::fact($r, $lang, 'time', self::utc($x[3]));
    $more = array();
    foreach (str_split($x[4]) as $k) { if ($k !== '' && $k !== $x[2]) { $more[self::LINKS[$k]] = 1; } }
    if ($more) { self::fact($r, $lang, 'links', implode(', ', array_keys($more))); }
  }

  # --- airlines' own formats that say what is what: N and E at the numbers, or a name before each value ---

  public static function airline(&$r, $label, $text, $lang) {
    if (preg_match('~^(OUT|OFF|ONN|INN)01 *\w{2,8} */\d{8}([A-Z]{4})([A-Z]{4})\s*(\d{6}|\d{4})\b~', $text, $x) && self::utc($x[4])) { return self::event($r, $x[1], $x[2], $x[3], $x[4], $lang); }
    if (preg_match('~^/[A-Z0-9]{3,7}/(OUT|OFF|ON|IN)01/\d{6}/([A-Z]{4})/([A-Z]{4}) ?/[^/]*/\w{4} (\d{4})/~', $text, $x) && self::utc($x[4])) {
      return self::event($r, array('ON' => 'ONN', 'IN' => 'INN')[$x[1]] ?? $x[1], $x[2], $x[3], $x[4], $lang);
    }
    if ($label === 'H2' && preg_match('/^02E\d\d([A-Z]{4})([A-Z]{4})[NS]\d{5}[EW]\d{6}/', $text, $x)) {
      self::start($r, 'cloud-sun', $lang['rd_air']);
      self::fact($r, $lang, 'route', self::airport($x[1]) . ' → ' . self::airport($x[2]));
      return true;
    }
    $p = array();
    if ($label === '16' && preg_match('/^(\d{6}),(\d{4,5}),(\d{4}), *\d+,([NS]) *(\d+\.\d+) ([EW]) *(\d+\.\d+)(?=,|$)/', $text, $x)) {
      $p = array('time' => $x[1], 'alt' => $x[2], 'eta' => $x[3], 'lat' => array($x[4], $x[5]), 'lon' => array($x[6], $x[7]));
    } elseif ($label === '21' && preg_match('/^POS([NS]) *(\d+\.\d+)([EW]) *(\d+\.\d+), *\d*,(\d{6}),(\d{3,5}),[^,]*,[^,]*, *(-?) *(\d+),(\d{6}),([A-Z]{4})\b/', $text, $x)) {
      $p = array('lat' => array($x[1], $x[2]), 'lon' => array($x[3], $x[4]), 'time' => $x[5], 'alt' => $x[6], 'temp' => $x[7] . $x[8], 'eta' => $x[9], 'dest' => $x[10]);
    } elseif (preg_match('/^POS\d\d\w{3,8} *\/\d{4}(\d{4})([A-Z]{4})([A-Z]{4}) FUEL.*?TEMP *(-?) *(\d+) WDIR *(\d{3})\d* WSPD *(\d+) LAT *([NS]) *(\d+\.\d+) LON *([EW]) *(\d+\.\d+) ETA *(\d{4}) .*?ALT *(\d+)/s', $text, $x)) {
      $p = array('route' => array($x[2], $x[3]), 'time' => $x[1], 'temp' => $x[4] . $x[5], 'wind' => self::wind($x[6], $x[7]), 'lat' => array($x[8], $x[9]), 'lon' => array($x[10], $x[11]), 'eta' => $x[12], 'alt' => $x[13]);
    } elseif (preg_match('~^\(POS-[A-Z0-9]+ +-?(\d\d)([0-5]\d)([NS])(\d{3})([0-5]\d)([EW])/(\d{4,6}) F(\d{3})\b(?:.*\bM(0\.\d+))?~s', $text, $x)) {
      $p = array('lat' => array($x[3], $x[1] + $x[2] / 60), 'lon' => array($x[6], $x[4] + $x[5] / 60), 'time' => $x[7], 'alt' => $x[8] * 100, 'mach' => $x[9] ?? '');
    } elseif (preg_match('~ POSRPT +\d+/\d+ ([A-Z]{4})/([A-Z]{4}) .*?/POS ([NS])(\d\d)(\d\d)\.?(\d) ?([EW])(\d{3})(\d\d)\.?(\d)(?=\D)~s', $text, $x) && $x[5] < 60 && $x[9] < 60) {
      $p = array('route' => array($x[1], $x[2]), 'lat' => array($x[3], $x[4] + ($x[5] + $x[6] / 10) / 60), 'lon' => array($x[7], $x[8] + ($x[9] + $x[10] / 10) / 60));
      $get = function ($re) use ($text) { return preg_match($re, $text, $y) ? $y[1] : ''; };
      $p['near'] = $get('~/W(?:YP|PY) ([A-Z]{2,5})\b~');
      $p['next'] = $get('~/NWYP ([A-Z]{2,5})\b~');
      $fl = $get('~/FL (\d{2,3})\b~');
      $p['alt'] = $fl === '' ? $get('~/ALT \+?(\d{3,5})\b~') : $fl * 100;
      $p['temp'] = $get('~/SAT (-?\d+)\b~');
      $p['eta'] = str_replace(':', '', $get('~/ETA (\d\d:?\d\d)~'));
      if (preg_match('~/SWND (\d+)/DWND (\d+)~', $text, $y)) { $p['wind'] = self::wind($y[2], $y[1]); }
    }
    if (!$p && preg_match('~/LAT ([NS]) *(\d+\.\d+)/LON ([EW]) *(\d+\.\d+)/ALT *(\d+)\b~', $text, $x)) {
      $p = array('lat' => array($x[1], $x[2]), 'lon' => array($x[3], $x[4]), 'alt' => $x[5], 'eta' => preg_match('~/ETA (\d{4})\b~', $text, $y) ? $y[1] : '');
    } elseif (!$p && $label === '1L' && preg_match('/^\d{9}([A-Z]{4}),([A-Z]{4}),\d{4},\d{4},([NS]) *(\d+\.\d+),([EW]) *(\d+\.\d+)\b/', $text, $x)) {
      $p = array('route' => array($x[1], $x[2]), 'lat' => array($x[3], $x[4]), 'lon' => array($x[5], $x[6]));
    }
    if (!$p || $p['lat'][1] > 90 || $p['lon'][1] > 180) { return false; }
    $near = $p['near'] ?? '';
    self::start($r, 'map-marker-alt', $near === '' ? $lang['rd_pos'] : strtr($lang['rd_pos_near'], array('{place}' => $near)));
    if (isset($p['route'])) { self::fact($r, $lang, 'route', self::airport($p['route'][0]) . ' → ' . self::airport($p['route'][1])); }
    self::fact($r, $lang, 'pos', Readable::place($p['lat'][1] * ($p['lat'][0] === 'S' ? -1 : 1), $p['lon'][1] * ($p['lon'][0] === 'W' ? -1 : 1)));
    if (($p['alt'] ?? '') !== '') { self::fact($r, $lang, 'alt', number_format($p['alt']) . ' ft'); }
    self::fact($r, $lang, 'time', self::utc($p['time'] ?? ''));
    self::fact($r, $lang, 'next', $p['next'] ?? '');
    if (($p['temp'] ?? '') !== '') { self::fact($r, $lang, 'temp', (int) $p['temp'] . ' °C'); }
    self::fact($r, $lang, 'wind', $p['wind'] ?? '');
    if (($p['mach'] ?? '') !== '') { self::fact($r, $lang, 'mach', number_format($p['mach'], 2)); }
    self::fact($r, $lang, 'eta', self::utc($p['eta'] ?? ''));
    if (isset($p['dest'])) { self::fact($r, $lang, 'dest', self::airport($p['dest'])); }
    return true;
  }

  private static function event(&$r, $what, $from, $to, $time, $lang) {
    self::start($r, self::TIMES[$what][1], $lang['rd_' . self::TIMES[$what][0]]);
    self::fact($r, $lang, 'route', self::airport($from) . ' → ' . self::airport($to));
    self::fact($r, $lang, 'time', self::utc($time));
    return true;
  }

  # --- ADS-C: the lines scripts/aerolink/parse.py puts below the original ---

  public static function adsc(&$r, $text, $lang) {
    $n = '(-?[\d.]+)';
    foreach (explode("\n", $text) as $line) {
      if (preg_match("/^TRACK $n$/", $line, $x)) { self::fact($r, $lang, 'track', round($x[1]) % 360 . '°'); }
      elseif (preg_match("/^GROUND SPEED $n$/", $line, $x)) { self::fact($r, $lang, 'gs', round($x[1]) . ' kt'); }
      elseif (preg_match("/^VERTICAL RATE $n$/", $line, $x) && $x[1] != 0) { self::fact($r, $lang, 'vs', ($x[1] > 0 ? '+' : '') . number_format($x[1]) . ' ft/min'); }
      elseif (preg_match("/^HEADING $n$/", $line, $x)) { self::fact($r, $lang, 'hdg', round($x[1]) % 360 . '°'); }
      elseif (preg_match("/^MACH $n$/", $line, $x)) { self::fact($r, $lang, 'mach', number_format($x[1], 2)); }
      elseif (preg_match("/^WIND $n $n$/", $line, $x)) { self::fact($r, $lang, 'wind', self::wind(round($x[1]), round($x[2]))); }
      elseif (preg_match("/^TEMPERATURE $n$/", $line, $x)) { self::fact($r, $lang, 'temp', round($x[1]) . ' °C'); }
      elseif (preg_match("/^NEXT $n $n $n $n$/", $line, $x)) {
        self::fact($r, $lang, 'next', Readable::place((float) $x[1], (float) $x[2]) . ', ' . number_format($x[3]) . ' ft (+' . round($x[4] / 60) . ' min)');
      } elseif (preg_match('/^REPORT EVERY (\d+)$/', $line, $x)) {
        self::fact($r, $lang, 'every', trim(($x[1] >= 60 ? intdiv($x[1], 60) . ' min ' : '') . ($x[1] % 60 ? $x[1] % 60 . ' s' : '')));
      }
    }
  }
}

<?php

namespace Lib;

require_once __DIR__ . '/Airports.php';
require_once __DIR__ . '/Controllers.php';
require_once __DIR__ . '/Formats.php';

# A message in plain words, worked out when the page is drawn: old messages gain from every new rule.
# Controllers.php has the controllers' elements, Formats.php the airlines' formats.
# Only for pages that asked Security::canRead(). Rules:
#  - only formats that are public and that the text really has: a value that doesn't fit is not guessed;
#  - a controller's sentence is replaced only when it matches word for word, or else shown as sent, so
#    that no condition ("AT [position] …") gets lost;
#  - the original is always on the page as well.
class Readable {
  # ACARS labels with a meaning of their own (ARINC 620) => text, icon
  const LABELS = array(
    'A0' => array('afn', 'headset'), 'B0' => array('afn', 'headset'),
    'A1' => array('ocl', 'headset'), 'B1' => array('ocl_ask', 'headset'),
    'A3' => array('dcl', 'headset'), 'B3' => array('dcl_ask', 'headset'),
    'A6' => array('adsc_ask', 'map-marker-alt'), 'B6' => array('adsc', 'map-marker-alt'),
    'A7' => array('free', 'headset'), 'B7' => array('free', 'headset'),
    'A8' => array('slot', 'clock'), 'B8' => array('slot_ask', 'clock'),
    'A9' => array('atis', 'cloud-sun'), 'B9' => array('atis_ask', 'cloud-sun'), '5D' => array('atis_ask', 'cloud-sun'),
    '5U' => array('wx_ask', 'cloud-sun'), '54' => array('voice', 'headset'),
    'MA' => array('packed', 'box'),
    'Q0' => array('test', 'broadcast-tower'), 'SA' => array('link', 'broadcast-tower'),
    'Q3' => array('clock', 'clock'), '51' => array('clock', 'clock'), '52' => array('clock', 'clock'),
    'Q2' => array('eta_rep', 'clock'), '5Y' => array('eta_rep', 'clock'), 'Q7' => array('delay', 'clock'),
    'QP' => array('out', 'plane-departure'), 'QA' => array('out', 'plane-departure'),
    'QQ' => array('off', 'plane-departure'), 'QB' => array('off', 'plane-departure'),
    'QR' => array('on', 'plane-arrival'), 'QC' => array('on', 'plane-arrival'),
    'QS' => array('in', 'plane-arrival'), 'QD' => array('in', 'plane-arrival'),
  );
  # what a flight computer's message (H1) starts with
  const FMC = array('FPN' => 'fplan', 'PRG' => 'progress', 'PWI' => 'winds', 'PER' => 'perf', 'LDI' => 'perf', 'REQ' => 'fmc_ask');
  const LINK = array('XID_CMD_LE' => 'x_le', 'XID_RSP_LE' => 'x_le_ok', 'XID_CMD_HO' => 'x_ho', 'XID_RSP_HO' => 'x_ho_ok', 'XID_CMD_LCR' => 'x_ref');

  # array('icon' => a Font Awesome name, 'say' => sentences, 'facts' => (name, value) pairs,
  #       'own' => nothing is known about it: show the original at once)
  public static function of($m, $lang) {
    $text = (string) $m['text'];
    if (!preg_match('//u', $text)) { $text = ''; }
    $r = array('icon' => 'comment-alt', 'say' => array(), 'facts' => array(), 'own' => false);
    if ($m['kind'] === 'cpdlc') {
      $r['icon'] = 'headset';
      foreach (explode("\n", $text) as $line) { $r['say'][] = Controllers::say($line, $lang); }
    } elseif ($m['kind'] === 'xid') {
      $r['icon'] = 'broadcast-tower';
      $r['say'][] = isset(self::LINK[$m['label']]) ? $lang['rd_' . self::LINK[$m['label']]] : $text;
    } elseif ($m['kind'] === 'adsc') {
      $r['icon'] = 'map-marker-alt';
      $r['say'][] = $lang['rd_adsc'];
      Formats::adsc($r, $text, $lang);
    } else {
      Formats::load($r, $text, $lang) || self::atis($r, (string) $m['label'], $text, $lang) || self::weather($r, $text, $lang) || self::acars($r, (string) $m['label'], $text, $lang);
    }
    if ($m['lat'] !== null && $m['lon'] !== null) {
      $r['facts'][] = array($lang['rd_f_pos'], self::place((float) $m['lat'], (float) $m['lon']));
      if ($m['alt'] !== null) { $r['facts'][] = array($lang['rd_f_alt'], number_format($m['alt']) . ' ft'); }
    }
    if (!$r['say']) {
      $r['say'][] = $lang['rd_airline'];
      $r['own'] = true;
    }
    return $r;
  }

  private static function acars(&$r, $label, $text, $lang) {
    $sub = '';
    if (preg_match('~^H1 (\w\w)(?:/(\w\w))?$~', $label, $x)) {
      $sub = $x[1];
      $label = isset($x[2]) ? $x[2] : 'H1';                # H1 around another label: that one counts
    }
    if ($label === 'H1' && preg_match('/^(CL[DAX]) \d{4} \d{6} [A-Z]{4}\b/', $text, $x)) { $label = $x[1] === 'CLD' ? 'A3' : 'A1'; }
    if ($label === 'H1') {
      if (self::position($r, $text, $lang) || Formats::fault($r, $text, $lang) || Formats::answer($r, $text, $lang)) { return; }
      if (($sub === '' || $sub[0] === 'M') && Formats::computer($r, $text, $lang)) { return; }
      if (Formats::airline($r, $label, $text, $lang)) { return; }
      if ($sub === 'DF' || $sub === 'CF') {
        $r['icon'] = 'cog';
        $r['say'][] = $lang[$sub === 'DF' ? 'rd_sys' : 'rd_maint'];
      }
    } elseif (isset(self::LABELS[$label])) {
      list($key, $r['icon']) = self::LABELS[$label];
      $say = $lang['rd_' . $key];
      if ($key === 'atis' || $key === 'atis_ask') {
        $at = self::airport($text);
        if ($at) { $say .= ': ' . $at; }
      }
      $r['say'][] = $say;
      if (in_array($label, array('A1', 'A3'), true)) { Formats::clearance($r, $text, $lang); }
      if ($label === 'A6') { Formats::adsc($r, $text, $lang); }
      if ($label === 'SA') { Formats::link($r, $text, $lang); }
      # from, to, time: only when it reads like that
      if ($label[0] === 'Q' && preg_match('/^([A-Z]{4})([A-Z]{4})(\d{4})?/', $text, $x) && (isset(Airports::CITY[$x[1]]) || isset(Airports::CITY[$x[2]]))) {
        $r['facts'][] = array($lang['rd_f_route'], self::route($x));
        if (isset($x[3]) && self::time($x[3])) { $r['facts'][] = array($lang['rd_f_time'], self::time($x[3]) . ' UTC'); }
      }
    } elseif (preg_match('/^C\d$/', $label)) {
      $r['icon'] = 'print';
      $r['say'][] = $lang['rd_printer'];
    } elseif (Formats::answer($r, $text, $lang) || Formats::airline($r, $label, $text, $lang)) {
      return;
    }
    self::eta($r, $text, $lang);
  }

  # POSN37542E023565,ATVIM,080100,370,NEXT,081500: degrees, minutes and tenths; point; time; hundreds of feet; next point, its time
  private static function position(&$r, $text, $lang) {
    if (!preg_match('/^POS([NS])(\d\d)(\d{3})([EW])(\d{3})(\d{3}),([^,\n]*)(?:,(\d{4,6}))?(?:,(\d{2,3})(?=,|\n|$))?(?:,([A-Z]{2,5}),(\d{4,6})(?=,|\n|$))?/', $text, $x)) { return false; }
    if ($x[3] >= 600 || $x[6] >= 600 || $x[2] > 89 || $x[5] > 179) { return false; }
    $x += array(8 => '', 9 => '', 10 => '', 11 => '');
    $r['icon'] = 'map-marker-alt';
    $r['say'][] = preg_match('/^[A-Z]{2,5}$/', $x[7]) ? strtr($lang['rd_pos_near'], array('{place}' => $x[7])) : $lang['rd_pos'];
    $lat = ($x[2] + $x[3] / 600) * ($x[1] === 'S' ? -1 : 1);
    $lon = ($x[5] + $x[6] / 600) * ($x[4] === 'W' ? -1 : 1);
    $r['facts'][] = array($lang['rd_f_pos'], self::place($lat, $lon));
    if ($x[9] !== '') { $r['facts'][] = array($lang['rd_f_alt'], number_format($x[9] * 100) . ' ft'); }
    if (self::time($x[8])) { $r['facts'][] = array($lang['rd_f_time'], self::time($x[8]) . ' UTC'); }
    if ($x[10] !== '') { $r['facts'][] = array($lang['rd_f_next'], $x[10] . (self::time($x[11]) ? ' (' . self::time($x[11]) . ' UTC)' : '')); }
    Formats::more($r, $text, $lang);
    self::eta($r, $text, $lang);
    return true;
  }

  # an airport's own information, its values from its own words; one with a METAR in it is read as that
  private static function atis(&$r, $label, $text, $lang) {
    if (!preg_match('~^(?:H1 \w\w/)?A9$~', $label) || preg_match('/\bMETAR\b/', $text)) { return false; }
    $at = preg_match('~^(?:/\w{7}\.TI2/)?([A-Z]{4}) (?:(?:ARR|DEP|ENR) )?ATIS\b~', $text, $x) ? Airports::name($x[1]) : self::airport($text);
    $r['icon'] = 'cloud-sun';
    $r['say'][] = $lang['rd_atis'] . ($at ? ': ' . $at : '');
    Formats::atis($r, $text, $lang);
    return true;
  }

  private static function weather(&$r, $text, $lang) {
    $n = preg_match_all('/\b(METAR|SPECI|TAF)(?: (?:AMD|COR))* ([A-Z]{4}) \d{6}Z\b/', $text, $x, PREG_SET_ORDER);
    if (!$n && !preg_match('/\b(SIGMET|NOTAM)\b/', $text, $s)) { return false; }
    $r['icon'] = 'cloud-sun';
    if (!$n) {
      $r['say'][] = $lang[$s[1] === 'SIGMET' ? 'rd_sigmet' : 'rd_notam'];
      if ($s[1] === 'NOTAM') { $r['icon'] = 'exclamation-circle'; }
      return true;
    }
    $at = array();
    foreach ($x as $w) { $at[$w[1] === 'TAF' ? 'rd_taf' : 'rd_metar'][$w[2]] = Airports::name($w[2]); }
    foreach ($at as $key => $where) { $r['say'][] = $lang[$key] . ': ' . implode(', ', $where); }
    if ($n === 1 && $x[0][1] !== 'TAF') {                  # one report: its values
      if (preg_match('/\b(\d{3}|VRB)(\d\d)(?:G(\d\d))?KT\b/', $text, $w)) {
        $r['facts'][] = array($lang['rd_f_wind'], ($w[1] === 'VRB' || $w[2] === '00' ? '' : (int) $w[1] . '°, ') . (int) $w[2] . (isset($w[3]) ? '–' . (int) $w[3] : '') . ' kt');
      }
      if (preg_match('~\s(M?)(\d\d)/(?:M?\d\d)?(?=\s|$)~', $text, $w)) { $r['facts'][] = array($lang['rd_f_temp'], ($w[1] ? '-' : '') . (int) $w[2] . ' °C'); }
      if (preg_match('/\b(?:Q(\d{4})|A([23]\d)(\d\d))\b/', $text, $w)) {
        $r['facts'][] = array($lang['rd_f_press'], $w[1] !== '' ? (int) $w[1] . ' hPa' : $w[2] . '.' . $w[3] . ' inHg');
      }
    }
    return true;
  }

  private static function eta(&$r, $text, $lang) {
    if (preg_match('/\bETA[ :\/]?(\d{4})\b/', $text, $x) && self::time($x[1])) { $r['facts'][] = array($lang['rd_f_eta'], self::time($x[1])); }
  }

  public static function time($s) {
    return preg_match('/^([01]\d|2[0-3])([0-5]\d)(?:[0-5]\d)?$/', $s, $x) ? $x[1] . ':' . $x[2] : '';
  }

  public static function place($lat, $lon) {
    return sprintf('%.2f° %s, %.2f° %s', abs($lat), $lat < 0 ? 'S' : 'N', abs($lon), $lon < 0 ? 'W' : 'E');
  }

  private static function route($x) { return Airports::name($x[1]) . ' → ' . Airports::name($x[2]); }

  private static function airport($text) {
    preg_match_all('/\b[A-Z]{4}\b/', $text, $x);
    foreach ($x[0] as $code) { if (isset(Airports::CITY[$code])) { return Airports::name($code); } }
    return preg_match('~^/([A-Z]{4})\.~', $text, $x) ? $x[1] : '';
  }
}

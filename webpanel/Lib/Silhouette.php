<?php

namespace Lib;

# An aircraft from above, nose up, drawn from its length and span and where its kind has the wings
# and engines. Our own drawings: no picture set is used. A type that isn't here is not drawn.
class Silhouette {
  # the kinds the flights list can be filtered by (texts ak_*)
  const KINDS = array('narrow', 'wide', 'four', 'rear', 'biz', 'prop', 'light', 'heli');
  # ICAO type, length and span (a helicopter: its rotor) in metres, and the body's width when it isn't its kind's
  const TYPES = array(
    'narrow' => 'A318 31.4 34.1;A319 33.8 35.8;A320 37.6 35.8;A321 44.5 35.8;A19N 33.8 35.8;A20N 37.6 35.8;A21N 44.5 35.8;B37M 35.6 35.9;B38M 39.5 35.9;B39M 42.2 35.9;B3XM 43.8 35.9
      B731 28.6 28.3;B732 30.5 28.3;B733 33.4 28.9;B734 36.4 28.9;B735 31 28.9;B736 31.2 34.3;B737 33.6 35.8;B738 39.5 35.8;B739 42.1 35.8;B752 47.3 38;B753 54.4 38
      BCS1 35 35.1 3.5;BCS3 38.7 35.1 3.5;E170 29.9 26 3;E75S 31.7 26 3;E75L 31.7 28.7 3;E190 36.2 28.7 3;E195 38.7 28.7 3;E290 36.2 33.7 3;E295 41.5 35.1 3;SU95 29.9 27.8 3.4;C919 38.9 35.8',
    'wide' => 'A306 54.1 44.8;A30B 54.1 44.8;A310 46.7 43.9;A332 58.8 60.3;A333 63.7 60.3;A338 58.8 64;A339 63.7 64;A359 66.8 64.8;A35K 73.8 64.8;B762 48.5 47.6 5;B763 54.9 47.6 5;B764 61.4 51.9 5
      B772 63.7 60.9 6.2;B773 73.9 60.9 6.2;B77L 63.7 64.8 6.2;B77W 73.9 64.8 6.2;B779 76.7 71.8 6.2;B788 56.7 60.1;B789 62.8 60.1;B78X 68.3 60.1',
    'four' => 'A342 59.4 60.3;A343 63.7 60.3;A345 67.9 63.5;A346 75.4 63.5;A388 72.7 79.8 7.1;B742 70.7 59.6 6.5;B743 70.7 59.6 6.5;B744 70.7 64.4 6.5;B748 76.3 68.4 6.5;B74S 56.3 59.6 6.5;B703 46.6 44.4 3.8
      K35R 41.5 39.9 3.8;E3CF 46.6 44.4 3.8;E3TF 46.6 44.4 3.8;C17 53 51.8 6.9;IL76 46.6 50.5 4.8;IL96 55.3 60.1;A124 69.1 73.3 7.3;B461 26.2 26.3 3.6;B462 28.6 26.3 3.6;B463 31 26.3 3.6;RJ85 28.6 26.3 3.6;RJ1H 31 26.3 3.6
      MD11 61.2 51.7 6;DC10 55.5 50.4 6;L101 54.2 47.3 6',
    'rear' => 'CRJ1 26.8 21.2;CRJ2 26.8 21.2;CRJ7 32.5 23.2;CRJ9 36.2 24.9;CRJX 39.1 26.2;E135 26.3 20 2.3;E145 29.9 20 2.3;E45X 29.9 21 2.3;F70 30.9 28.1 3.3;F100 35.5 28.1 3.3;B712 37.8 28.5 3.4;DC93 36.4 28.5 3.4
      MD81 45.1 32.9 3.4;MD82 45.1 32.9 3.4;MD83 45.1 32.9 3.4;MD87 39.8 32.9 3.4;MD88 45.1 32.9 3.4;MD90 46.5 32.9 3.4;B722 46.7 32.9 3.8;T154 47.9 37.6 3.8;YK42 36.4 34.9 3.8',
    'biz' => 'GLF3 25.3 23.7;GLF4 26.9 23.7;GLF5 29.4 28.5;GLF6 30.4 30.4;GA5C 27.8 26.3;GA6C 29.3 29;GLEX 30.3 28.7;GL5T 29.5 28.7;GL7T 33.8 31.7;CL30 20.9 19.5;CL35 20.9 21;CL60 20.9 19.6;E35L 26.3 21.2;E545 19.7 20.3;E550 20.7 21.5
      F2TH 20.2 21.4;F900 20.2 21.4;FA7X 23.2 26.2;FA8X 24.5 26.3;FA6X 25.7 25.9;FA50 18.5 18.9;FA20 17.2 16.3;C510 12.4 13.2 1.6;C525 13 14.3 1.6;C25A 14.5 15.2 1.6;C25B 15.6 15.5 1.6;C25C 16.3 15.5 1.6;C550 14.4 15.9 1.6;C560 14.9 15.9 1.6
      C56X 16 17.2;C650 16.9 16.3;C680 19.4 19.3;C68A 19 22;C700 22.3 21;C750 22 19.4;H25B 15.6 15.7;E50P 12.8 12.3 1.6;E55P 15.9 16.2;LJ35 14.8 12 1.6;LJ45 17.6 14.6 1.6;LJ60 17.9 13.3;LJ75 17.6 15.5 1.6;ASTR 16.9 16.1;G150 17.3 16.9;G280 20.4 19.2;GALX 19 17.7
      PC24 16.8 17;BE40 14.8 13.3;PRM1 14 13.6;HDJT 13 12.1 1.6',
    'prop' => 'AT43 22.7 24.6;AT45 22.7 24.6;AT46 22.7 24.6;AT72 27.2 27.1;AT73 27.2 27.1;AT75 27.2 27.1;AT76 27.2 27.1;DH8A 22.3 25.9;DH8B 22.3 25.9;DH8C 25.7 27.4;DH8D 32.8 28.4;SF34 19.7 21.4 2.3;SB20 27.3 24.8 2.3;JS41 19.3 18.3 2
      F50 25.3 29;E120 20 19.8 2.3;D328 21.3 21 2.2;B190 17.6 17.7 1.7;BE20 13.3 16.6 1.5;B350 14.2 17.7 1.5;BE9L 10.8 15.3 1.5;SW4 18.1 17.4 1.7;C295 24.5 25.8;CN35 21.4 25.8;C27J 22.7 28.7;DHC6 15.8 19.8 1.8;L410 14.4 19.5 2;AN26 23.8 29.2
      C130 29.8 40.4 4.3;C30J 29.8 40.4 4.3;A400 45.1 42.4 5.6;P3 35.6 30.4 3.5;AN12 33.1 38 4.1;L188 31.9 30.2 3.5',
    'light' => 'C150 7.3 10.2;C152 7.3 10.2;C172 8.3 11;C182 8.8 11;C206 8.6 11;C208 11.5 15.9 1.6;PC12 14.4 16.3 1.6;SR20 7.9 11.7;SR22 7.9 11.7;P28A 7.2 10.8;DA40 8.1 11.9;TBM7 10.6 12.7;TBM8 10.6 12.7;TBM9 10.7 12.8;BE35 8 10.2;BE36 8.4 10.2
      M20P 8.2 11;DR40 7 8.7;PA46 8.7 13.1;P46T 9 13.1;TB20 7.7 9.8;DA42 8.6 13.4;DA62 9.2 14.6;BE58 9.1 11.5;PA34 8.7 11.9;PA31 9.9 12.4 1.4;P68 9.6 12',
    'heli' => 'A109 13 11;A139 16.7 13.8;A169 14.6 12.1;A189 17.6 14.6;EC20 11.5 10;EC30 12.6 10.7;EC35 12.2 10.2;EC45 13 11;EC55 14.3 12.6;EC25 19.5 16.2;AS32 18.7 15.6;AS50 12.9 10.7;AS65 13.7 11.9;B06 11.9 10.2;B407 12.7 10.7;B412 17.1 14
      B429 13.1 11;R22 8.8 7.7;R44 11.7 10.1;R66 11.7 10.1;S76 16 13.4;S92 20.9 17.2;H60 19.8 16.4;UH1 17.4 14.6',
  );
  const WIDTH = array('narrow' => 3.9, 'wide' => 5.7, 'four' => 5.6, 'rear' => 2.7, 'biz' => 2.2, 'prop' => 2.8, 'light' => 1.2, 'heli' => 2);
  const THREE = array('MD11', 'DC10', 'L101');                                # the third engine is in the tail
  const FOUR_PROPS = array('C130', 'C30J', 'A400', 'P3', 'AN12', 'L188');
  const TWO_PROPS = array('DA42', 'DA62', 'BE58', 'PA34', 'PA31', 'P68');     # of the light ones

  private static function all() {
    static $all = null;
    if ($all === null) {
      $all = array();
      foreach (self::TYPES as $kind => $list) {
        foreach (preg_split('/[;\n]\s*/', $list) as $t) {
          $t = explode(' ', $t);
          $all[$t[0]] = array($kind, (float) $t[1], (float) $t[2], (float) ($t[3] ?? self::WIDTH[$kind]));
        }
      }
    }
    return $all;
  }

  public static function types($kind = null) {
    return array_map('strval', array_keys($kind === null ? self::all() : array_filter(self::all(), function ($t) use ($kind) { return $t[0] === $kind; })));
  }

  public static function kind($type) {
    return self::all()[(string) $type][0] ?? '';
  }

  # an SVG path in a square of 100 x 100; bigger aircraft are bigger, but not to scale
  public static function path($type) {
    static $made = array();
    $type = (string) $type;
    if (!isset(self::all()[$type])) { return ''; }
    if (isset($made[$type])) { return $made[$type]; }
    list($kind, $l, $span, $w) = self::all()[$type];
    $parts = $kind === 'heli' ? self::helicopter($l, $span) : self::plane($type, $kind, $l, $span, $w);
    $x = $y = array();
    foreach ($parts as $p) { foreach ($p as $c) { $x[] = $c[0]; $y[] = $c[1]; } }
    $high = max($y) - min($y);
    $size = max($high, max($x) - min($x));
    $k = 96 * pow($size / 80, 0.3) / $size;
    if ($k * $size > 98) { $k = 98 / $size; }
    $mid = (max($y) + min($y)) / 2;
    $d = '';
    foreach ($parts as $p) {
      # every outline the same way round, or two that overlap would cut a hole
      $area = 0;
      foreach ($p as $i => $c) { $n = $p[($i + 1) % count($p)]; $area += $c[0] * $n[1] - $n[0] * $c[1]; }
      if ($area < 0) { $p = array_reverse($p); }
      $d .= 'M' . implode('L', array_map(function ($c) use ($k, $mid) {
        return round(50 + $c[0] * $k, 1) . ' ' . round(50 + ($c[1] - $mid) * $k, 1);
      }, $p)) . 'Z';
    }
    return $made[$type] = $d;
  }

  private static function plane($type, $kind, $l, $span, $w) {
    $h = $w * 0.55;                       # a little wider than it is, to be seen when small
    $jet = in_array($kind, array('narrow', 'wide', 'four', 'rear', 'biz'), true);
    $under = in_array($kind, array('narrow', 'wide', 'four'), true);
    $s = $span / 2;
    $out = array(self::body($h, $l));
    # wing: where the leading edge starts, chords at the root and the tip, sweep
    $root = $l * ($under ? 0.31 : ($jet ? 0.43 : ($kind === 'prop' ? 0.40 : 0.25)));
    $cr = $span * ($under ? 0.21 : ($jet ? 0.19 : ($kind === 'prop' ? 0.105 : 0.145)));
    $ct = $span * ($jet ? 0.045 : ($kind === 'prop' ? 0.06 : 0.11));
    $lean = $jet ? tan(deg2rad($kind === 'narrow' ? 27 : ($under ? 33 : 25))) : 0.04;
    $edge = function ($x) use ($root, $lean) { return $root + $x * $lean; };
    $kink = $s * 0.36;
    $wing = array(array(0, $root), array($s, $edge($s)), array($s, $edge($s) + $ct));
    if ($jet) { $wing[] = array($kink, max($root + $cr, $edge($kink) + $cr * 0.62)); }
    $wing[] = array(0, $root + $cr);
    # tailplane: at the very end on a T-tail
    $high = $kind === 'rear' || $kind === 'biz' || $kind === 'prop';
    $ts = $span * ($jet && !$high ? 0.18 : ($jet ? 0.19 : 0.16));
    $tc = $span * ($jet ? 0.105 : 0.075);
    $ty = $l - $tc * ($high ? 1.05 : 1.45);
    $tl = $jet ? 0.62 : 0.12;
    $pair = array($wing, array(array(0, $ty), array($ts, $ty + $ts * $tl), array($ts, $ty + $ts * $tl + $tc * 0.4), array(0, $ty + $tc)));
    # engines
    if ($under) {
      $two = $kind !== 'four' || in_array($type, self::THREE, true);
      foreach ($two ? array(0.33) : array(0.34, 0.66) as $at) {
        $x = $s * $at;
        $size = $two ? 1 : 0.8;
        $pair[] = self::pod($x, $edge($x) - $span * 0.075 * $size, $span * 0.034 * $size, $span * 0.13 * $size);
      }
      if (in_array($type, self::THREE, true)) { $out[] = self::pod(0, $l * 0.84, $h * 0.55, $l * 0.16); }
    } elseif ($jet) {
      $pair[] = self::pod($h + $w * 0.27, $l * 0.70, $w * 0.25, $l * 0.145);
    } elseif ($kind === 'prop' || in_array($type, self::TWO_PROPS, true)) {
      foreach (in_array($type, self::FOUR_PROPS, true) ? array(0.27, 0.55) : array($kind === 'prop' ? 0.3 : 0.32) as $at) {
        $x = $s * $at;
        $y = $edge($x) - $span * 0.075;
        $pair[] = self::pod($x, $y, $span * 0.021, $span * 0.17);
        $pair[] = self::bar($x, $y, $span * 0.068, $span * 0.013);
      }
    } else {
      $out[] = self::bar(0, 0, $span * 0.085, $span * 0.018);
    }
    foreach ($pair as $p) {
      $out[] = $p;
      $out[] = array_map(function ($c) { return array(-$c[0], $c[1]); }, $p);
    }
    return $out;
  }

  private static function helicopter($l, $rotor) {
    $r = $rotor / 2;
    $c = $r * 0.62;                       # the rotor's centre, from the nose
    $w = $rotor * 0.095;
    $body = $boom = array();
    for ($a = 0; $a < 360; $a += 20) { $body[] = array($w * sin(deg2rad($a)), $c * 1.05 - $c * 1.05 * cos(deg2rad($a))); }
    $end = $c + $l - $r;
    $out = array($body, array(array(-$w * 0.42, $c * 1.6), array($w * 0.42, $c * 1.6), array($w * 0.2, $end), array(-$w * 0.2, $end)),
                 self::bar(0, $end - $r * 0.22, $r * 0.2, $r * 0.07), self::bar(0, $end - $r * 0.07, $r * 0.035, $r * 0.3));
    foreach (array(45, 135, 225, 315) as $a) {
      $sin = sin(deg2rad($a)); $cos = cos(deg2rad($a)); $b = $r * 0.032;
      $out[] = array(array($b * $cos, $c + $b * $sin), array($r * $sin + $b * $cos, $c - $r * $cos + $b * $sin),
                     array($r * $sin - $b * $cos, $c - $r * $cos - $b * $sin), array(-$b * $cos, $c - $b * $sin));
    }
    return $out;
  }

  private static function body($h, $l) {
    $side = array(array(0, 0), array(0.35, 0.18), array(0.62, 0.55), array(0.85, 1.2), array(1, 2.2));
    $p = array();
    foreach ($side as $c) { $p[] = array($h * $c[0], $h * $c[1]); }
    $p[] = array($h, $l * 0.70);
    $p[] = array($h * 0.62, $l * 0.86);
    $p[] = array($h * 0.16, $l);
    foreach (array_reverse($p) as $c) { if ($c[0] > 0) { $p[] = array(-$c[0], $c[1]); } }
    return $p;
  }

  # an engine: rounded in front, narrower behind
  private static function pod($x, $y, $half, $long) {
    return array(array($x - $half * 0.6, $y), array($x + $half * 0.6, $y), array($x + $half, $y + $long * 0.14), array($x + $half, $y + $long * 0.55),
                 array($x + $half * 0.55, $y + $long), array($x - $half * 0.55, $y + $long), array($x - $half, $y + $long * 0.55), array($x - $half, $y + $long * 0.14));
  }

  private static function bar($x, $y, $half, $high) {
    return array(array($x - $half, $y), array($x + $half, $y), array($x + $half, $y + $high), array($x - $half, $y + $high));
  }
}

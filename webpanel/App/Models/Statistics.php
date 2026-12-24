<?php

namespace App\Models;

use Config\Config;

require_once __DIR__ . '/Flights.php';

class Statistics extends Flights {
  private function n($sql, $bind = array()) {
    return (int) array_values($this->all($sql, $bind)[0])[0];
  }

  public function totals() {
    $today = strtotime('today');
    return array('flights' => $this->n('SELECT COUNT(*) FROM flights WHERE last >= :t', array(':t' => $today)),
                 'messages' => $this->n('SELECT COALESCE(SUM(n), 0) FROM hourly WHERE hour >= :t', array(':t' => $today)),
                 'aircraft' => $this->n("SELECT (SELECT COUNT(DISTINCT hex) FROM flights WHERE hex <> '') + (SELECT COUNT(DISTINCT reg) FROM flights WHERE hex = '')"),
                 'new' => $this->n('SELECT COUNT(*) FROM flights f WHERE f.last >= :t AND ' . self::FIRST, array(':t' => $today, ':week' => $this->firstWeek())));
  }

  # the last $n hours, oldest first, the empty ones too
  public function hours($n) {
    $now = time() - time() % 3600;
    $from = $now - ($n - 1) * 3600;
    $got = array();
    foreach ($this->all('SELECT hour, SUM(n) AS n FROM hourly WHERE hour >= :t GROUP BY hour', array(':t' => $from)) as $r) { $got[$r['hour']] = $r['n']; }
    $out = array();
    for ($t = $from; $t <= $now; $t += 3600) { $out[] = array('ts' => $t, 'n' => $got[$t] ?? 0); }
    return $out;
  }

  public function channels($days) {
    return $this->all('SELECT freq, SUM(n) AS n FROM hourly WHERE hour >= :t GROUP BY freq ORDER BY freq', array(':t' => time() - $days * 86400));
  }

  public function operators($days) {
    return $this->all("SELECT a.operator AS name, COUNT(*) AS n FROM flights f JOIN aircraft a ON a.hex = f.hex
                       WHERE f.last >= :t AND a.operator <> '' GROUP BY a.operator ORDER BY n DESC, name LIMIT 10", array(':t' => time() - $days * 86400));
  }

  public static function km($lat1, $lon1, $lat2, $lon2) {
    $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lon2 - $lon1) / 2) ** 2;
    return 12742 * asin(min(1, sqrt($a)));
  }

  const SECTORS = 36;
  const FAR = 800;           # km: farther than any aircraft is heard directly, so the position is wrong

  # the farthest aircraft in each direction from the station (sector 0 = north, clockwise), and of all
  public function coverage($days) {
    $out = array_fill(0, self::SECTORS, null);
    $best = null;
    $step = 360 / self::SECTORS;
    foreach ($this->all('SELECT p.lat, p.lon, p.flight_id FROM positions p WHERE p.ts >= :t', array(':t' => time() - $days * 86400)) as $r) {
      $km = self::km(Config::LAT, Config::LON, $r['lat'], $r['lon']);
      if ($km > self::FAR) { continue; }
      $dl = deg2rad($r['lon'] - Config::LON); $a = deg2rad(Config::LAT); $b = deg2rad($r['lat']);
      $way = fmod(rad2deg(atan2(sin($dl) * cos($b), cos($a) * sin($b) - sin($a) * cos($b) * cos($dl))) + 360, 360);
      $s = (int) floor(fmod($way + $step / 2, 360) / $step);
      if (!$out[$s] || $km > $out[$s]['km']) { $out[$s] = array('km' => $km, 'id' => $r['flight_id']); }
      if (!$best || $km > $best['km']) { $best = array('km' => $km, 'flight_id' => $r['flight_id']); }
    }
    if ($best) { $best += $this->one($best['flight_id']); }
    return array('sectors' => $out, 'far' => $best);
  }

  # the drawing: wedges in a circle of 200 around 0,0, and its rings
  public static function wedges($sectors) {
    $max = max(array_map(function ($s) { return $s ? $s['km'] : 0; }, $sectors));
    if (!$max) { return null; }
    $ring = 25;
    foreach (array(50, 100, 200) as $r) { if ($max > 4 * $ring) { $ring = $r; } }
    $top = $ring * ceil($max / $ring);
    $w = 360 / count($sectors);
    $out = array('top' => $top, 'rings' => array(), 'wedges' => array());
    for ($k = $ring; $k <= $top; $k += $ring) { $out['rings'][] = array('km' => $k, 'r' => round(200 * $k / $top, 1)); }
    foreach ($sectors as $i => $s) {
      if (!$s) { continue; }
      $r = 200 * $s['km'] / $top; $a = deg2rad($i * $w - $w / 2 + 0.6); $b = deg2rad($i * $w + $w / 2 - 0.6);
      $out['wedges'][] = array('dir' => round($i * $w), 'km' => round($s['km']), 'id' => $s['id'],
        'd' => sprintf('M0 0L%.1F %.1FA%.1F %.1F 0 0 1 %.1F %.1FZ', $r * sin($a), -$r * cos($a), $r, $r, $r * sin($b), -$r * cos($b)));
    }
    return $out;
  }

  # the share of the last days spent listening and not, by reason; from the first flight on
  public function time($days) {
    $now = time();
    $first = $this->n('SELECT COALESCE(MIN(x), 0) FROM (SELECT MIN(first) AS x FROM flights UNION SELECT MIN(start) FROM pauses)');
    $from = max($now - $days * 86400, $first ?: $now);
    $total = $now - $from;
    if ($total < 60) { return array(); }
    $out = array('listening' => $total);
    foreach ($this->all('SELECT reason, SUM(MIN(COALESCE(end, :now), :now) - MAX(start, :from)) AS s FROM pauses
                         WHERE COALESCE(end, :now) > :from AND start < :now GROUP BY reason', array(':now' => $now, ':from' => $from)) as $r) {
      $out[$r['reason']] = max(0, (int) $r['s']);
      $out['listening'] -= $out[$r['reason']];
    }
    $out['listening'] = max(0, $out['listening']);
    foreach ($out as $k => $s) { $out[$k] = array('s' => $s, 'pct' => round(100 * $s / $total, 1)); }
    return $out;
  }
}

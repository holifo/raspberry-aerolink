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
                 'aircraft' => $this->n("SELECT COUNT(DISTINCT CASE hex WHEN '' THEN reg ELSE hex END) FROM flights"));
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

  # only positions the aircraft reported exactly or at log-on, from this station's point of view
  public function farthest($days) {
    $best = null;
    foreach ($this->all('SELECT p.lat, p.lon, p.ts, p.flight_id, f.flight, COALESCE(f.reg, a.reg) AS reg FROM positions p
                         JOIN flights f ON f.id = p.flight_id LEFT JOIN aircraft a ON a.hex = f.hex WHERE p.ts >= :t',
                        array(':t' => time() - $days * 86400)) as $r) {
      $r['km'] = self::km(Config::LAT, Config::LON, $r['lat'], $r['lon']);
      if (!$best || $r['km'] > $best['km']) { $best = $r; }
    }
    return $best;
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

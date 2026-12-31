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

  const RANGES = array(7, 30, 90, 365);

  # the first day of the last $days, today being one of them; 0 = since the start
  protected static function from($days) {
    return !$days ? 0 : strtotime('today -' . ($days - 1) . ' days');
  }

  # each day's flights and messages, and the messages by hour of the day. The database counts in half
  # hours and PHP sorts them into days: only PHP knows the station's time zone for certain
  public function days($days) {
    $from = self::from($days);
    $out = array();
    for ($i = 0; $i < $days; $i++) {
      $t = strtotime("+$i days", $from);
      $out[date('Y-m-d', $t)] = array('ts' => $t, 'flights' => 0, 'messages' => 0);
    }
    $clock = array_fill(0, 24, 0);
    foreach ($this->all('SELECT hour AS t, SUM(n) AS n FROM hourly WHERE hour >= :t GROUP BY hour', array(':t' => $from)) as $r) {
      list($day, $h) = explode(' ', date('Y-m-d G', $r['t']));
      if (isset($out[$day])) { $out[$day]['messages'] += $r['n']; $clock[$h] += $r['n']; }
    }
    foreach ($this->all('SELECT first / 1800 * 1800 AS t, COUNT(*) AS n FROM flights WHERE last >= :t AND first >= :t GROUP BY 1', array(':t' => $from)) as $r) {
      $day = date('Y-m-d', $r['t']);
      if (isset($out[$day])) { $out[$day]['flights'] += $r['n']; }
    }
    return array('days' => array_values($out), 'clock' => $clock);
  }

  # All flights, with one = 1 for each real one and 0 for a part of the one before. Before 1.7.0 an aircraft
  # that sent two flight numbers in turn got a new flight at each change; the same number again within
  # 45 minutes (GAP in scripts/aerolink/store.py) is the same flight. Takes 0.6 s with 300,000 flights, so only for what is counted since the start
  protected static function counted() {
    return '(SELECT *, first > COALESCE(LAG(last) OVER (PARTITION BY hex, CASE hex WHEN \'\' THEN reg END, flight ORDER BY id), 0) + 2700 AS one FROM flights)';
  }

  # how many flights each aircraft made for each airline, with what the aircraft database knows: one walk through
  # the flights for the three lists below. The + keeps SQLite on the index of the time, not of the address
  private function fleet($days) {
    static $got = array();
    if (!isset($got[$days])) {
      $got[$days] = $this->all('SELECT f.hex, f.n, COALESCE(a.reg, f.reg, f.hex) AS name, a.type, a.model, ' . self::OPERATOR . " AS operator FROM
                                  (SELECT f.hex, " . self::CODE . " AS code, MAX(f.reg) AS reg, " . ($days ? 'COUNT(*)' : 'SUM(f.one)') . ' AS n FROM ' . ($days ? 'flights' : self::counted()) . " f WHERE f.last >= :t AND f.hex <> '' GROUP BY +f.hex, 2) f
                                LEFT JOIN aircraft a ON a.hex = f.hex" . self::airline('f.code') . ' ORDER BY f.n DESC, name', array(':t' => self::from($days)));
    }
    return $got[$days];
  }

  # the most common first, by one of the fleet's columns. $a: the first of its rows, the one with the most flights
  protected function common($days, $by) {
    $out = array();
    foreach ($this->fleet($days) as $a) {
      $k = (string) $a[$by];
      if ($k === '') { continue; }
      if (!isset($out[$k])) { $out[$k] = array('n' => 0) + $a; }
      $out[$k]['n'] += $a['n'];
    }
    uksort($out, function ($a, $b) use ($out) { return $out[$b]['n'] <=> $out[$a]['n'] ?: strcmp($a, $b); });
    foreach ($out as $k => $a) { $out[$k]['name'] = $by === 'hex' ? $a['name'] : (string) $k; }
    return array_values($out);
  }

  private function top($days, $by) { return array_slice($this->common($days, $by), 0, 10); }
  public function operators($days) { return $this->top($days, 'operator'); }
  public function types($days) { return $this->top($days, 'type'); }
  public function regulars($days) { return $this->top($days, 'hex'); }

  # where most flights were going, as far as they said
  public function dests($days) {
    $out = $this->all("SELECT dest, COUNT(*) AS n FROM flights WHERE last >= :t AND dest GLOB '[A-Z][A-Z][A-Z][A-Z]' GROUP BY dest ORDER BY n DESC, dest LIMIT 10", array(':t' => self::from($days)));
    return array_map(function ($r) { return array('name' => \Lib\Airports::name($r['dest']), 'n' => $r['n']); }, $out);
  }

  # the flight with the most messages, the strongest and the longest heard
  public function records($days) {
    $out = array();
    foreach (array('messages' => 'f.messages', 'level' => 'f.best_level', 'long' => 'f.last - f.first') as $k => $by) {
      $id = $this->all("SELECT f.id, $by AS v FROM flights f WHERE f.last >= :t AND $by IS NOT NULL ORDER BY $by DESC LIMIT 1", array(':t' => self::from($days)));
      if ($id) { $out[$k] = $this->one($id[0]['id']) + array('v' => $id[0]['v']); }
    }
    return $out;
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
    return $this->all('SELECT freq, SUM(n) AS n FROM hourly WHERE hour >= :t GROUP BY freq ORDER BY freq', array(':t' => self::from($days)));
  }

  public static function km($lat1, $lon1, $lat2, $lon2) {
    $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lon2 - $lon1) / 2) ** 2;
    return 12742 * asin(min(1, sqrt($a)));
  }

  const SECTORS = 36;
  const FAR = 800;           # km: farther than any aircraft is heard directly, so the position is wrong

  # the farthest aircraft in each direction from the station (sector 0 = north, clockwise)
  public function coverage($days) {
    $sectors = $this->farthest('ts >= :t', time() - $days * 86400, array_fill(0, self::SECTORS, null));
    return array('sectors' => $sectors, 'far' => $this->best($sectors));
  }

  # the sectors with these positions added; read one by one, there can be millions
  protected function farthest($where, $value, $out) {
    $step = 360 / self::SECTORS;
    $a = deg2rad(Config::LAT);
    $st = $this->db_conn->prepare('SELECT lat, lon, flight_id FROM positions WHERE ' . $where);
    $st->bindValue(':t', $value, SQLITE3_INTEGER);
    $rows = $st->execute();
    while ($r = $rows->fetchArray(SQLITE3_ASSOC)) {
      $km = self::km(Config::LAT, Config::LON, $r['lat'], $r['lon']);
      if ($km > self::FAR) { continue; }
      $dl = deg2rad($r['lon'] - Config::LON); $b = deg2rad($r['lat']);
      $way = fmod(rad2deg(atan2(sin($dl) * cos($b), cos($a) * sin($b) - sin($a) * cos($b) * cos($dl))) + 360, 360);
      $s = (int) floor(fmod($way + $step / 2, 360) / $step);
      if (!$out[$s] || $km > $out[$s]['km']) { $out[$s] = array('km' => $km, 'id' => $r['flight_id']); }
    }
    return $out;
  }

  # the farthest of all the sectors, with its flight
  protected function best($sectors) {
    $best = null;
    foreach (array_filter($sectors) as $s) { if (!$best || $s['km'] > $best['km']) { $best = $s; } }
    return $best ? array('km' => $best['km'], 'flight_id' => $best['id']) + (array) $this->one($best['id']) : null;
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
    $from = max($days ? $now - $days * 86400 : 0, $first ?: $now);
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

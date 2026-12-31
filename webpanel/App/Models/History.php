<?php

namespace App\Models;

use Lib\Silhouette;

require_once __DIR__ . '/Flights.php';
require_once __DIR__ . '/Statistics.php';

# Everything the station has heard since its first day. No message's text: all of it may be public.
class History extends Statistics {
  const KEEP = 3600;         # seconds a count is shown again: with years of flights it takes seconds on a Pi

  public function summary() {
    list($ts, $got) = $this->kept('all');
    if ($got && $ts > time() - self::KEEP && $ts <= time()) { return $got; }
    $got = $this->count();
    $this->keep('all', $got);
    return $got;
  }

  private function kept($name) {
    $r = $this->all('SELECT ts, data FROM summary WHERE name = :n', array(':n' => $name))[0] ?? null;
    return $r ? array($r['ts'], json_decode($r['data'], true)) : array(0, null);
  }

  private function keep($name, $data) {
    $st = $this->db_conn->prepare('INSERT OR REPLACE INTO summary (name, ts, data) VALUES (:n, :t, :d)');
    $st->bindValue(':n', $name, SQLITE3_TEXT);
    $st->bindValue(':t', time(), SQLITE3_INTEGER);
    $st->bindValue(':d', json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE), SQLITE3_TEXT);
    $st->execute();
  }

  # the coverage since the start: only the positions that came since the last count are read
  private function everywhere() {
    $upto = (int) $this->all('SELECT COALESCE(MAX(rowid), 0) AS n FROM positions')[0]['n'];
    $was = $this->kept('cover')[1];
    if (!$was || count($was['sectors']) !== self::SECTORS || $was['upto'] > $upto || $was['at'] !== array(\Config\Config::LAT, \Config\Config::LON)) {
      $was = array('upto' => 0, 'sectors' => array_fill(0, self::SECTORS, null));
    }
    $sectors = $this->farthest('rowid <= ' . $upto . ' AND rowid > :t', $was['upto'], $was['sectors']);
    $this->keep('cover', array('upto' => $upto, 'at' => array(\Config\Config::LAT, \Config\Config::LON), 'sectors' => $sectors));
    return $sectors;
  }

  # the empty periods from the first day to now: days up to six weeks, then weeks, months and years
  private static function periods($from, $to) {
    $days = ($to - $from) / 86400;
    list($by, $start, $step, $format) = $days < 45 ? array('day', 'today', '+1 day', 'd/m') : ($days < 370 ? array('week', 'monday this week', '+1 week', 'd/m/y')
      : ($days < 1700 ? array('month', 'first day of this month midnight', '+1 month', 'm/Y') : array('year', 'first day of january this year midnight', '+1 year', 'Y')));
    $out = array();
    for ($t = strtotime($start, $from); $t <= $to; $t = strtotime($step, $t)) { $out[] = array('ts' => $t, 'label' => date($format, $t), 'flights' => 0, 'messages' => 0, 'aircraft' => 0); }
    return array($by, $out);
  }

  private function count() {
    $now = time();
    # half hours of flights, hours of messages: PHP sorts them into days, it knows the station's time zone
    $flights = $this->all('SELECT first / 1800 * 1800 AS t, SUM(one) AS n FROM ' . self::counted() . ' GROUP BY 1 ORDER BY 1');
    $hours = $this->all('SELECT hour AS t, SUM(n) AS n FROM hourly GROUP BY hour ORDER BY hour');
    # each aircraft once, when it was first heard; one without an address is told by its registration
    $craft = $this->all("SELECT MIN(first) AS t, 1 AS n, hex FROM flights WHERE hex <> '' GROUP BY hex UNION ALL SELECT MIN(first), 1, '' FROM flights WHERE hex = '' AND reg <> '' GROUP BY reg ORDER BY 1");
    $first = min(array_merge(array($now), array_column(array_filter(array($flights[0] ?? null, $hours[0] ?? null, $craft[0] ?? null)), 't')));
    list($by, $time) = self::periods($first, $now);
    foreach (array('flights' => $flights, 'messages' => $hours, 'aircraft' => $craft) as $k => $rows) {
      $i = 0;
      foreach ($rows as $r) {
        while (isset($time[$i + 1]) && $time[$i + 1]['ts'] <= $r['t']) { $i++; }
        $time[$i][$k] += $r['n'];
      }
    }
    foreach ($time as $i => $b) { $time[$i]['aircraft'] += $time[$i - 1]['aircraft'] ?? 0; }

    # messages in each hour of the week, on average over all such hours there were, silent ones too
    $week = $slots = array_fill(0, 7, array_fill(0, 24, 0));
    $days = array();
    foreach ($hours as $r) {
      list($d, $h, $day) = explode(' ', date('N G Y-m-d', $r['t']));
      $week[$d - 1][$h] += $r['n'];
      $days[$day] = ($days[$day] ?? 0) + $r['n'];
    }
    for ($t = $first - $first % 3600; $t <= $now; $t += 3600) { list($d, $h) = explode(' ', date('N G', $t)); $slots[$d - 1][$h]++; }
    foreach ($week as $d => $row) { foreach ($row as $h => $n) { $week[$d][$h] = $slots[$d][$h] ? round($n / $slots[$d][$h], 1) : 0; } }

    $list = function ($rows) { return array_map(function ($r) { return array('name' => (string) $r['name'], 'n' => (int) $r['n'], 'type' => $r['type'] ?? '', 'model' => $r['model'] ?? '', 'operator' => $r['operator'] ?? ''); }, array_slice($rows, 0, 10)); };
    $operators = $this->common(0, 'operator'); $types = $this->common(0, 'type');
    $kinds = array_fill_keys(Silhouette::KINDS, 0);
    $unknown = count($craft);
    foreach ($this->common(0, 'hex') as $a) { $k = Silhouette::kind($a['type']); if ($k !== '') { $kinds[$k]++; $unknown--; } }
    arsort($kinds);
    $kinds = array_filter($kinds);
    if ($unknown) { $kinds[''] = $unknown; }
    $sectors = $this->everywhere();
    $far = $this->best($sectors);
    arsort($days);
    return array('first' => $first, 'at' => $now, 'by' => $by, 'time' => $time, 'week' => $week,
      'flights' => array_sum(array_column($flights, 'n')), 'messages' => array_sum(array_column($hours, 'n')), 'aircraft' => count($craft),
      'airlines' => count($operators), 'types' => count($types), 'listening' => $this->time(0)['listening']['s'] ?? 0,
      'places' => (int) $this->all("SELECT COUNT(DISTINCT dest) AS n FROM flights WHERE dest GLOB '[A-Z][A-Z][A-Z][A-Z]'")[0]['n'],
      'operators' => $list($operators), 'top_types' => $list($types), 'regulars' => $list($this->common(0, 'hex')), 'dests' => $this->dests(0),
      'kinds' => array_map(function ($k, $n) { return array('kind' => $k, 'n' => $n); }, array_keys($kinds), $kinds),
      'channels' => $this->channels(0), 'cover' => self::wedges($sectors),
      'far' => $far ? array('km' => round($far['km']), 'id' => $far['flight_id'], 'name' => $far['flight'] ?: ($far['reg'] ?: $far['hex'])) : null,
      'busiest' => $days ? array('day' => strtotime(array_key_first($days)), 'n' => reset($days)) : null,
      'records' => array_map(function ($f) { return array('id' => $f['id'], 'name' => $f['flight'] ?: ($f['reg'] ?: $f['hex']), 'last' => $f['last'], 'v' => $f['v']); }, $this->records(0)));
  }

  const ORDER = array('flights' => 't.n DESC, t.id DESC', 'last' => 't.last DESC', 'first' => 't.first DESC', 'messages' => 't.messages DESC, t.id DESC', 'reg' => "reg IS NULL, reg COLLATE NOCASE");

  # every aircraft, with what its newest flight says; $limit -1 = all of them
  public function heard($q, $sort, $limit) {
    $w = '1'; $bind = array();
    if ($q !== '') {
      $w = '(' . implode(" LIKE :q ESCAPE '\\' OR ", array('f.reg', 'a.reg', 'f.hex', 'a.type', 'a.model', self::OPERATOR)) . " LIKE :q ESCAPE '\\')";
      $bind[':q'] = self::like($q);
    }
    $rows = $this->all("SELECT t.n AS flights, t.messages, t.first, t.last, f.id, f.hex, COALESCE(a.reg, f.reg) AS reg, a.type, a.model, " . self::OPERATOR . " AS operator
                        FROM (SELECT MAX(id) AS id, SUM(one) AS n, SUM(messages) AS messages, MIN(first) AS first, MAX(last) AS last FROM " . self::counted() . "
                              WHERE hex <> '' OR reg <> '' GROUP BY hex, CASE hex WHEN '' THEN reg END) t
                        JOIN flights f ON f.id = t.id LEFT JOIN aircraft a ON " . self::AIRCRAFT . self::airline() . " WHERE $w ORDER BY " . self::ORDER[$sort] . ' LIMIT ' . ($limit < 0 ? -1 : $limit + 1), $bind);
    $this->more = $limit >= 0 && count($rows) > $limit;
    return $limit < 0 ? $rows : array_slice($rows, 0, $limit);
  }
}

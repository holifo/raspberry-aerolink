<?php

namespace App\Models;

use Lib\Silhouette;

require_once __DIR__ . '/Flights.php';
require_once __DIR__ . '/Statistics.php';

# Everything the station has heard since its first day. No message's text: all of it may be public.
class History extends Statistics {
  const KEEP = 3600;         # seconds a count is shown again: with years of flights it takes seconds on a Pi

  const KEPT = 40;           # of so many filters: anyone can make some up
  const NEWEST = 200000;     # positions read for a filter's coverage
  const FILTERS = array('from', 'to', 'op', 'ac', 'type', 'dest');
  # the filters that choose aircraft or flights, not only days
  private static function chosen($f) { return ($f['op'] ?? '') . ($f['ac'] ?? '') . ($f['type'] ?? '') . ($f['dest'] ?? '') !== ''; }

  # everything, or what these filters leave of it
  public function summary($f = array()) {
    $f = array_filter($f, 'strlen');
    $name = $f ? 'f:' . md5(json_encode($f)) : 'all-2';
    list($ts, $got) = $this->kept($name);
    if ($got && $ts > time() - self::KEEP && $ts <= time()) { return $got; }
    $got = $this->count($f);
    $this->keep($name, $got);
    if ($f) { $this->db_conn->exec("DELETE FROM summary WHERE name LIKE 'f:%' AND name NOT IN (SELECT name FROM summary WHERE name LIKE 'f:%' ORDER BY ts DESC, name = '$name' DESC LIMIT " . self::KEPT . ')'); }
    return $got;
  }

  # All flights, with one = 1 for each real one and 0 for a part of the one before. Before 1.7.0 an aircraft
  # that sent two flight numbers in turn got a new flight at each change; the same number again within
  # 45 minutes (GAP in scripts/aerolink/store.py) is the same flight. Takes 0.6 s with 300,000 flights, so only here, where the counts are kept
  private static function counted() {
    return '(SELECT *, first > COALESCE(LAG(last) OVER (PARTITION BY hex, CASE hex WHEN \'\' THEN reg END, flight ORDER BY id), 0) + 2700 AS one FROM flights)';
  }

  # the flights the filters leave, each with its aircraft and airline, in the table sel of this visit
  private function select($f) {
    $w = array('1'); $bind = array();
    if (isset($f['from'])) { $w[] = 'f.first >= :from'; $bind[':from'] = strtotime($f['from']); }
    if (isset($f['to'])) { $w[] = 'f.first < :to'; $bind[':to'] = strtotime($f['to'] . ' +1 day'); }
    if (isset($f['dest'])) { $w[] = 'f.dest = :dest'; $bind[':dest'] = $f['dest']; }
    if (isset($f['type'])) { $w[] = 'a.type = :type'; $bind[':type'] = $f['type']; }
    if (isset($f['ac'])) { $w[] = "a.type IN ('" . implode("','", Silhouette::types($f['ac'])) . "')"; }
    if (isset($f['op'])) { $w[] = self::OPERATOR . ' = :op'; $bind[':op'] = $f['op']; }
    $this->db_conn->exec('DROP TABLE IF EXISTS temp.sel');
    $st = $this->db_conn->prepare('CREATE TEMP TABLE sel AS SELECT f.id, f.hex, f.dest, f.first, f.last, f.messages, f.best_level, f.one,
      CASE f.hex WHEN \'\' THEN f.reg ELSE f.hex END AS craft, COALESCE(a.reg, f.reg) AS reg, a.type, a.model, ' . self::OPERATOR . ' AS operator
      FROM ' . self::counted() . ' f LEFT JOIN aircraft a ON ' . self::AIRCRAFT . self::airline() . ' WHERE ' . implode(' AND ', $w));
    foreach ($bind as $k => $v) { $st->bindValue($k, $v, is_int($v) ? SQLITE3_INTEGER : SQLITE3_TEXT); }
    $st->execute();
    $this->db_conn->exec('CREATE UNIQUE INDEX temp.sel_id ON sel (id)');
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

  # the most common first, the names in order where they are as common
  private static function most($n) {
    uksort($n, function ($a, $b) use ($n) { return $n[$b]['n'] <=> $n[$a]['n'] ?: strcmp($a, $b); });
    return array_values($n);
  }

  private function count($f) {
    $now = time();
    $chosen = self::chosen($f);
    $this->select($f);
    $from = isset($f['from']) ? strtotime($f['from']) : 0;
    $to = isset($f['to']) ? min($now, strtotime($f['to'] . ' +1 day') - 1) : $now;
    # half hours of flights, hours of messages: PHP sorts them into days, it knows the station's time zone. How many
    # messages each hour had is known for all aircraft together only, so with a filter a flight's count is at its start
    $flights = $this->all('SELECT first / 1800 * 1800 AS t, SUM(one) AS n FROM sel GROUP BY 1 ORDER BY 1');
    $range = array(':from' => $from, ':to' => $to);
    $hours = $chosen ? $this->all('SELECT first / 3600 * 3600 AS t, SUM(messages) AS n FROM sel GROUP BY 1 ORDER BY 1')
                     : $this->all('SELECT hour AS t, SUM(n) AS n FROM hourly WHERE hour >= :from AND hour <= :to GROUP BY hour ORDER BY hour', $range);
    # each aircraft once for each of its operators, the one with the most flights first
    $fleet = $this->all("SELECT craft, hex, COALESCE(MAX(reg), craft) AS name, type, model, operator, SUM(one) AS n, MIN(first) AS t FROM sel WHERE craft <> '' GROUP BY craft, operator ORDER BY 7 DESC, 3");
    $craft = $operators = $types = array();
    foreach ($fleet as $r) {
      $k = $r['craft'];
      if (!isset($craft[$k])) { $craft[$k] = array('n' => 0) + $r; }
      $craft[$k]['n'] += $r['n']; $craft[$k]['t'] = min($craft[$k]['t'], $r['t']);
      if ((string) $r['operator'] !== '') { $operators[$r['operator']] = array('name' => $r['operator'], 'n' => ($operators[$r['operator']]['n'] ?? 0) + $r['n']); }
      if ((string) $r['type'] !== '') { $types[$r['type']] = array('name' => $r['type'], 'model' => $r['model'], 'n' => ($types[$r['type']]['n'] ?? 0) + $r['n']); }
    }
    $kinds = array_fill_keys(array_merge(Silhouette::KINDS, array('')), 0);
    foreach ($craft as $r) { $kinds[Silhouette::kind($r['type'])]++; }
    $unknown = array_pop($kinds);
    arsort($kinds);
    $kinds = array_filter($kinds + array('' => $unknown));

    $met = array_values($craft);
    usort($met, function ($a, $b) { return $a['t'] <=> $b['t']; });
    $start = $this->all('SELECT MIN(t) AS t FROM (SELECT MIN(first) AS t FROM flights UNION ALL SELECT MIN(hour) FROM hourly)')[0]['t'] ?? $now;
    $first = min($to, max($from, $start));
    list($by, $time) = self::periods($first, $to);
    foreach (array('flights' => $flights, 'messages' => $hours) as $k => $rows) { self::sort($time, $k, $rows); }
    self::sort($time, 'aircraft', array_map(function ($r) { return array('t' => $r['t'], 'n' => 1); }, $met));
    foreach ($time as $i => $b) { $time[$i]['aircraft'] += $time[$i - 1]['aircraft'] ?? 0; }

    # messages in each hour of the week, on average over all such hours there were, silent ones too
    $week = $slots = array_fill(0, 7, array_fill(0, 24, 0));
    $days = array();
    foreach ($hours as $r) {
      list($d, $h, $day) = explode(' ', date('N G Y-m-d', $r['t']));
      $week[$d - 1][$h] += $r['n'];
      $days[$day] = ($days[$day] ?? 0) + $r['n'];
    }
    for ($t = $first - $first % 3600; $t <= $to; $t += 3600) { list($d, $h) = explode(' ', date('N G', $t)); $slots[$d - 1][$h]++; }
    foreach ($week as $d => $row) { foreach ($row as $h => $n) { $week[$d][$h] = $slots[$d][$h] ? round($n / $slots[$d][$h], $chosen ? 2 : 1) : 0; } }
    arsort($days);

    $dests = array_map(function ($r) { return array('code' => $r['dest'], 'name' => \Lib\Airports::name($r['dest']), 'n' => $r['n']); },
      $this->all("SELECT dest, COUNT(*) AS n FROM sel WHERE dest GLOB '[A-Z][A-Z][A-Z][A-Z]' GROUP BY dest ORDER BY n DESC, dest"));
    $records = array();
    foreach (array('messages' => 'messages', 'level' => 'best_level', 'long' => 'last - first') as $k => $what) {
      $r = $this->all("SELECT id, $what AS v FROM sel WHERE $what IS NOT NULL ORDER BY 2 DESC LIMIT 1")[0] ?? null;
      if ($r) { $x = $this->one($r['id']); $records[$k] = array('id' => $x['id'], 'name' => $x['flight'] ?: ($x['reg'] ?: $x['hex']), 'last' => $x['last'], 'v' => $r['v']); }
    }
    $sectors = $f ? $this->farthest('EXISTS (SELECT 1 FROM sel WHERE id = +flight_id) AND rowid > :t ORDER BY rowid DESC LIMIT ' . self::NEWEST, 0, array_fill(0, self::SECTORS, null)) : $this->everywhere();
    $far = $this->best($sectors);
    $operators = self::most($operators); $types = self::most($types);
    $out = array('first' => $first, 'to' => $to, 'at' => $now, 'by' => $by, 'time' => $time, 'week' => $week,
      'flights' => array_sum(array_column($flights, 'n')), 'messages' => array_sum(array_column($hours, 'n')), 'aircraft' => count($craft),
      'airlines' => count($operators), 'types' => count($types), 'places' => count($dests), 'listening' => $this->between($from, $to)['listening']['s'] ?? 0,
      'operators' => array_slice($operators, 0, 10), 'top_types' => array_slice($types, 0, 10), 'dests' => array_map(function ($r) { return array('name' => $r['name'], 'n' => $r['n']); }, array_slice($dests, 0, 10)),
      'regulars' => array_map(function ($r) { return array('name' => $r['name'], 'n' => $r['n'], 'type' => (string) $r['type'], 'operator' => (string) $r['operator']); }, array_slice(self::most($craft), 0, 10)),
      'kinds' => array_map(function ($k, $n) { return array('kind' => $k, 'n' => $n); }, array_keys($kinds), $kinds),
      'channels' => $chosen ? array() : $this->all('SELECT freq, SUM(n) AS n FROM hourly WHERE hour >= :from AND hour <= :to GROUP BY freq ORDER BY freq', $range),
      'cover' => self::wedges($sectors), 'far' => $far ? array('km' => round($far['km']), 'id' => $far['flight_id'], 'name' => $far['flight'] ?: ($far['reg'] ?: $far['hex'])) : null,
      'busiest' => $days ? array('day' => strtotime(array_key_first($days)), 'n' => reset($days)) : null, 'records' => $records);
    # what the filters can be set to
    if (!$f) {
      $names = array_column($operators, 'name'); natcasesort($names);
      usort($types, function ($a, $b) { return strcmp($a['name'], $b['name']); });
      usort($dests, function ($a, $b) { return strcmp($a['name'], $b['name']); });
      $out['choices'] = array('op' => array_values($names), 'type' => array_column($types, 'model', 'name'), 'dest' => array_column($dests, 'name', 'code'));
    }
    return $out;
  }

  # adds rows (t, n), in order, to the periods they are in
  private static function sort(&$time, $key, $rows) {
    $i = 0;
    foreach ($rows as $r) {
      while (isset($time[$i + 1]) && $time[$i + 1]['ts'] <= $r['t']) { $i++; }
      $time[$i][$key] += $r['n'];
    }
  }

  const ORDER = array('flights' => 't.n DESC, t.id DESC', 'last' => 't.last DESC', 'first' => 't.first DESC', 'messages' => 't.messages DESC, t.id DESC', 'reg' => 's.reg IS NULL, s.reg COLLATE NOCASE');

  # every aircraft the filters leave, with what its newest flight says; $limit -1 = all of them
  public function heard($f, $q, $sort, $limit) {
    $this->select(array_filter($f, 'strlen'));
    $w = '1'; $bind = array();
    if ($q !== '') {
      $w = '(' . implode(" LIKE :q ESCAPE '\\' OR ", array('s.reg', 's.hex', 's.type', 's.model', 's.operator')) . " LIKE :q ESCAPE '\\')";
      $bind[':q'] = self::like($q);
    }
    $rows = $this->all("SELECT t.n AS flights, t.messages, t.first, t.last, s.id, s.hex, s.reg, s.type, s.model, s.operator
                        FROM (SELECT MAX(id) AS id, SUM(one) AS n, SUM(messages) AS messages, MIN(first) AS first, MAX(last) AS last FROM sel WHERE craft <> '' GROUP BY craft) t
                        JOIN sel s ON s.id = t.id WHERE $w ORDER BY " . self::ORDER[$sort] . ' LIMIT ' . ($limit < 0 ? -1 : $limit + 1), $bind);
    $this->more = $limit >= 0 && count($rows) > $limit;
    return $limit < 0 ? $rows : array_slice($rows, 0, $limit);
  }
}

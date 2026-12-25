<?php

namespace App\Models;

# Admin > Analytics: sums over the page views Lib\Analytics records. Visitors are counted per day (the
# hash changes daily), so the visitors of several days are the sum of each day's.
class Analytics extends \Lib\Model {
  const RANGES = array(7, 30, 90, 180);

  private function rows($sql, $from) {
    $st = @$this->db_conn->prepare($sql);
    if (!$st) { return array(); }
    $st->bindValue(':from', $from);
    $q = $st->execute();
    $out = array();
    while ($r = $q->fetchArray(SQLITE3_ASSOC)) { $out[] = $r; }
    return $out;
  }

  public function ready() {
    return (bool) @$this->db_conn->querySingle("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'page_views'");
  }

  public function summary($days) {
    $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
    $sums = 'COUNT(*) AS v, COUNT(DISTINCT day || visitor) AS u FROM page_views WHERE day >= :from';
    $count = function ($col, $limit) use ($from, $sums) {          # $col is always one of ours
      return $this->rows("SELECT IFNULL($col, '') AS k, $sums GROUP BY k ORDER BY v DESC, k LIMIT $limit", $from);
    };

    $per = array();
    foreach ($this->rows("SELECT day AS k, $sums GROUP BY day", $from) as $r) { $per[$r['k']] = $r; }
    $series = array();
    for ($i = $days - 1; $i >= 0; $i--) {
      $ts = strtotime('-' . $i . ' days');
      $r = $per[date('Y-m-d', $ts)] ?? array('v' => 0, 'u' => 0);
      $series[] = array('ts' => $ts, 'views' => $r['v'], 'visitors' => $r['u']);
    }
    $hours = array_fill(0, 24, 0);
    foreach ($this->rows("SELECT hour AS k, $sums GROUP BY hour", $from) as $r) { $hours[$r['k']] = $r['v']; }

    $home = 0;
    $countries = array();
    foreach ($this->rows("SELECT lan, country, $sums GROUP BY lan, country ORDER BY v DESC", $from) as $r) {
      if ($r['lan']) { $home += $r['v']; }
      else { $countries[] = \Lib\Analytics::place($r['country']) + array('v' => $r['v'], 'u' => $r['u']); }
    }
    $map = array();
    foreach ($countries as $c) { if ($c['cc'] !== '') { $map[$c['cc']] = array('v' => $c['v'], 'u' => $c['u'], 'n' => $c['name']); } }

    $views = array_sum(array_column($series, 'views'));
    $from7 = array_slice($series, -7);
    $referrers = $count('referrer', 11);
    $direct = 0;
    foreach ($referrers as $i => $r) { if ($r['k'] === '') { $direct = $r['v']; unset($referrers[$i]); } }
    return array(
      'days' => $days, 'series' => $series, 'max' => max(1, max(array_column($series, 'views'))),
      'views' => $views, 'visitors' => array_sum(array_column($series, 'visitors')), 'per_day' => round($views / $days, 1),
      'today' => end($series),
      'week' => array('views' => array_sum(array_column($from7, 'views')), 'visitors' => array_sum(array_column($from7, 'visitors'))),
      'hours' => $hours, 'home' => $home, 'countries' => $countries, 'map' => $map, 'geo' => is_readable(\Lib\Analytics::geoFile()),
      'pages' => $count('path', 15), 'referrers' => $referrers, 'direct' => $direct,
      'devices' => $count('device', 4), 'browsers' => $count('browser', 8), 'langs' => $count('lang', 9),
      'total' => (int) $this->db_conn->querySingle('SELECT COUNT(*) FROM page_views'),
      'first' => $this->db_conn->querySingle('SELECT MIN(ts) FROM page_views'));
  }

  public function reset() {
    return @$this->db_conn->exec('DELETE FROM page_views');
  }
}

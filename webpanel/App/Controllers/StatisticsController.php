<?php

namespace App\Controllers;

# /statistics?days= (Statistics::RANGES, else 30); /statistics/all: everything since the start;
# /statistics/aircraft?q=&sort= and /statistics/csv?q=: every aircraft heard; the last three with History::FILTERS
class StatisticsController extends \Lib\Controller {
  const COVER = 30;          # the coverage reads every position: more days would take seconds on a Pi

  public function indexAction($args) {
    $m = $this->loadModel('Statistics');
    $days = (int) self::text($args, 'days');
    if (!in_array($days, $m::RANGES, true)) { $days = 30; }
    $cover = $m->coverage(min($days, self::COVER));
    $per = $m->days($days);
    \Lib\View::renderTemplate('Statistics/index.html', array('page' => 'statistics', 'ranges' => $m::RANGES, 'days' => $days,
      'totals' => $m->totals(), 'hours' => $m->hours(48), 'per_day' => $per['days'], 'clock' => $per['clock'],
      'channels' => $m->channels($days), 'operators' => $m->operators($days), 'types' => $m->types($days), 'dests' => $m->dests($days), 'regulars' => $m->regulars($days),
      'records' => $m->records($days), 'far' => $cover['far'], 'cover_days' => min($days, self::COVER),
      'cover' => $m::wedges($cover['sectors']), 'time' => $m->time($days)));
  }

  # the filters of the pages below: days, operator, kind and type of aircraft, destination; what can't be is left out
  private static function asked($args) {
    $f = array();
    foreach (\App\Models\History::FILTERS as $k) { $f[$k] = self::text($args, $k); }
    foreach (array('from', 'to') as $k) {
      $d = \DateTime::createFromFormat('!Y-m-d', $f[$k]);
      if (!$d || $d->format('Y-m-d') !== $f[$k] || $f[$k] < '2000-01-01' || $f[$k] > '2099-12-31') { $f[$k] = ''; }
    }
    if ($f['from'] !== '' && $f['to'] !== '' && $f['from'] > $f['to']) { list($f['from'], $f['to']) = array($f['to'], $f['from']); }
    if (!in_array($f['ac'], \Lib\Silhouette::KINDS, true)) { $f['ac'] = ''; }
    return $f;
  }

  private static function address($path, $f) {
    $f = array_filter($f, 'strlen');
    return $path . ($f ? '?' . http_build_query($f, '', '&', PHP_QUERY_RFC3986) : '');
  }

  public function allAction($args) {
    $m = $this->loadModel('History');
    $f = self::asked($args);
    $all = $m->summary();
    $choices = $all['choices'];
    $on = implode('', $f) !== '';
    if ($on) { $all = $m->summary($f); }
    unset($all['choices']);
    \Lib\View::renderTemplate('Statistics/all.html', array('page' => 'statistics', 'all' => $all, 'f' => $f, 'on' => $on, 'choices' => $choices, 'kinds' => \Lib\Silhouette::KINDS,
      'part' => $f['op'] . $f['ac'] . $f['type'] . $f['dest'] !== '', 'list' => self::address('/statistics/aircraft', $f)));
  }

  public function aircraftAction($args) {
    $m = $this->loadModel('History');
    $f = self::asked($args);
    $q = self::text($args, 'q');
    $sort = self::text($args, 'sort');
    if (!isset($m::ORDER[$sort])) { $sort = 'flights'; }
    $rows = $m->heard($f, $q, $sort, $m::LIMIT);
    \Lib\View::renderTemplate('Statistics/aircraft.html', array('page' => 'statistics', 'now' => time(), 'q' => $q, 'sort' => $sort, 'orders' => array_keys($m::ORDER),
      'f' => $f, 'on' => implode('', $f) . $q !== '', 'choices' => $m->summary()['choices'], 'kinds' => \Lib\Silhouette::KINDS,
      'start' => self::address('/statistics/all', $f), 'csv' => self::address('/statistics/csv', $f + array('q' => $q)),
      'rows' => $rows, 'more' => $m->more, 'types' => array_unique(array_column($rows, 'type'))));
  }

  public function csvAction($args) {
    self::csv($this->loadModel('History')->heard(self::asked($args), self::text($args, 'q'), 'first', -1), 'aircraft',
      array('reg', 'type', 'model', 'operator', 'hex', 'first', 'last', 'flights', 'messages'));
  }
}

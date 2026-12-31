<?php

namespace App\Controllers;

# /statistics?days= (Statistics::RANGES, else 30); /statistics/all: everything since the start;
# /statistics/aircraft?q=&sort= and /statistics/csv: every aircraft heard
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

  public function allAction($args) {
    $m = $this->loadModel('History');
    \Lib\View::renderTemplate('Statistics/all.html', array('page' => 'statistics', 'all' => $m->summary()));
  }

  public function aircraftAction($args) {
    $m = $this->loadModel('History');
    $q = self::text($args, 'q');
    $sort = self::text($args, 'sort');
    if (!isset($m::ORDER[$sort])) { $sort = 'flights'; }
    $rows = $m->heard($q, $sort, $m::LIMIT);
    \Lib\View::renderTemplate('Statistics/aircraft.html', array('page' => 'statistics', 'now' => time(), 'q' => $q, 'sort' => $sort, 'orders' => array_keys($m::ORDER),
      'rows' => $rows, 'more' => $m->more, 'types' => array_unique(array_column($rows, 'type'))));
  }

  public function csvAction($args) {
    self::csv($this->loadModel('History')->heard('', 'first', -1), 'aircraft',
      array('reg', 'type', 'model', 'operator', 'hex', 'first', 'last', 'flights', 'messages'));
  }
}

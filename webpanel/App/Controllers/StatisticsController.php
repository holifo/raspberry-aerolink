<?php

namespace App\Controllers;

# /statistics?days= (Statistics::RANGES, else 30)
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
}

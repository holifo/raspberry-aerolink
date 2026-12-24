<?php

namespace App\Controllers;

class StatisticsController extends \Lib\Controller {
  public function indexAction($args) {
    $m = $this->loadModel('Statistics');
    $cover = $m->coverage(30);
    \Lib\View::renderTemplate('Statistics/index.html', array('page' => 'statistics', 'totals' => $m->totals(),
      'hours' => $m->hours(48), 'channels' => $m->channels(30), 'operators' => $m->operators(30),
      'far' => $cover['far'], 'cover' => $m::wedges($cover['sectors']), 'time' => $m->time(7)));
  }
}

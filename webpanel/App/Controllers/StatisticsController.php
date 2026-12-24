<?php

namespace App\Controllers;

class StatisticsController extends \Lib\Controller {
  public function indexAction($args) {
    $m = $this->loadModel('Statistics');
    \Lib\View::renderTemplate('Statistics/index.html', array('page' => 'statistics', 'totals' => $m->totals(),
      'hours' => $m->hours(48), 'channels' => $m->channels(30), 'operators' => $m->operators(30),
      'far' => $m->farthest(30), 'time' => $m->time(7)));
  }
}

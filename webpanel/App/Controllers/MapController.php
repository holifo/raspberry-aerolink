<?php

namespace App\Controllers;

use Config\Config;

class MapController extends \Lib\Controller {
  const HOURS = [1, 6, 24, 168];

  public function indexAction($args) {
    \Lib\View::renderTemplate('Map/index.html', array('page' => 'map', 'hours' => self::HOURS));
  }

  public function dataAction($args) {
    $h = (int) self::text($args, 'hours');
    $h = in_array($h, self::HOURS, true) ? $h : 6;
    self::json(array('station' => array(Config::LAT, Config::LON), 'hours' => $h, 'now' => time(),
                     'flights' => $this->loadModel('Flights')->tracks(time() - $h * 3600)));
  }
}

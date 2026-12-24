<?php

namespace App\Controllers;

use Lib\View;
use Lib\Security;
use Lib\Station;

# /live: every channel's signal, for everyone, and the newest messages for who may read them.
class LiveController extends \Lib\Controller {
  const NEWEST = 25;

  public function indexAction($args) {
    $read = Security::canRead();
    if ($read) { header('Cache-Control: no-store'); }
    View::renderTemplate('Live/index.html', array('page' => 'live',
      'messages' => $read ? array_slice($this->loadModel('Messages')->newest('', '', 0), 0, self::NEWEST) : null));
  }

  public function dataAction($args) {
    self::json(array('now' => time(), 'receivers' => Station::receivers(), 'channels' => Station::signal()));
  }
}

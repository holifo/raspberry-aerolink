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

  # the spectra since the rows the page has: ?vdl2=SEQ&acars=SEQ
  public function spectrumAction($args) {
    $out = array();
    foreach (array('vdl2', 'acars') as $link) {
      $after = self::text($args, $link);
      $s = Station::spectrum($link, ctype_digit($after) ? (int) $after : 0);
      if ($s) { $out[] = $s; }
    }
    self::json(array('spectra' => $out));
  }

  public function dataAction($args) {
    $receivers = Station::receivers();
    if (Security::isAdmin()) {
      header('Cache-Control: no-store');
      $checks = Station::checks();
      foreach ($receivers as $k => $r) { $receivers[$k]['check'] = $checks[$r['link']] ?? array('gain' => '', 'clipped' => null, 'quiet' => 0); }
    }
    self::json(array('now' => time(), 'receivers' => $receivers, 'channels' => Station::signal()));
  }
}

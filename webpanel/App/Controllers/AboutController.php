<?php

namespace App\Controllers;

class AboutController extends \Lib\Controller {
  public function indexAction($args) {
    \Lib\View::renderTemplate('About/index.html', array('page' => 'about',
      'changes' => \Lib\Changelog::releases('https://github.com/holifo/raspberry-aerolink')));
  }
}

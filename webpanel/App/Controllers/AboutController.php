<?php

namespace App\Controllers;

use Config\Config;

# /about, and what the phone app needs: /about/manifest and /about/news.
class AboutController extends \Lib\Controller {
  public function indexAction($args) {
    \Lib\View::renderTemplate('About/index.html', array('page' => 'about',
      'changes' => \Lib\Changelog::releases('https://github.com/holifo/raspberry-aerolink')));
  }

  public function manifestAction($args) {
    header('Content-Type: application/manifest+json; charset=utf-8');
    header('Cache-Control: max-age=86400');
    $icon = function ($file, $size) { return array('src' => "/assets/web_img/$file.png", 'sizes' => $size . 'x' . $size, 'type' => 'image/png'); };
    echo json_encode(array(
      'id' => '/', 'name' => 'Raspberry-AeroLink · ' . Config::STATION_TITLE, 'short_name' => 'AeroLink',
      'start_url' => '/flights', 'scope' => '/', 'display' => 'standalone',
      'background_color' => '#0b1220', 'theme_color' => '#343a40',
      'icons' => array($icon('icon-192', 192), $icon('icon-512', 512), $icon('icon-maskable-512', 512) + array('purpose' => 'maskable')),
    ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
  }

  # what the notifications ask every few minutes (app.js): the station's state and the newest aircraft
  # heard for the first time. Public, like the flights list.
  public function newsAction($args) {
    $s = \Lib\Station::status();
    self::json(array('state' => $s['state'], 'first' => $this->loadModel('Flights')->newestFirst()));
  }
}

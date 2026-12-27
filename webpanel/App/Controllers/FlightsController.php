<?php

namespace App\Controllers;

use Lib\View;
use Lib\Security;
use Lib\Silhouette;

# /flights: who was heard; /flights/csv: the same list as a file; /flights/show?id=: one flight.
class FlightsController extends \Lib\Controller {
  # what the list shows: ?q= (every day) and ?day=YYYY-MM-DD, else the last hours; ?ac= kind of
  # aircraft, ?op= operator, ?pos=1 with a position, ?new=1 first time heard; ?sort= and ?dir=
  private static function asked($args) {
    $f = array();
    foreach (array('q', 'day', 'ac', 'op', 'pos', 'new', 'sort', 'dir') as $k) { $f[$k] = self::text($args, $k); }
    $t = \DateTime::createFromFormat('!Y-m-d', $f['day']);
    if (!$t || $t->format('Y-m-d') !== $f['day']) { $f['day'] = ''; }
    if (!in_array($f['ac'], Silhouette::KINDS, true)) { $f['ac'] = ''; }
    $f['pos'] = $f['pos'] === '1' ? '1' : '';
    $f['new'] = $f['new'] === '1' ? '1' : '';
    if (!isset(\App\Models\Flights::SORT[$f['sort']])) { $f['sort'] = 'last'; $f['dir'] = ''; }
    if (!in_array($f['dir'], array('asc', 'desc'), true)) { $f['dir'] = self::first($f['sort']); }
    return $f;
  }

  # the order a heading gives first: names from A, the newest, the most and the strongest first
  private static function first($sort) {
    return in_array($sort, array('last', 'messages', 'level'), true) ? 'desc' : 'asc';
  }

  # the list's address with these changes; what is as usual is left out
  private static function address($f, $change = array(), $path = '/flights') {
    $f = array_merge($f, $change);
    if ($f['sort'] === 'last' && $f['dir'] === 'desc') { $f['sort'] = $f['dir'] = ''; }
    $f = array_filter($f, function ($v) { return $v !== ''; });
    return $path . ($f ? '?' . http_build_query($f, '', '&', PHP_QUERY_RFC3986) : '');
  }

  public function indexAction($args) {
    $model = $this->loadModel('Flights');
    $f = self::asked($args);
    $heads = array();
    foreach (array_keys(\App\Models\Flights::SORT) as $k) {
      $on = $f['sort'] === $k;
      $heads[$k] = array('on' => $on ? $f['dir'] : '', 'url' => self::address($f, array('sort' => $k, 'dir' => $on ? ($f['dir'] === 'asc' ? 'desc' : 'asc') : self::first($k))));
    }
    $flights = $model->find($f);
    View::renderTemplate('Flights/index.html', array('page' => 'flights', 'now' => time(), 'f' => $f, 'flights' => $flights, 'more' => $model->more,
      'types' => array_unique(array_column($flights, 'type')), 'heads' => $heads, 'operators' => $model->operators($f), 'kinds' => Silhouette::KINDS, 'csv' => self::address($f, array(), '/flights/csv'),
      'filtered' => $f['q'] . $f['day'] . $f['ac'] . $f['op'] . $f['pos'] . $f['new'] !== '',
      'reset' => self::address($f, array('q' => '', 'day' => '', 'ac' => '', 'op' => '', 'pos' => '', 'new' => ''))));
  }

  public function dataAction($args) {
    $model = $this->loadModel('Flights');
    $f = self::asked($args);
    self::json(array('now' => time(), 'station' => \Lib\Station::status()) + $f + array('flights' => $model->find($f), 'more' => $model->more));
  }

  # the list as a file for a spreadsheet, up to 5000 flights
  public function csvAction($args) {
    $rows = $this->loadModel('Flights')->find(self::asked($args), 5000);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="flights-' . date('Y-m-d') . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $cols = array('flight', 'reg', 'type', 'model', 'operator', 'dest', 'dest_name', 'hex', 'first', 'last', 'messages', 'best_level');
    fputcsv($out, $cols, ',', '"', '');
    foreach ($rows as $r) {
      $r['dest_name'] = \Lib\Airports::city((string) $r['dest']);
      fputcsv($out, array_map(function ($k) use ($r) {
        if ($k === 'first' || $k === 'last') { return date('Y-m-d H:i:s', $r[$k]); }
        # a flight's name comes from the air: a spreadsheet must not take it for a formula
        return is_string($r[$k]) && preg_match('/^[=+\-@\t\r]/', $r[$k]) ? "'" . $r[$k] : $r[$k];
      }, $cols), ',', '"', '');
    }
  }

  public function statusAction($args) {
    self::json(\Lib\Station::status());
  }

  # where the aircraft's photo is, for photo.js
  public function photoAction($args) {
    $id = self::text($args, 'id');
    $f = ctype_digit($id) ? $this->loadModel('Flights')->one((int) $id) : null;
    self::json((object) ($f ? \Lib\Photo::of($f['hex'], $f['reg']) : array()));
  }

  # the aircraft at FlightAware: by its address, else by its registration
  private static function flightaware($f) {
    if (preg_match('/^[0-9A-F]{6}$/Di', (string) $f['hex'])) { return 'https://www.flightaware.com/live/modes/' . $f['hex'] . '/redirect'; }
    $reg = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $f['reg']));
    return $reg === '' ? '' : 'https://www.flightaware.com/resources/registration/' . $reg;
  }

  public function showAction($args) {
    $model = $this->loadModel('Flights');
    $id = self::text($args, 'id');
    $f = ctype_digit($id) ? $model->one((int) $id) : null;
    if (!$f) {
      \Lib\Router::notFound();
      return;
    }
    $read = Security::canRead();
    $m = null; $messages = null;
    if ($read) {
      header('Cache-Control: no-store');
      $list = $this->loadModel('Messages');
      $m = array('q' => self::text($args, 'q'), 'kind' => self::text($args, 'kind'), 'dir' => self::text($args, 'dir'), 'order' => self::text($args, 'order'));
      if (!in_array($m['kind'], \App\Models\Messages::KINDS, true)) { $m['kind'] = ''; }
      if (!in_array($m['dir'], array('up', 'down'), true)) { $m['dir'] = ''; }
      if ($m['order'] !== 'old') { $m['order'] = ''; }
      $messages = $list->ofFlight($f['id'], $m);
    }
    View::renderTemplate('Flights/show.html', array(
      'page' => 'flights', 'f' => $f, 'positions' => $model->positions($f['id']), 'levels' => $model->levels($f['id']),
      'before' => $model->before($f), 'dest' => \Lib\Airports::valid($f['dest']) ? \Lib\Airports::name($f['dest']) : '',
      'flightaware' => self::flightaware($f), 'photo' => \Config\Config::AIRCRAFT_PHOTOS && \Lib\Photo::known($f['hex'], $f['reg']),
      'messages' => $messages, 'm' => $m, 'kinds' => $read ? \App\Models\Messages::KINDS : array(),
      'keep_days' => \Config\Config::KEEP_DAYS));
  }
}

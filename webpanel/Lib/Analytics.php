<?php

namespace Lib;

use Config\Config;

# Page analytics (Admin > Analytics, setting page_analytics), from Raspberry-SatWX. Every view of a
# public page (not the admin pages, nor the data the pages fetch) is one row of the station's own table
# page_views; nothing leaves the station. No address is kept: a visitor is a hash of the address and
# browser with a salt that changes every day, so a person is counted once a day but can't be followed
# from one day to the next. The country is looked up here, in db/geoip.sqlite (DB-IP's free list,
# scripts/geoip_update.sh). Bots, link previews and the owner's own views are left out.
class Analytics {
  const KEEP_DAYS = 180;
  # controller => actions that are pages people look at
  const PAGES = array('flights' => array('index', 'show'), 'live' => array('index'), 'map' => array('index'),
                      'statistics' => array('index', 'all', 'aircraft'), 'messages' => array('index'), 'about' => array('index'));
  const BOTS = '/bot|crawl|spider|slurp|facebookexternalhit|embedly|preview|whatsapp|telegram|discord|skype|curl|wget|python|httpclient|okhttp|go-http|java\/|libwww|headless|lighthouse|monitor|uptime|scan/i';

  public static function record($controller, $action) {
    try {
      if (!Config::PAGE_ANALYTICS || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { return; }
      if (!in_array($action, self::PAGES[$controller] ?? array(), true)) { return; }
      $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
      if ($ua === '' || preg_match(self::BOTS, $ua) || Security::signedIn()) { return; }
      if (stripos(($_SERVER['HTTP_SEC_PURPOSE'] ?? '') . ($_SERVER['HTTP_PURPOSE'] ?? ''), 'prefetch') !== false) { return; }

      $ip = Security::ip();
      $lan = Security::isLan($ip);
      $day = date('Y-m-d');
      $ref = strtolower((string) parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST));
      $self = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));

      $db = new \SQLite3(Config::DB_FILE);
      $db->busyTimeout(1500);
      $st = @$db->prepare('INSERT INTO page_views (ts, day, hour, path, visitor, device, browser, lang, referrer, lan, country)
                           VALUES (:ts, :day, :hour, :path, :visitor, :device, :browser, :lang, :ref, :lan, :cc)');
      if (!$st) { return; }                      # the table isn't there yet
      $st->bindValue(':ts', time(), SQLITE3_INTEGER);
      $st->bindValue(':day', $day);
      $st->bindValue(':hour', (int) date('G'), SQLITE3_INTEGER);
      $st->bindValue(':path', '/' . $controller . ($action === 'index' ? '' : '/' . $action));
      $st->bindValue(':visitor', substr(Security::hash('visitor|' . $day, $ip . '|' . $ua), 0, 16));
      $st->bindValue(':device', self::device($ua));
      $st->bindValue(':browser', self::browser($ua));
      $st->bindValue(':lang', Lang::code());
      $st->bindValue(':ref', $ref === '' || $ref === $self ? null : substr(preg_replace('/^www\./', '', $ref), 0, 80));
      $st->bindValue(':lan', $lan ? 1 : 0, SQLITE3_INTEGER);
      $st->bindValue(':cc', $lan ? null : self::country($ip));
      @$st->execute();
      if (mt_rand(1, 200) === 1) { @$db->exec('DELETE FROM page_views WHERE ts < ' . (time() - self::KEEP_DAYS * 86400)); }
      $db->close();
    } catch (\Throwable $e) {
      error_log('page analytics: ' . $e->getMessage());
    }
  }

  public static function geoFile() {
    return dirname(Config::DB_FILE) . '/geoip.sqlite';
  }

  # the two-letter country code of an address (scripts/tools/geoip.py makes the table), or null
  public static function country($ip) {
    $bin = @inet_pton($ip);
    if ($bin === false || !is_readable(self::geoFile())) { return null; }
    if (strlen($bin) === 16 && substr($bin, 0, 12) === str_repeat("\0", 10) . "\xff\xff") { $bin = substr($bin, 12); }
    $v4 = strlen($bin) === 4;
    try {
      $db = new \SQLite3(self::geoFile(), SQLITE3_OPEN_READONLY);
      $st = $db->prepare('SELECT e, cc FROM ' . ($v4 ? 'v4' : 'v6') . ' WHERE s <= :k ORDER BY s DESC LIMIT 1');
      $key = $v4 ? unpack('N', $bin)[1] : $bin;
      $st->bindValue(':k', $key, $v4 ? SQLITE3_INTEGER : SQLITE3_BLOB);
      $r = $st->execute()->fetchArray(SQLITE3_ASSOC);
      $db->close();
      $in = $r && ($v4 ? $key <= $r['e'] : strcmp($key, $r['e']) <= 0);
      return $in && preg_match('/^[A-Z]{2}$/', $r['cc']) ? $r['cc'] : null;
    } catch (\Throwable $e) {
      return null;
    }
  }

  # a code as people read it: 🇬🇷 and Greece, in the visitor's language
  public static function place($cc) {
    if (!is_string($cc) || !preg_match('/^[A-Z]{2}$/', $cc)) { return array('cc' => '', 'flag' => '', 'name' => ''); }
    $name = class_exists('Locale') ? (string) \Locale::getDisplayRegion('-' . $cc, Lang::locale()) : '';
    return array('cc' => $cc, 'flag' => mb_chr(0x1F1E6 + ord($cc[0]) - 65) . mb_chr(0x1F1E6 + ord($cc[1]) - 65), 'name' => $name ?: $cc);
  }

  private static function device($ua) {
    if (preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $ua)) { return 'tablet'; }
    return preg_match('/Mobi|iPhone|Android/i', $ua) ? 'phone' : 'desktop';
  }

  private static function browser($ua) {
    foreach (array('Edg/' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung', 'Firefox/' => 'Firefox', 'FxiOS' => 'Firefox',
                   'CriOS' => 'Chrome', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari') as $k => $v) {
      if (strpos($ua, $k) !== false) { return $v; }
    }
    return 'other';
  }
}

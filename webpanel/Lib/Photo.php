<?php

namespace Lib;

use Config\Config;

# A photo of an aircraft from airport-data.com's thumbnail service (setting aircraft_photos). Only where the
# photo is, its page and the photographer are kept, never the picture: the visitor's browser loads that
# from there. The page always shows the photographer and links to the photo's page.
class Photo {
  const API = 'https://airport-data.com/api/ac_thumb.json';
  const HOST = '~^https://(www\.)?airport-data\.com/[\w./%-]+$~D';
  const FOUND = 30 * 86400;
  const NONE = 7 * 86400;          # nobody has sent one yet
  const FAILED = 600;              # the site doesn't answer

  # array(image, link, author), or an empty one. By the registration when it is known: the site tries an address
  # first, and one that was heard wrong or has moved to another aircraft would show that one
  public static function of($hex, $reg) {
    $hex = strtoupper((string) $hex);
    $reg = strtoupper((string) $reg);
    if (!Config::AIRCRAFT_PHOTOS || !self::known($hex, $reg)) { return array(); }
    $name = $reg !== '' ? $reg : $hex;
    $by = $reg !== '' ? 'r' : 'm';
    try {
      $db = new \SQLite3(Config::DB_FILE);
      $db->busyTimeout(1500);
      $st = @$db->prepare('SELECT image, link, author FROM photos WHERE aircraft = :a AND until > :now');
      if (!$st) { return array(); }              # the table isn't there yet
      $st->bindValue(':a', $name);
      $st->bindValue(':now', time(), SQLITE3_INTEGER);
      $r = $st->execute()->fetchArray(SQLITE3_ASSOC);
      if (!$r) {
        $db->close();                            # nothing is held open while the other site is asked
        list($r, $keep) = self::ask($by, $name);
        $db = new \SQLite3(Config::DB_FILE);
        $db->busyTimeout(1500);
        $st = $db->prepare('INSERT OR REPLACE INTO photos (aircraft, until, image, link, author) VALUES (:a, :u, :i, :l, :p)');
        $st->bindValue(':a', $name);
        $st->bindValue(':u', time() + $keep, SQLITE3_INTEGER);
        foreach (array(':i' => 'image', ':l' => 'link', ':p' => 'author') as $k => $v) { $st->bindValue($k, $r[$v] ?? null); }
        @$st->execute();
        if (mt_rand(1, 100) === 1) { @$db->exec('DELETE FROM photos WHERE until < ' . time()); }
      }
      $db->close();
      return empty($r['image']) ? array() : $r;
    } catch (\Throwable $e) {
      error_log('aircraft photo: ' . $e->getMessage());
      return array();
    }
  }

  # there is something to look for: they come from the air, so only what looks like one is sent on
  public static function known($hex, $reg) {
    return preg_match('/^([0-9A-F]{6})?$/Di', (string) $hex) && preg_match('/^([A-Z0-9-]{2,10})?$/Di', (string) $reg) && $hex . $reg !== '';
  }

  # the photo and how long that answer is good for
  private static function ask($by, $name) {
    $url = (getenv('AL1_PHOTO_API') ?: self::API) . '?' . http_build_query(array($by => $name, 'n' => 1));
    $body = @file_get_contents($url, false, stream_context_create(array('http' => array(
      'timeout' => 4.0, 'ignore_errors' => true, 'follow_location' => 0, 'user_agent' => 'Raspberry-AeroLink'))), 0, 20000);
    $j = json_decode((string) $body, true);
    $status = is_array($j) ? ($j['status'] ?? null) : null;
    if ($status === 404) { return array(array(), self::NONE); }
    if ($status !== 200) { return array(array(), self::FAILED); }
    $p = $j['data'][0] ?? array();
    foreach (array('image', 'link', 'photographer') as $k) { if (!is_string($p[$k] ?? null)) { return array(array(), self::NONE); } }
    $author = trim(mb_substr($p['photographer'], 0, 80));
    if (!preg_match(self::HOST, $p['image']) || !preg_match(self::HOST, $p['link']) || $author === '') { return array(array(), self::NONE); }
    return array(array('image' => $p['image'], 'link' => $p['link'], 'author' => $author), self::FOUND);
  }
}

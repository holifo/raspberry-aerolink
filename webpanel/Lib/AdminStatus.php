<?php

namespace Lib;

use Config\Config;

# The status strip at the top of Admin > Settings (Views/Admin/status.html, v1.12.0): one line in green, orange
# or red, four tiles and what needs attention, each with a link. The receivers, the disk and the messages are read
# now; the rest is what scripts/alerts.sh found in its last run (every 10 minutes) and the nightly backup's result.
class AdminStatus {
  # an alert's text and where it is looked into; what is read now (service, fault_*) isn't taken from here
  const PROBLEMS = array('quiet_vdl2' => array('ov_quiet', '/live', 'VDL2'), 'quiet_acars' => array('ov_quiet', '/live', 'ACARS'),
    'disk' => array('ov_full', '/admin/log', ''), 'hot' => array('ov_hot', '/admin/log', ''),
    'power' => array('ov_power', '/admin/log', ''), 'cert' => array('ov_cert', '/admin/log', ''));

  public static function build($db) {
    $now = time();
    $todo = array();
    $add = function ($level, $key, $link, $n = '', $detail = '') use (&$todo) {
      $todo[] = array('level' => $level, 'key' => $key, 'link' => $link, 'n' => $n, 'detail' => $detail);
    };
    $rx = self::receivers($add);
    $disk = self::disk();
    $a = Machine::file('alerts.json');
    $found = array();
    if (($a['made'] ?? 0) > $now - 3600) {
      foreach ($a['alerts'] ?? array() as $al) { $found[$al['key'] ?? ''] = (string) ($al['text'] ?? ''); }
    } else {
      $add('warn', 'ov_nochecks', '/admin/log');
    }
    if ($disk && $disk['state'] !== 'ok' && !isset($found['disk'])) { $add($disk['state'], 'ov_full', '/admin/log'); }
    foreach ($found as $k => $text) {
      if (!isset(self::PROBLEMS[$k])) { continue; }
      list($key, $link, $n) = self::PROBLEMS[$k];
      $add($k === 'disk' ? 'bad' : 'warn', $key, $link, $n, $text);
    }
    $b = Machine::file('backup.json');
    if (($b['ok'] ?? null) === false) {
      $add('warn', 'ov_backup', '/admin/log', '', (string) ($b['text'] ?? ''));
    } elseif (Config::BACKUPS && $b && ($b['made'] ?? 0) < $now - 2 * 86400) {
      $add('warn', 'ov_backup_old', '/admin/log');
    }
    $u = Update::status();
    if ($u && $u['status'] === 'update') { $add('info', 'upd_footer', '/about', $u['latest'] ?? ''); }
    if ($u && $u['status'] === 'install') { $add('info', 'ov_install', '/about', $u['repo'] ?? ''); }
    $rank = array('bad' => 0, 'warn' => 1, 'info' => 2);
    usort($todo, function ($x, $y) use ($rank) { return $rank[$x['level']] - $rank[$y['level']]; });
    return array('level' => $todo && $todo[0]['level'] !== 'info' ? $todo[0]['level'] : 'ok', 'todo' => $todo,
                 'receiver' => $rx, 'signal' => self::signal($db, $now), 'disk' => $disk,
                 'messages' => (int) $db->querySingle('SELECT COUNT(*) FROM messages WHERE ts > ' . ($now - 3600)));
  }

  # red when nothing is received until somebody does something; a pause for a satellite is as it should be
  private static function receivers($add) {
    if (Station::stale()) {
      $add('bad', 'ov_service', '/admin/log');
      return array('state' => 'bad', 'text' => 'st_off', 'reason' => '', 'until' => '', 'names' => array());
    }
    $d = Station::details();
    $names = $count = array();
    foreach ($d['receivers'] as $r) { $names[] = strtoupper($r['link']) . ($r['serial'] !== '' ? ' · ' . $r['serial'] : ''); }
    $paused = null;
    foreach (Station::receivers() as $r) {
      $count[$r['state']] = ($count[$r['state']] ?? 0) + 1;
      if ($r['state'] === 'paused') { $paused = $r; }
    }
    $works = isset($count['listening']) || $paused;
    foreach ($d['faults'] as $link => $why) { $add($works ? 'warn' : 'bad', 'ov_fault', '/admin/log', $link, $why); }
    $text = isset($count['listening']) ? 'st_listening' : ($paused ? 'st_paused' : (isset($count['fault']) ? 'st_fault' : ''));
    $wait = $text === 'st_paused';
    return array('state' => isset($count['fault']) ? ($works ? 'warn' : 'bad') : ($text === 'st_listening' ? 'ok' : 'none'), 'text' => $text,
                 'reason' => $wait ? $paused['reason'] : '', 'until' => $wait ? $paused['until'] : '', 'names' => $names);
  }

  # the last message's level and the average of its kind (VDL2 or ACARS), which is counted once an hour
  private static function signal($db, $now) {
    $r = $db->querySingle('SELECT level, freq FROM messages WHERE level IS NOT NULL ORDER BY ts DESC LIMIT 1', true);
    if (!$r) { return null; }
    $avg = null;
    if (Config::KEEP_DAYS >= 30) {
      $acars = $r['freq'] && $r['freq'] < 135000000;
      $name = $acars ? 'level:acars' : 'level:vdl2';
      $k = $db->querySingle("SELECT ts, data FROM summary WHERE name = '$name'", true);
      if ($k && $k['ts'] > $now - 3600 && $k['ts'] <= $now) {
        $avg = (float) $k['data'];
      } else {
        $avg = $db->querySingle('SELECT AVG(level) FROM messages WHERE ts > ' . ($now - 30 * 86400) . ' AND freq ' . ($acars ? '<' : '>=') . ' 135000000');
        if ($avg !== null) { @$db->exec("INSERT OR REPLACE INTO summary (name, ts, data) VALUES ('$name', $now, '" . round($avg, 2) . "')"); }
      }
    }
    return array('last' => $r['level'], 'avg' => $avg);
  }

  private static function disk() {
    $total = @disk_total_space(Config::LIVE_PATH);
    $free = @disk_free_space(Config::LIVE_PATH);
    if (!$total || $free === false) { return null; }
    $pct = (int) round(100 * (1 - $free / $total));
    return array('free' => $free / 1e9, 'pct' => $pct, 'state' => $pct >= 95 ? 'bad' : ($pct >= 90 ? 'warn' : 'ok'));
  }
}

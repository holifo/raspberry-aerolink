<?php

namespace Lib;

use Config\Config;

# For Admin > Live log: how the computer is doing, and the end of the station's log.
class Machine {
  const FIRST = 524288;      # bytes read on the first look, and lines sent of them
  const LINES = 2000;
  const STEP = 262144;

  # one of the files the scripts write for the web panel
  public static function file($name) {
    $d = json_decode((string) @file_get_contents(Config::LIVE_PATH . '/' . $name), true);
    return is_array($d) ? $d : array();
  }

  # what the machine doesn't tell is left out
  public static function stats() {
    $s = array('time' => time(), 'host' => gethostname());
    $a = self::cpu(); usleep(250000); $b = self::cpu();
    if ($a && $b && $b[0] > $a[0]) { $s['cpu'] = round(100 * (1 - ($b[1] - $a[1]) / ($b[0] - $a[0])), 1); }
    $s['cores'] = preg_match_all('/^processor\s*:/m', self::read('/proc/cpuinfo'));
    $t = self::read('/sys/class/thermal/thermal_zone0/temp');
    if (is_numeric(trim($t))) { $s['temp'] = round($t / 1000, 1); }
    preg_match_all('/^(\w+):\s+(\d+) kB/m', self::read('/proc/meminfo'), $m);
    $mem = array_combine($m[1], $m[2]);
    if (isset($mem['MemTotal'], $mem['MemAvailable'])) {
      $s['mem_total'] = $mem['MemTotal'] * 1024;
      $s['mem_used'] = ($mem['MemTotal'] - $mem['MemAvailable']) * 1024;
    }
    if ($total = @disk_total_space(Config::LIVE_PATH)) {
      $s['disk_total'] = $total;
      $s['disk_used'] = $total - disk_free_space(Config::LIVE_PATH);
    }
    $load = self::read('/proc/loadavg');
    if ($load !== '') { $s['load'] = array_map('floatval', array_slice(explode(' ', $load), 0, 3)); }
    $s['uptime'] = (int) self::read('/proc/uptime');
    $s['model'] = trim(self::read('/proc/device-tree/model') ?: self::read('/sys/class/dmi/id/product_name'), "\0\n ");
    return $s;
  }

  private static function read($file) {
    return (string) @file_get_contents($file);
  }

  # all the processor's time so far, and the idle part of it
  private static function cpu() {
    if (!preg_match('/^cpu\s+(.*)$/m', self::read('/proc/stat'), $m)) { return null; }
    $v = array_map('intval', explode(' ', $m[1]));
    return array(array_sum($v), $v[3] + ($v[4] ?? 0));
  }

  # the log from this byte on; from near its end at first (-1) and when a new one has begun
  public static function tail($offset) {
    $file = Config::LOG_FILE;
    clearstatcache(true, $file);
    $fh = is_readable($file) ? fopen($file, 'rb') : false;
    if (!$fh) { return array('error' => is_file($file) ? 'unreadable' : 'missing'); }
    $size = fstat($fh)['size'];
    $reset = $offset < 0 || $offset > $size;
    if ($reset) { $offset = max(0, $size - self::FIRST); }
    fseek($fh, $offset);
    $text = $size > $offset ? (string) fread($fh, min($size - $offset, $reset ? self::FIRST : self::STEP)) : '';
    fclose($fh);
    $end = $offset + strlen($text);
    if ($reset) {
      if ($offset > 0) { $text = (string) substr(strstr($text, "\n"), 1); }      # not half a line
      $text = implode("\n", array_slice(explode("\n", $text), -self::LINES));
    }
    return array('offset' => $end, 'size' => $size, 'reset' => $reset, 'text' => $text);
  }
}

<?php

namespace App\Controllers;

use Lib\View;
use Config\Config;

class AdminController extends \Lib\Controller {
  # every action but the sign-in page needs the admin
  const PUBLIC_ACTIONS = ['login'];
  protected function before() {
    if (in_array($this->action, self::PUBLIC_ACTIONS, true)) { return; }
    header('Cache-Control: no-store');
    if (Config::LOCK_ADMIN == "true" && !\Lib\Security::signedIn()) {
      # not signed in
      header('Location: /admin/login?next=' . rawurlencode(\Lib\Security::next($_SERVER['REQUEST_URI'] ?? '')));
      exit;
    }
  }

  # /admin/login: GET shows the form, POST checks it (token, same site, at most
  # Security::LOGIN_MAX wrong tries per address in LOGIN_WINDOW) and sets the al1_admin cookie
  public function loginAction($args) {
    header('Cache-Control: no-store');
    $next = \Lib\Security::next($_POST['next'] ?? ($args['next'] ?? ''));
    if (Config::LOCK_ADMIN != "true" || \Lib\Security::signedIn()) {
      header('Location: ' . $next);
      return;
    }
    $error = null;
    $wait = \Lib\Security::blockedFor();
    if ($wait > 0) {
      http_response_code(429);
      header('Retry-After: ' . $wait);
      $error = 'wait';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
      if (!$this->sameSite() || !\Lib\Security::tokenOk($_POST['al1_csrf'] ?? '')) {
        $error = 'expired';
      } elseif (\Lib\Security::credentialsOk($_POST['user'] ?? null, $_POST['password'] ?? null)) {
        \Lib\Security::loginOk();
        \Lib\Security::signIn(!empty($_POST['remember']));
        header('Location: ' . $next);
        return;
      } else {
        \Lib\Security::loginFailed($_POST['user'] ?? '');
        $error = \Lib\Security::blockedFor() > 0 ? 'wait' : 'wrong';
        http_response_code(401);
      }
    }
    View::renderTemplate('Admin/login.html', array_merge($args, array(
      'next' => $next, 'error' => $error, 'out' => !empty($args['out']), 'wait_min' => (int)ceil(\Lib\Security::blockedFor() / 60),
      'user' => is_string($_POST['user'] ?? null) ? substr($_POST['user'], 0, 100) : '')));
  }

  # /admin/logout: POST with the token from the admin tabs' button
  public function logoutAction($args) {
    if ($this->postOk()) {
      \Lib\Security::signOut();
      header('Location: /admin/login?out=1');
      return;
    }
    header('Location: /admin/settings');
  }

  public function indexAction($args) {
    header('Location: /admin/settings');
  }

  # a form post from this site's own admin page: POST, same Origin/Referer host and the
  # al1_csrf token (Lib\Security)
  private function postOk() {
    return $_SERVER['REQUEST_METHOD'] === 'POST' && $this->sameSite()
        && \Lib\Security::tokenOk($_POST['al1_csrf'] ?? '');
  }

  # Settings page (Admin > Settings). scripts/settings_web.sh show|apply runs as the station user
  # (sudo rule 030_al1-www-data; no sudo when PHP already runs as that user, e.g. in tests).
  # The admin login and the tokens are never sent here.
  private function stationCmd($script, $what) {
    $me = function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '') : '';
    $sudo = $me === Config::STATION_USER ? '' : 'sudo -n -H -u ' . escapeshellarg(Config::STATION_USER) . ' ';
    return $sudo . escapeshellarg(Config::AEROLINK_HOME . '/scripts/' . $script) . ' ' . $what;
  }

  private function settingsRun($what, $input = '') {
    return $this->stationRun('settings_web.sh', $what, $input);
  }

  # run one of the station's web commands (settings_web.sh) as the station user,
  # giving it $input on stdin; returns [the JSON it answered, exit code]
  private function stationRun($script, $what, $input = '') {
    $proc = proc_open($this->stationCmd($script, $what), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($proc)) { return [null, 1]; }
    fwrite($pipes[0], $input);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    if ($err !== '') { error_log($script . ' ' . $what . ': ' . trim($err)); }
    $json = null;
    foreach (array_reverse(explode("\n", trim($out))) as $line) {    # the JSON result line
      if (substr(ltrim($line), 0, 1) === '{') { $json = json_decode($line, true); break; }
    }
    return [$json, $code];
  }

  # the form's text for a value, as the page shows and posts it
  private static function settingText($v) {
    if (is_bool($v)) { return $v ? 'true' : 'false'; }
    if ($v === null) { return ''; }
    return (string)$v;
  }

  private function sameSite() {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $o_host = parse_url($origin, PHP_URL_HOST);
    $o_port = parse_url($origin, PHP_URL_PORT);
    return $o_host && $host !== '' && $o_host . ($o_port ? ':' . $o_port : '') === $host;
  }

  const SETTINGS_RESULTS = ['saved', 'none'];
  public function settingsAction($args) {
    list($data, $code) = $this->settingsRun('show');
    $sections = is_array($data) ? ($data['sections'] ?? null) : null;
    $result = null;
    $errors = [];
    $posted = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $sections !== null) {
      $in = is_array($_POST['s'] ?? null) ? $_POST['s'] : [];
      $changes = [];
      foreach ($sections as $sec) {
        foreach ($sec['settings'] as $row) {
          $key = $row['key'];
          if (!empty($row['secret']) || !empty($row['locked']) || !array_key_exists($key, $in) || !is_string($in[$key])) { continue; }
          $new = trim(str_replace(["\r\n", "\r", "\n"], ' ', $in[$key]));
          $posted[$key] = $new;
          $cur = $row['value'];
          $same = (is_int($cur) || is_float($cur)) ? (is_numeric($new) && (float)$new == (float)$cur)
                                                   : $new === self::settingText($cur);
          if (!$same) { $changes[$key] = $new; }
        }
      }
      if (!$this->postOk()) {
        $result = 'fail';
      } elseif (!$changes) {
        header('Location: /admin/settings?r=none');
        return;
      } else {
        list($res, $code) = $this->settingsRun('apply', json_encode($changes));
        if (function_exists('opcache_invalidate')) {
          opcache_invalidate(dirname(__DIR__, 2) . '/Config/Config.php', true);
        }
        if (is_array($res) && !empty($res['ok'])) {
          header('Location: /admin/settings?r=saved&n=' . count($res['saved'])
                 . '&i=' . count($res['install']) . '&rs=' . (empty($res['restart']) ? 0 : 1));
          return;
        }
        if (is_array($res) && !empty($res['errors'])) {
          $result = 'invalid';
          $errors = $res['errors'];
        } else {
          $result = 'fail';
          error_log('Settings apply failed (' . $code . ')');
        }
      }
    } elseif (isset($args['r']) && in_array($args['r'], self::SETTINGS_RESULTS, true)) {
      $result = $args['r'];
    }
    if ($sections !== null) {
      foreach ($sections as &$sec) {
        foreach ($sec['settings'] as &$row) {
          if (!array_key_exists('value', $row)) { continue; }
          $row['text'] = array_key_exists($row['key'], $posted) ? $posted[$row['key']] : self::settingText($row['value']);
          $row['error'] = $errors[$row['key']] ?? null;
        }
      }
      unset($sec, $row);
    }
    $args = array_merge($args, array('sections' => $sections,
                                     'st' => \Lib\AdminStatus::build($this->db_conn),
                                     'result' => $result,
                                     'saved_n' => (int)($args['n'] ?? 0),
                                     'install_n' => (int)($args['i'] ?? 0),
                                     'restart' => ($args['rs'] ?? '') === '1',
                                     'admin_action' => 'settings'));
    View::renderTemplate('Admin/settings.html', $args);
  }

  # Admin > Security: wrong sign-ins and bans (Lib\Security). POST act=unban ip=… lifts a ban, then back to /admin/security?r=unban|fail
  public function securityAction($args) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $ip = (string)($_POST['ip'] ?? '');
      $ok = $this->postOk() && ($_POST['act'] ?? '') === 'unban' && filter_var($ip, FILTER_VALIDATE_IP)
            && \Lib\Security::unban($ip);
      header('Location: /admin/security?r=' . ($ok ? 'unban' : 'fail'));
      return;
    }
    $rows = function ($sql) {
      $out = [];
      $q = @$this->db_conn->query($sql);
      while ($q && ($r = $q->fetchArray(SQLITE3_ASSOC))) {
        $r['home'] = \Lib\Security::isLan($r['ip']);
        $r['place'] = \Lib\Analytics::place($r['home'] ? null : \Lib\Analytics::country($r['ip']));
        $out[] = $r;
      }
      return $q === false ? null : $out;
    };
    $now = time();
    $bans = $rows('SELECT ip, until, strikes, last, reason FROM bans ORDER BY (until > ' . $now . ') DESC, last DESC LIMIT 100');
    $fails = $rows('SELECT ts, ip, user FROM login_fails ORDER BY ts DESC LIMIT 60');
    $day = (int)@$this->db_conn->querySingle('SELECT COUNT(*) FROM login_fails WHERE ts > ' . ($now - 86400));
    $me = \Lib\Security::ip();
    $args = array_merge($args, array(
      'ready' => $bans !== null, 'bans' => $bans ?: [], 'fails' => $fails ?: [], 'fails_day' => $day,
      'now' => $now, 'me' => $me, 'me_lan' => \Lib\Security::isLan($me),
      'steps' => array_map(function ($s) { return $s >= 86400 ? round($s / 86400) . ' d' : ($s >= 3600 ? round($s / 3600) . ' h' : round($s / 60) . ' min'); }, \Lib\Security::BAN_STEPS),
      'max' => \Lib\Security::LOGIN_MAX, 'window' => (int)(\Lib\Security::LOGIN_WINDOW / 60),
      'hsts' => \Lib\Security::https(), 'fault' => \Lib\Station::details(),
      'result' => in_array($args['r'] ?? '', ['unban', 'fail'], true) ? $args['r'] : null,
      'tunnel' => \Lib\Tunnel::status(),
      'admin_action' => 'security'));
    View::renderTemplate('Admin/security.html', $args);
  }

  # Admin > Analytics: ?days= of Analytics::RANGES; POST act=reset deletes every view
  public function analyticsAction($args) {
    $m = $this->loadModel('Analytics');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $ok = $this->postOk() && ($_POST['act'] ?? '') === 'reset' && $m->reset();
      header('Location: /admin/analytics?r=' . ($ok ? 'reset' : 'fail'));
      return;
    }
    $days = (int) self::text($args, 'days');
    View::renderTemplate('Admin/analytics.html', array('page' => 'admin', 'admin_action' => 'analytics', 'ranges' => $m::RANGES,
      'an' => $m->ready() ? $m->summary(in_array($days, $m::RANGES, true) ? $days : 30) : null,
      'result' => in_array($args['r'] ?? '', array('reset', 'fail'), true) ? $args['r'] : null));
  }

  # Admin > Live log: the page; what it asks for again and again is /admin/stats and /admin/tail
  public function logAction($args) {
    View::renderTemplate('Admin/log.html', array('page' => 'admin', 'admin_action' => 'log',
      'alerts' => \Lib\Machine::file('alerts.json')['alerts'] ?? array(), 'backup' => \Lib\Machine::file('backup.json')));
  }

  public function statsAction($args) {
    self::json(\Lib\Machine::stats() + array('receivers' => \Lib\Station::details()['receivers']));
  }

  public function tailAction($args) {
    $offset = self::text($args, 'offset');
    self::json(\Lib\Machine::tail(ctype_digit($offset) ? (int) $offset : -1));
  }
}

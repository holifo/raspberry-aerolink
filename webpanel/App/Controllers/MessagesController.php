<?php

namespace App\Controllers;

use Lib\View;
use Lib\Security;

# /messages: the newest messages, for the admin (or everyone with messages_public).
class MessagesController extends \Lib\Controller {
  protected function before() {
    header('Cache-Control: no-store');
    if (Security::canRead()) { return; }
    if ($this->action === 'data') {
      http_response_code(403);
      self::json(array('error' => 'sign in'));
    } else {
      header('Location: /admin/login?next=' . rawurlencode('/messages'));
    }
    return false;
  }

  private function find($args) {
    $kind = self::text($args, 'kind');
    $kind = in_array($kind, \App\Models\Messages::KINDS, true) ? $kind : '';
    $q = self::text($args, 'q');
    $after = self::text($args, 'after');
    return array($q, $kind, ctype_digit($after) ? (int) $after : 0);
  }

  public function indexAction($args) {
    $m = $this->loadModel('Messages');
    list($q, $kind, $after) = $this->find($args);
    View::renderTemplate('Messages/index.html', array('page' => 'messages', 'q' => $q, 'kind' => $kind,
      'kinds' => \App\Models\Messages::KINDS, 'messages' => $m->newest($q, $kind, 0)));
  }

  public function dataAction($args) {
    $m = $this->loadModel('Messages');
    list($q, $kind, $after) = $this->find($args);
    self::json(array('messages' => $m->newest($q, $kind, $after)));
  }
}

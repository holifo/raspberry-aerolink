<?php

namespace Lib;

use Config\Config;

abstract class Controller {
  protected $db_conn;
  public $name;
  # the action being run (e.g. 'log' for logAction), so before() can depend on it
  protected $action;

  public function __construct($name) {
    $this->name = $name;
    $this->connectToDB();
  }

  # mapping to provide a before and after functionality
  public function __call($name, $args) {
    $method = $name . 'Action';
    $path = explode('\\', get_called_class());

    if (method_exists($this, $method)) {
      $this->action = $name;
      if ($this->before() !== false) {
        call_user_func_array([$this, $method], $args);
        $this->after();
      }
    } else {
      Router::notFound();
    }
  }

  # runs before controller execution
  protected function before() { }

  # runs after controller execution
  protected function after() { }

  # dynamically loads a model within the controller based
  # on the provided name
  protected function loadModel($name) {
    require '../App/Models/' . $name . '.php';
    $model_obj = '\App\Models\\' . $name;
    return new $model_obj($this->db_conn);
  }

  # a text parameter from the address: a string of at most 80 characters, '' for anything else
  protected static function text($args, $key) {
    $v = $args[$key] ?? '';
    return is_string($v) && mb_check_encoding($v, 'UTF-8') ? trim(mb_substr($v, 0, 80)) : '';
  }

  protected static function json($data) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
  }

  # a list as a file for a spreadsheet: these columns of its rows
  protected static function csv($rows, $name, $cols) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '-' . date('Y-m-d') . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $cols, ',', '"', '');
    foreach ($rows as $r) {
      if (isset($r['dest']) && !Airports::valid($r['dest'])) { $r['dest'] = null; }       # '....' of before v1.9.1
      if (isset($r['dest'])) { $r['dest_name'] = Airports::city($r['dest']); }
      fputcsv($out, array_map(function ($k) use ($r) {
        if ($k === 'first' || $k === 'last') { return date('Y-m-d H:i:s', $r[$k]); }
        # a flight's name comes from the air: a spreadsheet must not take it for a formula
        return is_string($r[$k] ?? null) && preg_match('/^[=+\-@\t\r]/', $r[$k]) ? "'" . $r[$k] : $r[$k] ?? null;
      }, $cols), ',', '"', '');
    }
  }

  # establishes connection with database
  private function connectToDB() {
    $this->db_conn = new \SQLite3(Config::DB_FILE);
    $this->db_conn->busyTimeout(3000);
  }
}

?>

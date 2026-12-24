<?php

namespace App\Models;

# The flights heard, with what the aircraft database knows about each one. Nothing here is a
# message's text, so all of it may be public.
class Flights extends \Lib\Model {
  const LIMIT = 300;
  const RECENT_HOURS = 12;
  const FIELDS = 'f.id, f.hex, f.flight, COALESCE(f.reg, a.reg) AS reg, f.dest, f.first, f.last, f.messages, f.best_level,
                  a.type, a.model, a.operator FROM flights f LEFT JOIN aircraft a ON a.hex = f.hex';
  public $more = false;      # there were more than LIMIT

  protected function all($sql, $bind = array()) {
    $st = $this->db_conn->prepare($sql);
    foreach ($bind as $k => $v) { $st->bindValue($k, $v, is_int($v) ? SQLITE3_INTEGER : SQLITE3_TEXT); }
    $r = $st->execute();
    $out = array();
    while ($row = $r->fetchArray(SQLITE3_ASSOC)) { $out[] = $row; }
    return $out;
  }

  # what someone typed, as a LIKE pattern: % and _ are ordinary characters in it
  protected static function like($q) {
    return '%' . strtr($q, array('\\' => '\\\\', '%' => '\\%', '_' => '\\_')) . '%';
  }

  # the columns the list can be sorted by; the first is the usual one
  const SORT = array('last' => 'f.last', 'flight' => 'f.flight', 'reg' => 'COALESCE(f.reg, a.reg)', 'type' => 'a.type', 'operator' => 'a.operator',
                     'messages' => 'f.messages', 'level' => 'f.best_level');

  # the day, or every day for a search, or the last hours; and the filters
  private static function where($f, &$bind) {
    $w = array('1');
    if ($f['q'] !== '') {
      $w[] = "(f.flight LIKE :q ESCAPE '\\' OR f.reg LIKE :q ESCAPE '\\' OR a.reg LIKE :q ESCAPE '\\' OR f.hex LIKE :q ESCAPE '\\'
              OR a.type LIKE :q ESCAPE '\\' OR a.model LIKE :q ESCAPE '\\' OR a.operator LIKE :q ESCAPE '\\' OR f.dest LIKE :q ESCAPE '\\')";
      $bind[':q'] = self::like($f['q']);
    }
    if ($f['day'] !== '') {
      $w[] = 'f.last >= :a AND f.first < :b';
      $bind += array(':a' => strtotime($f['day']), ':b' => strtotime($f['day'] . ' +1 day'));
    } elseif ($f['q'] === '') {
      $w[] = 'f.last >= :a';
      $bind[':a'] = time() - self::RECENT_HOURS * 3600;
    }
    # the types of a kind are constants of ours, never what someone typed
    if ($f['ac'] !== '') { $w[] = "a.type IN ('" . implode("','", \Lib\Silhouette::types($f['ac'])) . "')"; }
    if ($f['pos']) { $w[] = 'EXISTS (SELECT 1 FROM positions p WHERE p.flight_id = f.id)'; }
    return implode(' AND ', $w);
  }

  # $f: q, day, ac (a kind of Lib\Silhouette), op (operator), pos, sort (of SORT), dir
  public function find($f, $limit = self::LIMIT) {
    $bind = array();
    $w = self::where($f, $bind);
    if ($f['op'] !== '') { $w .= ' AND a.operator = :op'; $bind[':op'] = $f['op']; }
    $by = self::SORT[$f['sort']];
    $rows = $this->all('SELECT ' . self::FIELDS . ' WHERE ' . $w . " ORDER BY ($by IS NULL OR $by = ''), $by COLLATE NOCASE " . ($f['dir'] === 'asc' ? 'ASC' : 'DESC')
                       . ', f.last DESC LIMIT ' . ($limit + 1), $bind);
    $this->more = count($rows) > $limit;
    return array_slice($rows, 0, $limit);
  }

  # the operators among them, for the filter's list
  public function operators($f) {
    $bind = array();
    $w = self::where($f, $bind);
    return array_column($this->all("SELECT DISTINCT a.operator FROM flights f JOIN aircraft a ON a.hex = f.hex WHERE a.operator <> '' AND $w
                                    ORDER BY a.operator COLLATE NOCASE LIMIT 500", $bind), 'operator');
  }

  # the same aircraft's other flights, newest first
  public function before($f, $limit = 12) {
    $w = array(); $bind = array(':id' => $f['id']);
    if ((string) $f['hex'] !== '') { $w[] = 'f.hex = :hex'; $bind[':hex'] = $f['hex']; }
    if ((string) $f['reg'] !== '') { $w[] = 'f.reg = :reg'; $bind[':reg'] = $f['reg']; }
    if (!$w) { return array(); }
    return $this->all('SELECT f.id, f.flight, f.dest, f.first, f.messages FROM flights f WHERE f.id <> :id AND (' . implode(' OR ', $w) . ')
                       ORDER BY f.last DESC LIMIT ' . $limit, $bind);
  }

  public function one($id) {
    return $this->all('SELECT ' . self::FIELDS . ' WHERE f.id = :id', array(':id' => $id))[0] ?? null;
  }

  public function positions($id) {
    return $this->all('SELECT ts, lat, lon, alt, coarse FROM positions WHERE flight_id = :id ORDER BY ts', array(':id' => $id));
  }

  public function levels($id) {
    return $this->all('SELECT ts, level, direction FROM messages WHERE flight_id = :id ORDER BY ts LIMIT 500', array(':id' => $id));
  }

  public function tracks($since) {
    $out = array();
    foreach ($this->all('SELECT p.flight_id, p.ts, p.lat, p.lon, p.alt, p.coarse, f.flight, COALESCE(f.reg, a.reg) AS reg, a.type
                         FROM positions p JOIN flights f ON f.id = p.flight_id LEFT JOIN aircraft a ON a.hex = f.hex
                         WHERE p.ts >= :t ORDER BY p.ts DESC LIMIT 5000', array(':t' => $since)) as $r) {
      $id = $r['flight_id'];
      if (!isset($out[$id])) { $out[$id] = array('id' => $id, 'flight' => $r['flight'], 'reg' => $r['reg'], 'type' => $r['type'], 'shape' => \Lib\Silhouette::path($r['type']), 'at' => array()); }
      array_unshift($out[$id]['at'], array($r['lat'], $r['lon'], $r['alt'], $r['ts'], $r['coarse']));
    }
    return array_values($out);
  }
}

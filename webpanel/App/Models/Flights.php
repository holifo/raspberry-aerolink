<?php

namespace App\Models;

# The flights heard, with what the aircraft database knows about each one. Nothing here is a
# message's text, so all of it may be public.
class Flights extends \Lib\Model {
  const LIMIT = 300;
  const RECENT_HOURS = 12;
  # what the aircraft database has under the address, or, when it doesn't know that, under the registration
  # the aircraft sent
  const AIRCRAFT = 'a.hex = COALESCE((SELECT hex FROM aircraft WHERE hex = f.hex), (SELECT hex FROM aircraft WHERE reg = f.reg))';
  # The airline: the first two characters of a flight number (table airlines), not of a registration. Business
  # jets and small operators use codes of airlines from elsewhere, so the aircraft's address must be from the
  # airline's part of the world, and business jets have none. Never guess: no name is better than a wrong one
  const CODE = "CASE WHEN length(f.flight) > 2 AND f.flight NOT IN (COALESCE(f.reg, ''), replace(COALESCE(f.reg, ''), '-', '')) THEN substr(f.flight, 1, 2) END";
  # by ICAO's plan of addresses; Turkey, the Caucasus and Central Asia count as Europe (scripts/dev/make_codes.py)
  const REGION = "CASE WHEN f.hex = '' THEN '' WHEN f.hex < '1' THEN CASE WHEN f.hex >= '0A8' THEN 'NA' WHEN f.hex >= '06A' AND f.hex < '06B' THEN 'AS' ELSE 'AF' END
                       WHEN f.hex < '7' THEN 'EU' WHEN f.hex >= '7C' AND f.hex < '7D' THEN 'OC' WHEN f.hex < '9' THEN 'AS' WHEN f.hex < 'A' THEN ''
                       WHEN f.hex < 'C8' THEN 'NA' WHEN f.hex < 'D' THEN 'OC' WHEN f.hex >= 'E' AND f.hex < 'F' THEN 'SA' END";
  const OPERATOR = 'COALESCE(l.name, a.operator)';

  # joins the airline l to a flight f and its aircraft a
  protected static function airline($code = self::CODE) {
    return ' LEFT JOIN airlines l ON l.code = ' . $code . ' AND l.region = ' . self::REGION . " AND COALESCE(a.type, '') NOT IN ('" . implode("','", \Lib\Silhouette::types('biz')) . "')";
  }

  protected static function fields() { return self::FIELDS . self::airline(); }

  const FIELDS = 'f.id, f.hex, f.flight, COALESCE(f.reg, a.reg) AS reg, f.dest, f.first, f.last, f.messages, f.best_level,
                  a.type, a.model, ' . self::OPERATOR . ' AS operator FROM flights f LEFT JOIN aircraft a ON ' . self::AIRCRAFT;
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
  const SORT = array('last' => 'f.last', 'flight' => 'f.flight', 'reg' => 'COALESCE(f.reg, a.reg)', 'type' => 'a.type', 'operator' => self::OPERATOR,
                     'messages' => 'f.messages', 'level' => 'f.best_level');

  # the day, or every day for a search, or the last hours; and the filters
  private function where($f, &$bind) {
    $w = array('1');
    if ($f['q'] !== '') {
      # what the aircraft database says is looked up once for each aircraft heard, not for every flight:
      # with years of flights that is the difference between seconds and nothing
      $w[] = "(f.flight LIKE :q ESCAPE '\\' OR f.reg LIKE :q ESCAPE '\\' OR f.hex LIKE :q ESCAPE '\\' OR f.dest LIKE :q ESCAPE '\\' OR l.name LIKE :q ESCAPE '\\'
              OR f.dest IN ('" . implode("','", strlen($f['q']) > 2 ? \Lib\Airports::search($f['q']) : array()) . "')
              OR f.hex IN (SELECT q.hex FROM (SELECT DISTINCT hex FROM flights) h CROSS JOIN aircraft q ON q.hex = h.hex
                           WHERE q.reg LIKE :q ESCAPE '\\' OR q.type LIKE :q ESCAPE '\\' OR q.model LIKE :q ESCAPE '\\' OR q.operator LIKE :q ESCAPE '\\'))";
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
    if ($f['new']) { $w[] = self::FIRST; $bind[':week'] = $this->firstWeek(); }
    return implode(' AND ', $w);
  }

  # the aircraft was never heard before this flight. In the station's first week that is nearly all of
  # them and says nothing, so it doesn't count (:week)
  const FIRST = "f.hex <> '' AND f.first > :week AND NOT EXISTS (SELECT 1 FROM flights g WHERE g.hex = f.hex AND g.id < f.id)";

  protected function firstWeek() {
    $r = $this->all('SELECT first FROM flights ORDER BY id LIMIT 1');
    return ($r ? $r[0]['first'] : time()) + 7 * 86400;
  }

  # the newest aircraft heard for the first time, of the last day
  public function newestFirst() {
    return $this->all('SELECT f.id, f.first, f.flight, COALESCE(f.reg, a.reg, f.hex) AS name, a.type, ' . self::OPERATOR . ' AS operator FROM flights f LEFT JOIN aircraft a ON a.hex = f.hex' . self::airline() . '
                       WHERE f.last >= :day AND f.first >= :day AND ' . self::FIRST . ' ORDER BY f.last DESC LIMIT 1',
                      array(':day' => time() - 86400, ':week' => $this->firstWeek()))[0] ?? null;
  }

  # $f: q, day, ac (a kind of Lib\Silhouette), op (operator), pos, new, sort (of SORT), dir
  public function find($f, $limit = self::LIMIT) {
    $bind = array();
    $w = $this->where($f, $bind);
    if ($f['op'] !== '') { $w .= ' AND ' . self::OPERATOR . ' = :op'; $bind[':op'] = $f['op']; }
    $by = self::SORT[$f['sort']];
    $way = $f['dir'] === 'asc' ? 'ASC' : 'DESC';
    # the time is always there and has an index: the newest are found without sorting them all
    $order = $f['sort'] === 'last' ? "f.last $way" : "($by IS NULL OR $by = ''), $by COLLATE NOCASE $way, f.last DESC";
    $bind[':week'] = $this->firstWeek();
    $rows = $this->all('SELECT (' . self::FIRST . ') AS new, ' . self::fields() . " WHERE $w ORDER BY $order LIMIT " . ($limit + 1), $bind);
    $this->more = count($rows) > $limit;
    return array_slice($rows, 0, $limit);
  }

  # the operators among the newest of them, for the filter's list
  public function operators($f) {
    $bind = array();
    $w = $this->where($f, $bind);
    return array_column($this->all('SELECT DISTINCT operator FROM (SELECT ' . self::OPERATOR . ' AS operator FROM flights f LEFT JOIN aircraft a ON ' . self::AIRCRAFT . self::airline() . "
                                    WHERE $w ORDER BY f.last DESC LIMIT 20000) WHERE operator <> '' ORDER BY operator COLLATE NOCASE LIMIT 500", $bind), 'operator');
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
    $f = $this->all('SELECT a.reg AS known, ' . self::fields() . ' WHERE f.id = :id', array(':id' => $id))[0] ?? null;
    # some aircraft send their registration without the hyphen
    if ($f && $f['known'] && str_replace('-', '', $f['known']) === $f['reg']) { $f['reg'] = $f['known']; }
    return $f;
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
                         FROM positions p JOIN flights f ON f.id = p.flight_id LEFT JOIN aircraft a ON ' . self::AIRCRAFT . '
                         WHERE p.ts >= :t ORDER BY p.ts DESC LIMIT 5000', array(':t' => $since)) as $r) {
      $id = $r['flight_id'];
      if (!isset($out[$id])) { $out[$id] = array('id' => $id, 'flight' => $r['flight'], 'reg' => $r['reg'], 'type' => $r['type'], 'shape' => \Lib\Silhouette::path($r['type']), 'at' => array()); }
      array_unshift($out[$id]['at'], array($r['lat'], $r['lon'], $r['alt'], $r['ts'], $r['coarse']));
    }
    return array_values($out);
  }
}

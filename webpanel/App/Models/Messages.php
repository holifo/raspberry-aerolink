<?php

namespace App\Models;

require_once __DIR__ . '/Flights.php';

# The messages' text: only controllers that asked Lib\Security::canRead() may load this.
class Messages extends Flights {
  const KINDS = ['acars', 'cpdlc', 'adsc', 'xid', 'data'];
  const M = "m.id, m.ts, m.flight_id, m.freq, m.level, m.direction, m.kind, m.label, m.text,
    (SELECT p.lat FROM positions p WHERE p.flight_id = m.flight_id AND p.ts = m.ts AND m.kind = 'adsc') AS lat,
    (SELECT p.lon FROM positions p WHERE p.flight_id = m.flight_id AND p.ts = m.ts AND m.kind = 'adsc') AS lon,
    (SELECT p.alt FROM positions p WHERE p.flight_id = m.flight_id AND p.ts = m.ts AND m.kind = 'adsc') AS alt";

  public function newest($q, $kind, $after) {
    $w = 'm.id > :after';
    $bind = array(':after' => $after);
    if ($kind !== '') { $w .= ' AND m.kind = :kind'; $bind[':kind'] = $kind; }
    if ($q !== '') {
      $w .= " AND (m.text LIKE :q ESCAPE '\\' OR f.flight LIKE :q ESCAPE '\\' OR f.reg LIKE :q ESCAPE '\\' OR m.label = :label OR m.label LIKE :sub ESCAPE '\\')";
      $bind[':q'] = self::like($q);
      $bind[':label'] = $q;
      $bind[':sub'] = substr(self::like($q), 1, -1) . ' %';      # H1 finds H1 M1 too
    }
    return $this->all('SELECT ' . self::M . ', f.flight, COALESCE(f.reg, a.reg) AS reg, f.hex FROM messages m
                       JOIN flights f ON f.id = m.flight_id LEFT JOIN aircraft a ON a.hex = f.hex
                       WHERE ' . $w . ' ORDER BY m.id DESC LIMIT 100', $bind);
  }

  # $f: kind, dir (up, down), q, order (old = the oldest first)
  public function ofFlight($id, $f) {
    $w = 'm.flight_id = :id';
    $bind = array(':id' => $id);
    if ($f['kind'] !== '') { $w .= ' AND m.kind = :kind'; $bind[':kind'] = $f['kind']; }
    if ($f['dir'] !== '') { $w .= ' AND m.direction = :dir'; $bind[':dir'] = $f['dir']; }
    if ($f['q'] !== '') { $w .= " AND (m.text LIKE :q ESCAPE '\\' OR m.label = :label)"; $bind += array(':q' => self::like($f['q']), ':label' => $f['q']); }
    $way = $f['order'] === 'old' ? 'ASC' : 'DESC';
    return $this->all('SELECT ' . self::M . " FROM messages m WHERE $w ORDER BY m.ts $way, m.id $way LIMIT 500", $bind);
  }
}

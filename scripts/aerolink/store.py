"""The database: flights, their messages and positions, and when the station did not listen.

add() doesn't commit: the service writes a few seconds' messages at once (commit()), which spares
the SD card and keeps the web panel's own writes from waiting."""
import sqlite3
from dataclasses import replace
from pathlib import Path

SCHEMA = sorted((Path(__file__).resolve().parents[2] / 'db_migrations').glob('*.sql'))
GAP = 45 * 60                # this long without a word: the aircraft's next message is a new flight


class Store:
    def __init__(self, path, timeout=5.0):
        self.db = sqlite3.connect(str(path), timeout=timeout)
        for f in SCHEMA:
            self.db.executescript(f.read_text(encoding='utf-8'))
        self.db.commit()

    def close(self):
        self.db.commit()
        self.db.close()

    def commit(self):
        self.db.commit()

    def rollback(self):
        self.db.rollback()

    def lookup(self, hex_):
        r = self.db.execute('SELECT reg, type, operator, model FROM aircraft WHERE hex = ?', (hex_,)).fetchone()
        return dict(zip(('reg', 'type', 'operator', 'model'), r)) if r else {}

    def _address(self, reg):
        """The ICAO address of a registration: classic ACARS doesn't send one. '' when nobody knows it."""
        r = self.db.execute('SELECT hex FROM aircraft WHERE reg = ?', (reg,)).fetchone() or \
            self.db.execute("SELECT hex FROM flights WHERE reg = ? AND hex <> '' ORDER BY id DESC LIMIT 1", (reg,)).fetchone()
        return r[0] if r else ''

    def _flight(self, m):
        """The flight m belongs to: the aircraft's newest, or one of the last three with its number."""
        found = []
        if m.hex:
            found.append(('hex = ?', m.hex))
        reg = m.reg or (self.lookup(m.hex).get('reg') if m.hex else None)
        if reg:                              # heard in classic ACARS first, its address still unknown
            found.append(("hex = '' AND reg = ?", reg))
        for where, value in found:
            # not only the newest: some aircraft send the last flight's number and the next one's in turn
            for fid, flight, first, last in self.db.execute(
                    'SELECT id, flight, first, last FROM flights WHERE ' + where + ' ORDER BY id DESC LIMIT 3', (value,)).fetchall():
                if m.ts > last + GAP or m.ts < first - GAP:
                    continue
                if not (m.flight and flight and m.flight != flight):
                    return fid
        return None

    def add(self, m):
        ts, content = int(m.ts), m.kind != 'link'
        if m.hex is None:
            m = replace(m, hex=self._address(m.reg))
        fid = self._flight(m)
        if fid is None:
            fid = self.db.execute('INSERT INTO flights (hex, flight, reg, dest, first, last, messages, best_level) '
                                  'VALUES (?,?,?,?,?,?,?,?)',
                                  (m.hex, m.flight, m.reg or self.lookup(m.hex).get('reg'), m.dest, ts, ts,
                                   int(content), m.level)).lastrowid
        else:
            self.db.execute('UPDATE flights SET flight = COALESCE(flight, ?), reg = COALESCE(?, reg), '
                            'dest = COALESCE(?, dest), first = MIN(first, ?), last = MAX(last, ?), '
                            "messages = messages + ?, best_level = MAX(best_level, ?), hex = CASE hex WHEN '' THEN ? ELSE hex END WHERE id = ?",
                            (m.flight, m.reg, m.dest, ts, ts, int(content), m.level, m.hex, fid))
        if content:
            self.db.execute('INSERT INTO messages (flight_id, ts, freq, level, noise, direction, kind, label, text) '
                            'VALUES (?,?,?,?,?,?,?,?,?)',
                            (fid, ts, m.freq, m.level, m.noise, m.direction, m.kind, m.label, m.text))
            self.db.execute('INSERT INTO hourly (hour, freq, n) VALUES (?,?,1) '
                            'ON CONFLICT (hour, freq) DO UPDATE SET n = n + 1', (ts - ts % 3600, m.freq))
        if m.lat is not None:
            last = self.db.execute('SELECT lat, lon, alt FROM positions WHERE flight_id = ? ORDER BY ts DESC, rowid DESC '
                                   'LIMIT 1', (fid,)).fetchone()
            if last != (m.lat, m.lon, m.alt):
                self.db.execute('INSERT INTO positions (flight_id, ts, lat, lon, alt, coarse) VALUES (?,?,?,?,?,?)',
                                (fid, ts, m.lat, m.lon, m.alt, int(m.coarse)))
        return fid

    def pause(self, start, reason):
        i = self.db.execute('INSERT INTO pauses (start, reason) VALUES (?,?)', (int(start), reason)).lastrowid
        self.db.commit()
        return i

    def resume(self, pause_id, end):
        self.db.execute('UPDATE pauses SET end = MAX(start, ?) WHERE id = ?', (int(end), pause_id))
        self.db.commit()

    def close_open_pauses(self, end):
        """After a crash or a power cut: the pause it was in ends now."""
        self.db.execute('UPDATE pauses SET end = MAX(start, ?) WHERE end IS NULL', (int(end),))
        self.db.commit()

    def prune(self, now, days):
        self.db.execute('DELETE FROM messages WHERE ts < ?', (int(now) - days * 86400,))
        self.db.commit()

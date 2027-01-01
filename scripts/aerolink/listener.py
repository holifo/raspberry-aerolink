"""The listening service (al1-listen): runs dumpvdl2 whenever its RTL-SDR is free and, with a second
RTL-SDR, acarsdec for classic ACARS on that one.

Twice a second each receiver asks sharing.decide() whether it may have its dongle. While it may, its
decoder runs and the JSON lines go to the raw file of the day and, a few seconds at a time, to the
database; when it may not, the decoder is stopped. One receiver's pause or fault never touches the
other. LIVE_PATH/status.json and signal.json tell the web panel."""
import collections
import datetime
import gzip
import json
import os
import queue
import re
import shutil
import signal
import sqlite3
import subprocess
import threading
import time
from pathlib import Path

from . import dongles, parse, sharing
from .parse import parse_line
from .store import Store

CHANNELS = [136675000, 136725000, 136775000, 136825000, 136850000, 136875000, 136900000, 136975000]
ACARS_CHANNELS = [131525000, 131550000, 131725000, 131825000]
REACH = 500000               # a channel this far from the centre is still inside dumpvdl2's 1.05 MHz
ACARS_REACH = 1100000        # acarsdec samples as widely as it needs, up to what an RTL-SDR does well
KILL_AFTER = 5
STATUS_EVERY = 4
QUEUE_MAX = 20000            # messages kept in memory while the database can't be written
LOOK_AGAIN = 600             # for a second dongle that isn't there
SIGNAL_FOR = 600             # seconds of signal levels the live page shows
SIGNAL_MAX = 60              # points a channel
CRASHES = (signal.SIGSEGV, signal.SIGBUS, signal.SIGILL, signal.SIGFPE, signal.SIGABRT)


def channels(text, default=CHANNELS, lo=136000000, hi=137000000, width=2 * REACH - 200000):
    """'136.675 136.975' (MHz) -> [136675000, 136975000]; empty = the European ones."""
    words = str(text or '').replace(',', ' ').split()
    if not words:
        return list(default)
    if not all(re.match(r'^\d{3}(\.\d{1,3})?$', w) for w in words):
        raise ValueError('channels: MHz with a point, separated by spaces')
    found = sorted({int(round(float(w) * 1e6)) for w in words})
    if not all(lo <= f <= hi for f in found):
        raise ValueError('channels: between %.3f and %.3f MHz' % (lo / 1e6, hi / 1e6))
    if len(found) > 8:
        raise ValueError('channels: at most 8')
    if found[-1] - found[0] > width:
        raise ValueError('channels: at most %.1f MHz from the lowest to the highest' % (width / 1e6))
    return found


def acars_channels(text):
    return channels(text, ACARS_CHANNELS, 128000000, 134000000, 2000000)


def centre(chans, reach=REACH):
    """Where to tune: near the middle, but on no channel (a receiver hears itself there)."""
    lo, hi = min(chans), max(chans)
    mid = (lo + hi) / 2
    gaps = [((a + b) // 2) for a, b in zip(chans, chans[1:]) if b - a >= 40000]
    gaps = [g for g in gaps if max(g - lo, hi - g) <= reach]
    if gaps:
        return min(gaps, key=lambda g: (abs(g - mid), g))
    return lo - 50000


def backoff(n):
    return min(300, 5 * 2 ** (n - 1))


def tidy_raw(folder, today, days):
    """Pack the raw files of earlier days and delete the ones older than days."""
    oldest = datetime.date.fromisoformat(today) - datetime.timedelta(days=days)
    for f in Path(folder).iterdir():
        m = re.match(r'^(\d{4}-\d{2}-\d{2})\.jsonl(\.gz)?$', f.name)
        if not m or m.group(1) >= today:
            continue
        if datetime.date.fromisoformat(m.group(1)) < oldest:
            f.unlink()
        elif not m.group(2):
            tmp = f.with_name(f.name + '.gz.tmp')
            with open(f, 'rb') as a, gzip.open(tmp, 'wb') as b:
                shutil.copyfileobj(a, b)
            tmp.rename(f.with_name(f.name + '.gz'))
            f.unlink()


class Receiver:
    """One RTL-SDR and its decoder."""
    def __init__(self, owner, link, want, chans, command, options):
        self.owner, self.link, self.want, self.chans = owner, link, want, chans
        self.command, self.options = command, options
        self.name = os.path.basename(command)
        self.proc = self.dongle = None
        self.proc_error = ''
        self.state, self.reason, self.until, self.since = 'starting', '', None, time.time()
        self.failures, self.retry_at, self.started = 0, 0, 0
        self.spectrum = True         # until the decoder crashes with it
        self.quiet, self.stepped = 0, None      # seconds of listening since something was heard

    def set_state(self, state, reason='', until=None):
        if (state, reason, until) == (self.state, self.reason, self.until):
            return
        if (state, reason) != (self.state, self.reason):
            self.since = time.time()
            words = {'listening': 'listening', 'paused': 'paused for ' + reason, 'fault': 'fault: ' + reason}
            self.owner.log('%s %s' % (self.link.upper(), words.get(state, state)), 'WARN' if state == 'fault' else 'INFO')
        self.state, self.reason, self.until = state, reason, until
        self.owner.update()

    def status(self):
        return {'link': self.link, 'state': self.state, 'reason': self.reason, 'until': self.until, 'since': int(self.since),
                'serial': self.dongle['serial'] if self.dongle else None, 'channels': self.chans, 'quiet': int(self.quiet)}

    def heard(self):
        self.quiet = 0

    def count_quiet(self):
        """Pauses for passes don't count: only time spent listening says something about the antenna."""
        now, before = time.monotonic(), self.stepped
        self.stepped = now if self.state == 'listening' else None
        if before is None or self.stepped is None:
            return
        old, self.quiet = self.quiet, self.quiet + now - before
        if old < self.owner.quiet_warn <= self.quiet:
            self.owner.log('%s has heard nothing for %d minutes of listening: check the antenna, its cable and the gain' % (self.link.upper(), self.quiet / 60), 'WARN')

    def find(self):
        """The dongle to use, among the ones the other receiver doesn't have."""
        others = [r for r in self.owner.receivers if r is not self]
        taken = [r.dongle['index'] for r in others if r.dongle]
        named = [r.want for r in others if r.want and r.want != self.want]
        free = [d for d in dongles.devices() if d['index'] not in taken and d['serial'] not in named]
        return sharing.choose_dongle(self.want, free, self.owner.shared)

    def env(self):
        """The live spectrum is a library loaded into the decoder (native/spectrum.c): the decoder still
        opens and closes the dongle itself, so holds, pauses and passes work as without it."""
        o = self.owner
        if not (self.spectrum and o.spectrum_lib and o.run_dir and os.path.isfile(o.spectrum_lib)):
            return None
        return dict(os.environ, LD_PRELOAD=o.spectrum_lib, AL1_SPECTRUM=os.path.join(o.run_dir, 'spectrum-%s.bin' % self.link))

    def begin(self):
        self.proc_error = ''
        try:
            self.proc = subprocess.Popen(
                [self.command, '--rtlsdr', str(self.dongle['index'])] + self.options,
                stdin=subprocess.DEVNULL, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                text=True, errors='replace', bufsize=1, env=self.env())
        except OSError as e:
            self.failed('%s: %s' % (self.command, e.strerror))
            return
        self.started = time.monotonic()
        try:
            sharing.hold(self.owner.shared, self.proc.pid, self.dongle['index'], self.dongle['serial'])
        except OSError as e:             # a full disk: Raspberry-SatWX couldn't know who to end
            self.end()
            self.failed('%s: %s' % (self.owner.shared, e.strerror))
            return
        threading.Thread(target=self._read, args=(self.proc.stdout,), daemon=True).start()
        self.err_thread = threading.Thread(target=self._errors, args=(self.proc.stderr,), daemon=True)
        self.err_thread.start()

    def _read(self, pipe):
        for line in pipe:
            self.owner.lines.put(line)

    def _errors(self, pipe):
        for line in pipe:
            if line.strip():
                self.proc_error = line.strip()[:200]

    def end(self):
        if not self.proc:
            return
        p, self.proc = self.proc, None
        p.terminate()
        try:
            p.wait(KILL_AFTER)
        except subprocess.TimeoutExpired:
            p.kill()
            p.wait()
            self.owner.log('%s did not stop within %d s and was killed' % (self.name, KILL_AFTER), 'WARN')
        sharing.release(self.owner.shared, p.pid)

    def failed(self, why):
        self.failures += 1
        self.retry_at = time.monotonic() + backoff(self.failures) * self.owner.scale
        self.set_state('fault', why)

    def step(self):
        if self.proc and self.proc.poll() is not None:
            p, self.proc = self.proc, None
            sharing.release(self.owner.shared, p.pid)
            self.err_thread.join(1)
            if time.monotonic() - self.started > 60:
                self.failures = 0
            if self.env() and -p.returncode in CRASHES:
                self.spectrum = False
                self.owner.log('%s crashed (%s): it goes on without the live spectrum' % (self.name, p.returncode), 'WARN')
            # Raspberry-SatWX may have ended it for a pass: that is a pause, not a fault
            if self.decide().listen:
                self.failed(self.proc_error or '%s ended (%s)' % (self.name, p.returncode))
        if not self.proc:
            if time.monotonic() < self.retry_at and self.state == 'fault':
                return
            # listing the RTL-SDRs touches the USB bus, so not again and again during a pass
            if not (self.state == 'paused' and self.dongle and not self.decide().listen):
                self.dongle = self.find()
            if not self.dongle:
                self.no_dongle()
                return
        d = self.decide()
        if d.listen:
            if not self.proc:
                self.owner.claim()
                self.begin()
            if self.proc and (self.state != 'fault' or time.monotonic() - self.started > 3):
                self.set_state('listening')
        else:
            if self.proc:
                self.end()
                self.owner.take_lines()
                self.owner.flush(force=True)
            self.set_state('paused', d.reason, d.until)

    def no_dongle(self):
        self.failed('no_dongle')

    def decide(self):
        return sharing.decide(self.owner.shared, self.dongle['serial'], self.dongle['index'], time.time(),
                              borrows=sharing.downlink_borrows(self.owner.downlink_conf))


class Second(Receiver):
    """The one for classic ACARS. Without a free dongle, and none asked for by its serial number, it
    is simply not there ('absent')."""
    looked = -1e9

    def find(self):
        first = self.owner.receivers[0].dongle
        if not first and not self.want:      # VDL2 comes first: it hasn't found its own yet
            return None
        return sharing.choose_second(self.want, dongles.devices(), self.owner.shared, first['index'] if first else None)

    def step(self):
        if self.state in ('starting', 'absent'):
            busy = any(r.state in ('starting', 'paused') for r in self.owner.receivers if r is not self)
            if busy or time.monotonic() - self.looked < LOOK_AGAIN * self.owner.scale:
                return
            self.looked = time.monotonic()
        super().step()

    def no_dongle(self):
        if self.want:
            self.failed('no_dongle')
        else:
            self.set_state('absent')


class Listener:
    def __init__(self, env):
        home = Path(env.get('HOME', '/'))
        self.shared = Path(env.get('SHARED_DIR') or home / '.ground-station')
        self.live = Path(env['LIVE_PATH'])
        self.raw = Path(env['RAW_PATH'])
        self.log_file = env['AEROLINK_LOG']
        self.db_file = env['DB_FILE']
        # short, because a pass may be waiting for the dongle; what couldn't be written waits in memory
        self.db_timeout = float(env.get('DB_TIMEOUT', 0.8))
        self.flush_every = float(env.get('FLUSH_SECONDS', 3))
        self.signal_every = float(env.get('SIGNAL_SECONDS', 4))
        self.scale = float(env.get('BACKOFF_SCALE', 1))
        self.keep_days = int(env.get('KEEP_DAYS') or 30)
        self.downlink_conf = env.get('DOWNLINK_CONF') or home / '.raspberry-downlink.conf'
        self.quiet_warn = float(env.get('QUIET_WARN', 7200))
        # systemd's /run/aerolink: in memory, because the spectrum is written twice a second
        self.run_dir = env.get('RUNTIME_DIRECTORY', '')
        self.spectrum_lib = '' if env.get('LIVE_SPECTRUM') == 'false' else env.get('SPECTRUM_LIB') or '/opt/aerolink/lib/al1-spectrum.so'
        self.receivers = [self._vdl2(env)]
        if env.get('ACARS_SDR_DEVICE', '').lower() != 'off':
            self.receivers.append(self._acars(env))
        self.lines = queue.Queue()
        self.pending = []
        self.levels = {}             # frequency -> (time, level, noise) of its last frames
        self.levels_new = False
        self.store = self.raw_f = None
        self.raw_day = ''
        self.state, self.reason, self.until, self.since = 'starting', '', None, time.time()
        self.last_message = None
        self.pause_id = None
        self.last_flush = self.last_status = self.last_signal = 0
        self.last_db_error = -1e9
        self.stopping = False

    def _vdl2(self, env):
        chans = channels(env.get('CHANNELS', ''))
        options = ['--gain', env.get('GAIN') or '40', '--correction', env.get('PPM') or '0', '--centerfreq', str(centre(chans))]
        if env.get('BIAS_TEE') == 'true':
            options += ['--bias', '1']
        if env.get('STATION_ID'):
            options += ['--station-id', env['STATION_ID']]
        options += ['--output', 'decoded:json:file:path=-'] + [str(c) for c in chans]
        return Receiver(self, 'vdl2', env.get('SDR_DEVICE', ''), chans, env.get('DUMPVDL2') or '/opt/aerolink/bin/dumpvdl2', options)

    def _acars(self, env):
        chans = acars_channels(env.get('ACARS_CHANNELS', ''))
        gain = env.get('ACARS_GAIN') or '40'
        options = ['-g', gain if float(gain) else '0.1',         # 0 would be acarsdec's automatic gain
                   '-p', env.get('ACARS_PPM') or '0', '-c', '%.3f' % (centre(chans, ACARS_REACH) / 1e6)]
        if env.get('ACARS_BIAS_TEE') == 'true':
            options += ['-B', '1']
        if env.get('STATION_ID'):
            options += ['-i', env['STATION_ID']]
        options += ['--output', 'json:file:path=-'] + ['%.3f' % (c / 1e6) for c in chans]
        return Second(self, 'acars', env.get('ACARS_SDR_DEVICE', ''), chans, env.get('ACARSDEC') or '/opt/aerolink/bin/acarsdec', options)

    # ---- log and status ------------------------------------------------------------------
    def log(self, text, level='INFO'):
        try:
            with open(self.log_file, 'a') as f:
                f.write('%s listen %s : %s\n' % (time.strftime('%d-%m-%Y %H:%M:%S'), level, text))
        except OSError:
            pass

    def write_json(self, name, data):
        try:
            tmp = self.live / (name + '.tmp')
            tmp.write_text(json.dumps(data))
            tmp.chmod(0o644)
            tmp.rename(self.live / name)
        except OSError:
            pass

    def there(self):
        """The receivers that have, or should have, a dongle."""
        return [r for r in self.receivers if r.link == 'vdl2' or r.state not in ('starting', 'absent')]

    def write_status(self):
        self.last_status = time.monotonic()
        first = self.receivers[0]
        self.write_json('status.json', {
            'state': self.state, 'reason': self.reason, 'until': self.until, 'since': int(self.since),
            'serial': first.dongle['serial'] if first.dongle else None, 'last_message': self.last_message,
            'pid': os.getpid(), 'updated': int(time.time()), 'channels': first.chans,
            'receivers': [r.status() for r in self.there()]})

    def write_signal(self):
        """The last minutes' levels, channel by channel, for the live page."""
        now = time.time()
        if time.monotonic() - self.last_signal < self.signal_every or not self.levels_new:
            return
        self.last_signal, self.levels_new = time.monotonic(), False
        out = []
        for r in self.there():
            for f in r.chans:
                got = [x for x in self.levels.get(f, ()) if x[0] > now - SIGNAL_FOR]
                last = got[-1] if got else (None, None, None)
                out.append({'freq': f, 'link': r.link, 'n': len(got), 'ts': last[0], 'level': last[1], 'noise': last[2],
                            'recent': [x[:2] for x in got[-SIGNAL_MAX:]]})
        self.write_json('signal.json', {'updated': int(now), 'channels': out})

    def update(self):
        """The station listens while any receiver does; else the first one's state counts."""
        rs = self.there()
        r = next((x for x in rs if x.state == 'listening'), rs[0])
        new = ('listening', '', None) if r.state == 'listening' else (r.state, r.reason, r.until)
        if new[0] != 'starting':
            self.set_state(*new)
        self.write_status()

    def set_state(self, state, reason='', until=None):
        if (state, reason) != (self.state, self.reason):
            self.since = time.time()
            self.note_pause(state, reason)
        self.state, self.reason, self.until = state, reason, until

    def note_pause(self, state, reason):
        try:
            if self.pause_id:
                self.db().resume(self.pause_id, time.time())
                self.pause_id = None
            if state in ('paused', 'fault', 'stopped'):
                self.pause_id = self.db().pause(time.time(), reason if state == 'paused' else state)
        except sqlite3.Error as e:
            self.db_error(e)

    # ---- database and raw file -------------------------------------------------------------
    def db(self):
        if self.store is None:
            self.store = Store(self.db_file, timeout=self.db_timeout)
        return self.store

    def db_error(self, e):
        try:
            if self.store:
                self.store.rollback()
        except sqlite3.Error:
            pass
        if time.monotonic() - self.last_db_error >= 60:
            self.last_db_error = time.monotonic()
            self.log('The database could not be written (%s); the messages wait in memory' % e, 'WARN')

    def take_lines(self):
        while True:
            try:
                line = self.lines.get_nowait()
            except queue.Empty:
                return
            self.write_raw(line)
            level = parse.signal(line)
            if level:
                self.levels.setdefault(level[0], collections.deque(maxlen=500)).append((round(time.time(), 1),) + level[1:])
                self.levels_new = True
                for r in self.receivers:
                    if (r.link == 'acars') == (level[0] < 135000000):
                        r.heard()
            m = parse_line(line)
            if m:
                if m.kind != 'link':
                    self.last_message = int(time.time())
                self.pending.append(m)
                if len(self.pending) > QUEUE_MAX:
                    del self.pending[0]

    def write_raw(self, line):
        day = time.strftime('%Y-%m-%d')
        try:
            if day != self.raw_day:
                if self.raw_f:
                    self.raw_f.close()
                self.raw_f = open(self.raw / (day + '.jsonl'), 'a')
                self.raw_day = day
            self.raw_f.write(line.rstrip('\n') + '\n')
        except (OSError, ValueError):
            self.raw_day = ''        # a full disk: try again with the next line

    def flush(self, force=False):
        if not force and time.monotonic() - self.last_flush < self.flush_every:
            return
        self.last_flush = time.monotonic()
        try:
            if self.raw_f:
                self.raw_f.flush()
        except (OSError, ValueError):
            self.raw_day = ''
        if not self.pending:
            return
        try:
            for m in self.pending:
                try:
                    self.db().add(m)
                except (ValueError, OverflowError) as e:      # damaged on its way: the others go on
                    self.log('A message could not be stored (%s)' % type(e).__name__, 'WARN')
            self.store.commit()
            self.pending = []
        except sqlite3.Error as e:
            self.db_error(e)

    def daily(self):
        """Once a day, and at the start: old messages and raw files go."""
        today = time.strftime('%Y-%m-%d')
        if today == getattr(self, 'tidied', None):
            return
        self.tidied = today
        try:
            self.db().prune(time.time(), self.keep_days)
        except sqlite3.Error as e:
            self.db_error(e)
        threading.Thread(target=self._tidy, args=(today,), daemon=True).start()

    def _tidy(self, today):
        try:
            tidy_raw(self.raw, today, self.keep_days)
        except OSError as e:
            self.log('Tidying the raw files failed: %s' % e, 'WARN')

    # ---- the loop ------------------------------------------------------------------------------
    def claim(self):
        """Dongles of our own are told to the other projects; one lent by them is not."""
        f = self.shared / 'claims-aerolink.json'
        satwx = sharing.satwx_serial(self.shared)
        own = [{'role': r.link, 'serial': r.dongle['serial']} for r in self.receivers
               if r.dongle and r.dongle['serial'] != satwx]
        try:
            tmp = f.with_suffix('.tmp')
            tmp.write_text(json.dumps({'project': 'aerolink', 'made': int(time.time()), 'dongles': own}))
            tmp.rename(f)
        except OSError:
            pass

    def step(self):
        self.take_lines()
        for r in self.receivers:
            r.step()
            r.count_quiet()

    def run(self):
        for s in (signal.SIGTERM, signal.SIGINT):
            signal.signal(s, lambda *_: setattr(self, 'stopping', True))
        (self.shared / 'holds').mkdir(parents=True, exist_ok=True)
        sharing.drop_dead_holds(self.shared)
        self.log('Started: ' + '; '.join('%s %s MHz' % (r.link.upper(), ' '.join('%.3f' % (c / 1e6) for c in r.chans)) for r in self.receivers))
        try:
            self.db().close_open_pauses(time.time())
        except sqlite3.Error as e:
            self.db_error(e)
        while not self.stopping:
            self.step()
            self.flush()
            self.daily()
            self.write_signal()
            if time.monotonic() - self.last_status > STATUS_EVERY:
                self.write_status()
            time.sleep(0.5 if self.scale == 1 else 0.05)
        for r in self.receivers:
            if r.proc:
                r.proc.terminate()       # all at once, then each may take its time
        for r in self.receivers:
            r.end()
        self.take_lines()
        self.flush(force=True)
        self.set_state('stopped')
        self.write_status()
        if self.store:
            self.store.close()
        self.log('Stopped')

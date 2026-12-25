#!/usr/bin/env python3
"""The station's health checks and its messages to Discord (scripts/alerts.sh, docs/discord.md).

    alerts.py check | status | test

Each problem is posted when it is found, again every 24 hours while it lasts, and once more when it
is fixed. alerts.json: the problems now ("alerts") and what Discord was told ("told"); a post that
failed isn't told, so the next run tries again. The settings come from the environment.

What an aircraft sent is never posted, nor why a receiver failed (it may hold paths), and the
webhook's address, which is a password, never reaches the log.
"""
import json
import os
import shutil
import subprocess
import sys
import time
import urllib.error
import urllib.request

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import machine      # noqa: E402  (scripts/tools/machine.py)

E = os.environ
LIVE = E.get('LIVE_PATH', '/srv/aerolink/live')
FILE = os.path.join(LIVE, 'alerts.json')
REPEAT = 24 * 3600
QUIET = 6 * 3600            # of listening, pauses left out: at night an hour without a message is normal
AGENT = 'Raspberry-AeroLink (https://github.com/holifo/raspberry-aerolink, 1)'      # Discord refuses urllib's own
NAMES = {'vdl2': 'VDL2', 'acars': 'ACARS'}


def read(name):
    try:
        with open(os.path.join(LIVE, name)) as f:
            d = json.load(f)
        return d if isinstance(d, dict) else {}
    except (OSError, ValueError):
        return {}


def log(text, level='INFO'):
    try:
        with open(E['AEROLINK_LOG'], 'a') as f:
            f.write('%s alerts %s : %s\n' % (time.strftime('%d-%m-%Y %H:%M:%S'), level, text))
    except (KeyError, OSError):
        pass


# ---- the checks: each gives {key: text} ----------------------------------------------------
def listening(now):
    s = read('status.json')
    if now - s.get('updated', 0) > 300:
        return {'service': 'The listening service is not running (journalctl -u al1-listen).'}
    out = {}
    for r in s.get('receivers', []):
        link = r.get('link', 'vdl2')
        name = NAMES.get(link, link)
        if r.get('state') == 'fault':
            out['fault_' + link] = ('%s: no free RTL-SDR found.' if r.get('reason') == 'no_dongle'
                                    else '%s is not receiving: see Admin > Live log.') % name
        elif r.get('state') == 'listening' and r.get('quiet', 0) >= QUIET:
            out['quiet_' + link] = '%s has heard nothing for %d hours of listening: check the antenna, its cable and the gain.' % (name, r['quiet'] // 3600)
    return out


def disk(now):
    full = {}
    for path in ('/', LIVE):
        try:
            u = shutil.disk_usage(path)
        except OSError:
            continue
        if 100 * u.used >= 95 * (u.used + u.free):
            full[os.stat(path).st_dev] = '%d MB' % (u.free // 1048576)
    return {'disk': 'The disk is nearly full: %s free.' % ', '.join(full.values())} if full else {}


def hot(now):
    try:
        with open('/sys/class/thermal/thermal_zone0/temp') as f:
            t = int(f.read()) / 1000
    except (OSError, ValueError):
        return {}
    return {'hot': 'The %s is hot: %.0f °C.' % (machine.name(), t)} if t >= 80 else {}


def power(now):
    try:
        out = subprocess.run(['vcgencmd', 'get_throttled'], capture_output=True, text=True, timeout=5).stdout
        low = int(out.strip().split('=')[1], 16) & 1
    except (OSError, ValueError, IndexError, subprocess.SubprocessError):
        return {}
    return {'power': 'Under-voltage: the %s\'s power supply is too weak.' % machine.name()} if low else {}


def certificate(now):
    crt = '/etc/al1-tls/certificates/%s.crt' % E.get('WEB_SERVER_NAME', '')
    if E.get('TLS_AUTO') != 'true' or not os.path.isfile(crt):
        return {}
    try:
        r = subprocess.run(['openssl', 'x509', '-in', crt, '-noout', '-checkend', str(10 * 86400)], capture_output=True, timeout=10)
    except (OSError, subprocess.SubprocessError):
        return {}
    return {'cert': 'The HTTPS certificate runs out within 10 days: its renewal is failing.'} if r.returncode == 1 else {}


def backup(now):
    return {'backup': 'The last backup failed: see Admin > Live log.'} if read('backup.json').get('ok') is False else {}


CHECKS = (listening, disk, hot, power, certificate, backup)


# ---- Discord -------------------------------------------------------------------------------
def post(text, waited=False):
    """'' when it was posted, else why not; never with the webhook's address."""
    body = json.dumps({'content': text[:2000], 'allowed_mentions': {'parse': []}}).encode()
    try:
        req = urllib.request.Request(E['DISCORD_WEBHOOK'], body, {'Content-Type': 'application/json', 'User-Agent': AGENT})
        urllib.request.urlopen(req, timeout=30).close()
        return ''
    except urllib.error.HTTPError as e:
        if e.code == 429 and not waited:          # as long as Discord asks, once
            try:
                time.sleep(min(60, float(e.headers.get('Retry-After') or 5)) + 1)
            except ValueError:
                time.sleep(5)
            return post(text, True)
        return 'HTTP %d' % e.code
    except Exception as e:
        return type(e).__name__


def message(lines):
    return '**%s**\n%s' % (E.get('STATION_TITLE') or 'Raspberry-AeroLink', '\n'.join(lines))


def check():
    now, old, found = int(time.time()), read('alerts.json'), {}
    before = {a['key']: a for a in old.get('alerts', [])}
    told = old.get('told', {})
    for fn in CHECKS:
        try:
            found.update(fn(now))
        except Exception as e:          # one broken check must not stop the others
            log('%s: %s' % (fn.__name__, type(e).__name__), 'WARN')
    for key, text in found.items():
        if key not in before:
            log(text, 'WARN')
    for key, a in before.items():
        if key not in found:
            log('Fixed: ' + a['text'])
    lines, then = [], {}
    for key, text in found.items():
        t = told.get(key)
        again = t and now - t['sent'] >= REPEAT
        if not t or again:
            lines.append('⚠️ ' + ('Still: ' if again else '') + text)
        then[key] = {'sent': now if not t or again else t['sent'], 'text': text}
    lines += ['✅ Fixed: ' + t['text'] for key, t in told.items() if key not in found]
    if not E.get('DISCORD_WEBHOOK') or E.get('DISCORD_ALERTS') != 'true':
        then = {}
    elif lines:
        why = post(message(lines))
        if why:
            log('Discord post failed (%s); trying again in 10 minutes' % why, 'WARN')
            then = told
    tmp = FILE + '.tmp'
    with open(tmp, 'w') as f:
        json.dump({'made': now, 'told': then, 'alerts': [
            {'key': k, 'since': before.get(k, {}).get('since', now), 'text': v} for k, v in found.items()]}, f)
    os.chmod(tmp, 0o644)
    os.replace(tmp, FILE)


def main(what):
    if what == 'check':
        check()
    elif what == 'status':
        d = read('alerts.json')
        print('\n'.join(a['text'] for a in d.get('alerts', [])) or ('No problems' if d else 'Not checked yet'))
    elif what == 'test':
        if not E.get('DISCORD_WEBHOOK'):
            sys.exit('discord_webhook is not set (docs/discord.md)')
        why = post(message(['Test message: posting to Discord works.']))
        if why:
            sys.exit('Discord post failed (%s)' % why)
        print('Posted a test message to Discord')
    else:
        sys.exit(__doc__.strip())


if __name__ == '__main__':
    main(sys.argv[1] if len(sys.argv) > 1 else 'check')

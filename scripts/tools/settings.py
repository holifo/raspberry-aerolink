#!/usr/bin/env python3
#
# Station settings for install_and_upgrade.sh.
#
# config/settings.yml (tracked in git) holds every setting with its default. The answers given
# during setup go to config/settings.local.yml (not tracked, mode 600), which overrides it, so a
# "git pull" never clashes with them. The install merges the two into config/.settings.merged.yml,
# which Ansible reads.
#
#   settings.py summary        show the station's main settings (password hidden)
#   settings.py setup          ask the setup questions; Enter keeps the value shown
#   settings.py merged FILE    write settings.yml + settings.local.yml merged into FILE
#   settings.py ask-new        ask only the questions added since this station's setup (upgrades)
#   settings.py free-port      give the web panel a port no other site here uses
#   settings.py set KEY VALUE  set one setting in settings.local.yml

import getpass
import glob
import json
import os
import re
import sys

import yaml

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import machine                  # noqa: E402  (scripts/tools/machine.py)

REPO = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
BASE = os.path.join(REPO, 'config', 'settings.yml')
LOCAL = os.path.join(REPO, 'config', 'settings.local.yml')
SCHEMA = os.path.join(REPO, 'config', 'settings_schema.json')

# (setting, question, kind); kind: text, number, integer, bool, choice, password, secret, …
QUESTIONS = [
    ('station_title',           'Station name shown in the web panel',               'text'),
    ('latitude',                'Latitude in decimal degrees (north +)',             'number'),
    ('longitude',               'Longitude in decimal degrees (east +)',             'number'),
    ('altitude',                'Altitude in metres',                                'number'),
    ('sdr_device',              'RTL-SDR serial number (- = automatic: Raspberry-SatWX\'s, or the first free one)', 'dongle'),
    ('gain',                    'Gain in dB (0-49.6)',                               'number'),
    ('bias_tee',                'Power an LNA through the antenna cable (bias tee)', 'bool'),
    ('acars_sdr_device',        'Second RTL-SDR for classic ACARS: serial number (- = automatic, off = none)', 'dongle'),
    ('web_port',                'Web panel port',                                    'integer'),
    ('admin_username',          'Admin user name',                                   'text'),
    ('admin_password',          'Admin password (also opens the messages)',          'password'),
    ('tls_auto',                'HTTPS with a free Let\'s Encrypt certificate through DuckDNS (accepts Let\'s Encrypt\'s subscriber agreement)', 'bool'),
    ('web_server_name',         'Your DuckDNS name (xxx.duckdns.org)',               'duckdns'),
    ('letsencrypt_email',       'E-mail address for Let\'s Encrypt',                 'email'),
    ('duckdns_token',           'DuckDNS token (from duckdns.org, when signed in)',   'secret'),
    ('cloudflare_tunnel',       'Cloudflare Tunnel to hide the station\'s IP (quick = a free address to try it, named = your own domain)', 'choice'),
    ('cloudflare_hostname',     'The tunnel\'s public hostname (e.g. station.example.com)', 'hostname'),
    ('cloudflare_token',        'The tunnel\'s token (Zero Trust > Networks > Tunnels > your tunnel)', 'secret'),
    ('discord_webhook',         'Discord webhook to post station alerts to (- = none)', 'secret'),
]

QUESTIONS = [(k, machine.fill(q), t) for k, q, t in QUESTIONS]

# questions added after stations were first set up: an upgrade asks them once (ask-new)
NEW_QUESTIONS = ()
DUCKDNS = re.compile(r'^[a-z0-9-]+\.duckdns\.org$')
TLS_KEYS = ('web_server_name', 'letsencrypt_email', 'duckdns_token')   # only after a "yes" to tls_auto
CF_KEYS = ('cloudflare_hostname', 'cloudflare_token')                    # only with a named tunnel


def load(path):
    if not os.path.isfile(path):
        return {}
    with open(path) as f:
        return yaml.safe_load(f) or {}


def merged():
    data = load(BASE)
    data.update(load(LOCAL))
    return data


def shown(key, kind, value):
    if kind in ('password', 'secret'):
        return '(set)' if value else '(not set)'
    if kind == 'bool':
        return 'yes' if value else 'no'
    if kind == 'dongle' and not value:
        return 'automatic'
    return '' if value is None else str(value)


def skip(key, data):
    """Questions that only follow a yes to another one."""
    if key in TLS_KEYS:
        return not data.get('tls_auto')
    if key in CF_KEYS:
        return data.get('cloudflare_tunnel') != 'named'
    return False


def summary():
    data = merged()
    source = 'config/settings.local.yml over config/settings.yml' if os.path.isfile(LOCAL) else 'config/settings.yml'
    print('   Settings from ' + source + ':')
    for key, question, kind in QUESTIONS:
        if skip(key, data):
            continue
        print('     %-50s %s' % (question, shown(key, kind, data.get(key))))


def nginx_ports():
    """The ports other nginx sites on this Pi listen on (Raspberry-SatWX's, Raspberry-Downlink's)."""
    ports = set()
    for f in glob.glob(os.environ.get('NGINX_ENABLED', '/etc/nginx/sites-enabled') + '/*'):
        if os.path.basename(f).startswith('aerolink'):
            continue
        try:
            for m in re.finditer(r'^\s*listen\s+(?:\[::\]:)?(\d+)', open(f).read(), re.M):
                ports.add(int(m.group(1)))
        except OSError:
            pass
    return ports


def other_ports(now):
    """A web panel port no other site uses: the setting's, else 8080, 8081, …"""
    taken = nginx_ports()
    p = int(now or 80)
    if p not in taken:
        return p
    p = 8080
    while p in taken:
        p += 1
    return p


def local_keys():
    try:
        return set((yaml.safe_load(open(LOCAL)) or {}).keys())
    except (OSError, ValueError, AttributeError):
        return set()


def setup(only=None):
    try:
        tty = open('/dev/tty')
    except OSError:
        sys.exit('No terminal to ask the setup questions on - edit config/settings.local.yml instead')
    with open(SCHEMA) as f:
        props = json.load(f)['properties']
    data = merged()
    answers = load(LOCAL)

    def ask(prompt):
        sys.stdout.write(prompt)
        sys.stdout.flush()
        line = tty.readline()
        if not line:
            sys.exit('\nStopped')
        return line.strip()

    print('   Press Enter to keep the value in [brackets].')
    for key, question, kind in QUESTIONS:
        if only is not None and key not in only:
            continue
        now = data.get(key)
        if key == 'web_port' and 'web_port' not in local_keys():
            now = other_ports(now)           # a sibling project's web panel may use 80 already
        view = dict(data, **answers)
        if skip(key, view):
            continue
        if kind == 'duckdns' and not DUCKDNS.match(str(now or '')):
            now = None                       # e.g. the example "localhost": no default to keep
        while True:
            if kind == 'password':
                sys.stdout.flush()
                hint = 'Enter keeps the current one' if now else 'needed'
                value = getpass.getpass('   %s (%s): ' % (question, hint), stream=sys.stdout)
                if not value and now:
                    value = now
                elif not value:
                    print('     A password is needed.')
                    continue
                elif len(value) < 8:
                    print('     Use at least 8 characters.')
                    continue
                elif getpass.getpass('   Again: ', stream=sys.stdout) != value:
                    print('     The two don\'t match.')
                    continue
                break
            if kind == 'choice':
                options = props[key]['enum']
                print('   %s: %s' % (question, ', '.join(options)))
            if kind == 'secret':                # a token: not shown on the screen (nor in a pasted log)
                sys.stdout.flush()
                raw = getpass.getpass('   %s [%s]: ' % (question, shown(key, kind, now)), stream=sys.stdout)
            else:
                raw = ask('   %s [%s]: ' % (question, shown(key, kind, now)))
            raw = ''.join(c for c in raw if c.isprintable()).strip()
            if raw == '':
                if kind == 'duckdns' and not now:
                    print('     Please give your DuckDNS name, for example mystation.duckdns.org.')
                    continue
                value = now
                break
            if raw == '-' and kind in ('dongle', 'secret', 'email'):
                value = ''
                break
            try:
                if kind == 'number':
                    value = float(raw)
                    if key == 'gain' and not 0 <= value <= 49.6:
                        raise ValueError('between 0 and 49.6')
                    if key == 'latitude' and not -90 <= value <= 90:
                        raise ValueError('between -90 and 90')
                    if key == 'longitude' and not -180 <= value <= 180:
                        raise ValueError('between -180 and 180')
                elif kind == 'integer':
                    value = int(raw)
                    if not 1 <= value <= 65534:
                        raise ValueError('between 1 and 65534')
                    if key == 'web_port' and value in nginx_ports():
                        raise ValueError('not %d: another web site on this %s uses it' % (value, machine.name()))
                    # the plain web port can't be the HTTPS one (nginx then won't start)
                    if key == 'web_port' and (view.get('tls_auto') or view.get('enable_tls')) \
                            and value == int(view.get('web_tls_port') or 443):
                        raise ValueError('not %d: that is the HTTPS port (web_tls_port); 80 is usual' % value)
                elif kind == 'bool':
                    if raw.lower() not in ('y', 'yes', 'n', 'no'):
                        raise ValueError('yes or no')
                    value = raw.lower().startswith('y')
                elif kind == 'dongle':
                    if not re.match(props[key]['pattern'], raw):
                        raise ValueError('a serial number as rtl_test shows it')
                    value = raw
                elif kind in ('email', 'secret'):
                    if key == 'cloudflare_token':      # Cloudflare shows it inside a command: keep the token
                        raw = raw.split()[-1]
                    if not re.match(props[key]['pattern'], raw):
                        raise ValueError('an e-mail address' if kind == 'email' else
                                         'the token as Cloudflare shows it (a long string starting eyJ)'
                                         if key == 'cloudflare_token' else
                                         'the address as Discord shows it (https://discord.com/api/webhooks/…)'
                                         if key == 'discord_webhook' else
                                         'the token as DuckDNS shows it (36 characters)')
                    value = raw
                elif kind == 'hostname':
                    name = re.sub(r'^https?://', '', raw.lower()).split('/')[0].rstrip('.')
                    if not re.match(props[key]['pattern'], name) or '.' not in name:
                        raise ValueError('a host name like station.example.com')
                    value = name
                elif kind == 'duckdns':
                    name = raw.lower().rstrip('.')
                    name = re.sub(r'^https?://', '', name).split('/')[0]
                    if '.' not in name:
                        name += '.duckdns.org'       # "mystation" is enough
                    if not DUCKDNS.match(name):
                        raise ValueError('your DuckDNS name, like mystation.duckdns.org')
                    value = name
                elif kind == 'choice':
                    if raw not in props[key]['enum']:
                        raise ValueError('one of: ' + ', '.join(props[key]['enum']))
                    value = raw
                else:
                    value = raw
                break
            except ValueError as e:
                print('     Please give %s.' % (e if str(e) and 'could not convert' not in str(e)
                                                  and 'invalid literal' not in str(e) else 'a number'))
        answers[key] = value

    save_local(answers)
    print('   Saved to config/settings.local.yml')


def save_local(answers):
    old = os.umask(0o077)
    try:
        with open(LOCAL, 'w') as f:
            f.write('# This station\'s answers to the setup questions (install_and_upgrade.sh).\n'
                    '# They override config/settings.yml. Not tracked by git; keep it private.\n')
            yaml.safe_dump(answers, f, default_flow_style=False, sort_keys=False, allow_unicode=True)
    finally:
        os.umask(old)
    os.chmod(LOCAL, 0o600)


def check_value(key, raw):
    """The value of a setting typed as raw text, checked against the schema (ValueError if not
    valid). A yes/no setting takes on/off, yes/no, true/false."""
    with open(SCHEMA) as f:
        prop = json.load(f)['properties'].get(key)
    if prop is None:
        raise ValueError('Unknown setting: ' + key)
    kind = prop.get('type')
    if isinstance(kind, list):            # the RTL-SDR's serial: kept as typed, "00000004" too
        value = str(raw).strip()
    elif kind == 'string':
        value = str(raw)                  # as typed: '#3a2600' would read as a YAML comment
    elif kind == 'boolean':
        if str(raw).lower() not in ('on', 'off', 'yes', 'no', 'true', 'false'):
            raise ValueError('%s takes on or off' % key)
        value = str(raw).lower() in ('on', 'yes', 'true')
    else:
        try:
            value = yaml.safe_load(raw)
        except yaml.YAMLError:
            value = None
        if isinstance(value, bool) or not isinstance(value, (int, float)):
            raise ValueError('%s takes a number' % key)
        if kind == 'integer' and value != int(value):
            raise ValueError('%s takes a whole number' % key)
        if kind == 'integer':
            value = int(value)
        if value < prop.get('minimum', value) or value > prop.get('maximum', value):
            raise ValueError('%s takes %s to %s' % (key, prop.get('minimum', ''), prop.get('maximum', '')))
    if key == 'cloudflare_hostname':
        value = value.strip().lower().rstrip('.')
    if 'enum' in prop and value not in prop['enum']:
        raise ValueError('%s takes one of: %s' % (key, ', '.join(str(v) for v in prop['enum'])))
    if len(str(value)) > prop.get('maxLength', 1000):
        raise ValueError('%s: at most %d characters' % (key, prop['maxLength']))
    if prop.get('pattern') and not re.search(prop['pattern'], str(value)):
        raise ValueError('%s: %r is not valid' % (key, value))
    if key in ('web_port', 'web_tls_port') and value in nginx_ports():
        raise ValueError('%s: another web site on this %s uses port %d' % (key, machine.name(), value))
    if key in ('channels', 'acars_channels'):
        sys.path.insert(0, os.path.join(REPO, 'scripts'))
        from aerolink.listener import acars_channels, channels
        (channels if key == 'channels' else acars_channels)(value)                   # ValueError says what is wrong with them
    return value


def set_value(key, raw):
    """Set one setting in settings.local.yml."""
    try:
        value = check_value(key, raw)
    except ValueError as e:
        sys.exit(str(e))
    answers = load(LOCAL)
    answers[key] = value
    save_local(answers)


def write_merged(path):
    old = os.umask(0o077)
    try:
        with open(path, 'w') as f:
            f.write('# Made by install_and_upgrade.sh from config/settings.yml and config/settings.local.yml.\n'
                    '# Do not edit: change those two files and run the install again.\n')
            yaml.safe_dump(merged(), f, default_flow_style=False, sort_keys=False, allow_unicode=True,
                           explicit_start=True, explicit_end=True)
    finally:
        os.umask(old)


if __name__ == '__main__':
    cmd = sys.argv[1] if len(sys.argv) > 1 else ''
    if cmd == 'summary':
        summary()
    elif cmd == 'setup':
        setup()
    elif cmd == 'ask-new':
        local = load(LOCAL)
        missing = [k for k in NEW_QUESTIONS if k not in local]
        missing = [k for k in missing if not skip(k, merged())
                   or (k in TLS_KEYS and 'tls_auto' in missing)
                   or (k in CF_KEYS and 'cloudflare_tunnel' in missing)]
        if missing:
            print('   A new question since this station was set up:' if len(missing) == 1
                  else '   New questions since this station was set up:')
            setup(missing)
    elif cmd == 'free-port':
        # an install without questions: a port no sibling project's web panel uses
        if 'web_port' not in local_keys():
            port = other_ports(merged().get('web_port'))
            if port != merged().get('web_port'):
                set_value('web_port', str(port))
                print(port)
    elif cmd == 'set' and len(sys.argv) == 4:
        set_value(sys.argv[2], sys.argv[3])
    elif cmd == 'merged' and len(sys.argv) == 3:
        write_merged(sys.argv[2])
    else:
        sys.exit(__doc__ if __doc__ else 'Usage: settings.py summary | setup | merged FILE')

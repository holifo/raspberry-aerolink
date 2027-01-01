#!/usr/bin/env python3
#
# The web panel's settings page (Admin > Settings). Run as the station user by
# scripts/settings_web.sh, which www-data may start through sudo (030_al1-www-data).
#
#   settings_form.py show    print the page's sections and this station's values as JSON
#   settings_form.py apply   read {"setting": "value as typed", ...} as JSON on stdin, check every
#                            value against config/settings_schema.json, save them to
#                            config/settings.local.yml (like settings.py set), refresh the merged
#                            file and write ~/.raspberry-aerolink.conf and the web panel's Config.php
#                            again (render_config.py). Prints a JSON result.
#
# Settings that need the install (nginx, certificates, the tunnel) are saved, but the
# installed copies keep their old values until ./install_and_upgrade.sh runs: the old values wait
# in config/.settings.pending.yml, which the install deletes. The admin password, the admin user
# name, the admin lock and the tokens are never shown or changed here (SSH only).

import json
import os
import sys

import yaml

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import machine                  # noqa: E402  (scripts/tools/machine.py)
import settings                 # noqa: E402  (scripts/tools/settings.py)
import render_config            # noqa: E402

PENDING = os.path.join(settings.REPO, 'config', '.settings.pending.yml')
MERGED = os.path.join(settings.REPO, 'config', '.settings.merged.yml')

# flags: a = advanced (folded), i = needs the install, r = restarts the listening service,
#        s = secret (only "set" / "not set"), l = locked (shown, changed over SSH only)
# (setting, flags, label, help)
FORM = [
  ('station', [
    ('station_title', '', 'Station name', 'Shown on every page and in the browser tab.'),
    ('latitude', '', 'Latitude', 'Decimal degrees, north positive. Used for the map and the distances.'),
    ('longitude', '', 'Longitude', 'Decimal degrees, east positive.'),
    ('altitude', '', 'Altitude', 'Metres above sea level.'),
    ('lang_setting', '', 'Default language', 'The web panel\'s language for visitors who haven\'t picked one in the menu.'),
  ]),
  ('receiver', [
    ('sdr_device', 'r', 'RTL-SDR', 'Its serial number. Empty = automatic: Raspberry-SatWX\'s Meteor dongle when it is on this {machine} (AeroLink steps aside for its passes), else the first one no other project uses.'),
    ('gain', 'r', 'Gain', 'dB, 0-49.6. Too high near an airport overloads the receiver.'),
    ('ppm', 'r', 'Frequency correction', 'PPM of the RTL-SDR.'),
    ('bias_tee', 'r', 'Bias tee', 'Power an LNA through the antenna cable.'),
    ('channels', 'r', 'Channels', 'Up to 8 in MHz, at most 0.8 MHz apart, separated by spaces. Empty = the European ones: 136.675 136.725 136.775 136.825 136.850 136.875 136.900 136.975.'),
    ('acars_sdr_device', 'r', 'Second RTL-SDR, for classic ACARS', 'Its serial number. It listens around 131 MHz while the first one listens to VDL2. Empty = the first RTL-SDR that is free, if there is one; off = none. Raspberry-SatWX\'s is never used.'),
    ('acars_gain', 'r', 'Its gain', 'dB, 0-49.6.'),
    ('acars_ppm', 'r', 'Its frequency correction', 'PPM of that RTL-SDR.'),
    ('acars_bias_tee', 'r', 'Its bias tee', 'Power an LNA through that antenna\'s cable.'),
    ('acars_channels', 'r', 'ACARS channels', 'Up to 8 in MHz, at most 2 MHz apart, separated by spaces. Empty = the European ones: 131.525 131.550 131.725 131.825.'),
    ('live_spectrum', 'r', 'Live spectrum', 'A moving spectrum and waterfall on the Live page. It costs a few percent of one processor core.'),
    ('station_id', 'ar', 'Station name in the raw messages', 'Letters, digits, - and _ (empty = none).'),
  ]),
  ('messages', [
    ('messages_public', '', 'Messages for everyone', 'Let anyone read the messages\' text. Off: only after signing in to Admin. Many countries have rules about passing on radio messages not meant for you.'),
    ('keep_days', 'r', 'Keep messages for', 'Days. Flights, positions and statistics stay.'),
  ]),
  ('web', [
    ('web_datetime_format', '', 'Date and time format', 'PHP date format, e.g. d/m/Y H:i:s.'),
    ('web_server_name', 'i', 'Server name', 'The station\'s host name (DNS name or IP), used for the TLS certificate.'),
    ('enable_non_tls', 'i', 'Plain HTTP', 'Serve the web panel over HTTP.'),
    ('web_port', 'i', 'HTTP port', 'The port the web panel listens on.'),
    ('enable_tls', 'i', 'HTTPS', 'Serve the web panel over HTTPS with your own certificate.'),
    ('tls_auto', 'i', 'HTTPS done for you', 'Get and renew a free Let\'s Encrypt certificate for the server name (a DuckDNS name) through DuckDNS; turning it on accepts Let\'s Encrypt\'s subscriber agreement.'),
    ('web_tls_port', 'i', 'HTTPS port', 'The port for HTTPS.'),
    ('letsencrypt_email', 'i', 'E-mail for Let\'s Encrypt', 'Your address for the Let\'s Encrypt account.'),
    ('duckdns_token', 's', 'DuckDNS token', ''),
    ('tls_public_port', 'i', 'HTTPS port seen from the internet', 'When the router forwards another port to the HTTPS port (0 = the same).'),
    ('cloudflare_tunnel', 'i', 'Cloudflare Tunnel', 'Visitors come through Cloudflare, so the station\'s IP address stays hidden and no router port has to be open. Quick: a free random address that changes each time; named: your own hostname.'),
    ('cloudflare_hostname', 'i', 'Cloudflare hostname', 'The named tunnel\'s public hostname; its route to http://localhost and the web port is set in Cloudflare\'s dashboard.'),
    ('cloudflare_token', 's', 'Cloudflare tunnel token', ''),
    ('lock_admin_page', 'l', 'Admin sign-in', 'Ask for the user name and password on the admin pages and for the messages.'),
    ('admin_username', 'l', 'Admin user name', ''),
    ('admin_password', 's', 'Admin password', ''),
  ]),
  ('discord', [
    ('discord_webhook', 's', 'Webhook', 'The channel the alerts go to. Not set = no posts.'),
    ('discord_alerts', '', 'Station alerts', 'A message when the station needs a look (not listening, a missing RTL-SDR, hours of silence, a full disk, a hot {machine}, a failed backup) and when it is fine again. Never the text of an aircraft\'s message.'),
    ('watch_aircraft', '', 'Aircraft to look out for', 'A message when one of them is heard, separated by commas: a registration, flight number, type (A388), airline (Emirates), military, helicopter or business jet; SX-* = every one that begins so.'),
  ]),
  ('housekeeping', [
    ('aircraft_photos', '', 'Aircraft photos', 'A photo of the aircraft on a flight\'s page, from airport-data.com. The station sends it the aircraft\'s registration, and the visitor\'s browser loads the picture from there.'),
    ('page_analytics', '', 'Page analytics', 'Count the public pages\' views for Admin > Analytics, in the station\'s own database: no addresses kept, nothing sent anywhere.'),
    ('backup_dir', '', 'Backup folder', 'A mounted USB stick or network share for a nightly backup of the database and the settings (empty = none).'),
    ('backup_keep', '', 'Backups kept', 'The newest ones stay.'),
    ('update_check', '', 'Update check', 'Look for a newer Raspberry-AeroLink on GitHub once a day (it never updates by itself).'),
    ('log_level', '', 'Log level', 'How much the scripts write to the log.'),
  ]),
]

# settings that only matter when another one says so: (that setting, the values that switch it on;
# None = any value but off, false, 0 or empty). The page greys them out otherwise.
WHEN = {
  'web_port': ('enable_non_tls', None),
  'letsencrypt_email': ('tls_auto', None), 'duckdns_token': ('tls_auto', None), 'tls_public_port': ('tls_auto', None),
  'cloudflare_hostname': ('cloudflare_tunnel', ['named']), 'cloudflare_token': ('cloudflare_tunnel', ['named']),
  'discord_alerts': ('discord_webhook', None), 'watch_aircraft': ('discord_webhook', None), 'backup_keep': ('backup_dir', None),
  'admin_username': ('lock_admin_page', None), 'admin_password': ('lock_admin_page', None),
}

# readable names for the drop-downs' values (the value itself is saved)
CHOICES = {
  'lang_setting': {'en': 'English', 'de': 'Deutsch', 'fr': 'Français', 'it': 'Italiano', 'es': 'Español',
                   'gr': 'Ελληνικά', 'cn': '中文', 'hi': 'हिन्दी', 'ar': 'العربية'},
  'log_level': {'DEBUG': 'Debug (everything)', 'INFO': 'Info', 'WARN': 'Warnings', 'ERROR': 'Errors only'},
  'cloudflare_tunnel': {'off': 'Off', 'quick': 'Quick (random address)', 'named': 'Named (your hostname)'},
}

FORM = [(sec, [(k, fl, machine.fill(lb), machine.fill(hp)) for k, fl, lb, hp in items]) for sec, items in FORM]
META = {key: (flags, label, hint) for _, items in FORM for key, flags, label, hint in items}


def flag(key, f):
    return f in META[key][0]


def load_pending():
    return settings.load(PENDING)


def save_yaml(path, data, header):
    old = os.umask(0o077)
    try:
        with open(path, 'w') as f:
            f.write(header)
            yaml.safe_dump(data, f, default_flow_style=False, sort_keys=False, allow_unicode=True)
    finally:
        os.umask(old)


def show():
    with open(settings.SCHEMA) as f:
        props = json.load(f)['properties']
    data = settings.merged()
    pending = load_pending()

    def row_for(key, flags, label, hint):
        p = props.get(key, {})
        row = {'key': key, 'label': label, 'help': hint,
               'type': p['type'] if isinstance(p.get('type'), str) else 'string',
               'advanced': 'a' in flags, 'install': 'i' in flags, 'restart': 'r' in flags,
               'pending': key in pending}
        for k in ('enum', 'minimum', 'maximum', 'pattern'):
            if k in p:
                row[k] = p[k]
        if CHOICES.get(key):
            row['labels'] = CHOICES[key]
            if 'enum' not in row:
                row['enum'] = list(CHOICES[key])
        if key in WHEN:
            on, values = WHEN[key]
            row['when'] = {'key': on, 'values': values}
            if 's' in META[on][0]:          # a secret decides: the page can't see it, so say now
                row['when']['now'] = bool(data.get(on))
        if 's' in flags:
            row['secret'] = True
            row['set'] = bool(data.get(key))
        else:
            row['value'] = data.get(key)
            row['locked'] = 'l' in flags
        return row

    out = []
    for section, items in FORM:
        rows = []
        for key, flags, label, hint in items:
            rows.append(row_for(key, flags, label, hint))
        out.append({'id': section, 'settings': rows})
    print(json.dumps({'sections': out}, ensure_ascii=False))


def apply():
    try:
        changes = json.loads(sys.stdin.read(200000) or '{}')
    except ValueError:
        changes = None
    if not isinstance(changes, dict):
        print(json.dumps({'ok': False, 'errors': {'': 'bad request'}}))
        return 1
    errors, values = {}, {}
    for key, raw in changes.items():
        if key not in META or flag(key, 's') or flag(key, 'l'):
            errors[key] = 'can\'t be changed here'
            continue
        raw = '' if raw is None else str(raw)
        if any(ord(c) < 32 or ord(c) == 127 for c in raw):
            errors[key] = 'line breaks and control characters are not allowed'
            continue
        try:
            values[key] = settings.check_value(key, raw)
        except ValueError as e:
            errors[key] = str(e)
    if errors:
        print(json.dumps({'ok': False, 'errors': errors}, ensure_ascii=False))
        return 1

    data = settings.merged()
    changed = {k: v for k, v in values.items() if data.get(k) != v}
    pending = load_pending()
    if changed:
        # settings the install applies: the installed copies keep the old value meanwhile
        for key, value in changed.items():
            if flag(key, 'i'):
                if key not in pending:
                    pending[key] = data.get(key)
                elif pending[key] == value:
                    del pending[key]          # back to what is installed
        answers = settings.load(settings.LOCAL)
        answers.update(changed)
        settings.save_local(answers)
        settings.write_merged(MERGED)
        if pending:
            save_yaml(PENDING, pending, '# Installed values of settings changed on the web panel\'s settings page;\n'
                                        '# ./install_and_upgrade.sh applies the new ones and deletes this file.\n')
        elif os.path.exists(PENDING):
            os.remove(PENDING)
        live = settings.merged()
        live.update(pending)
        render_config.write_all(live)
    print(json.dumps({'ok': True, 'saved': sorted(changed),
                      'install': sorted(k for k in changed if flag(k, 'i')),
                      'pending': sorted(pending),
                      'restart': any(flag(k, 'r') for k in changed)},
                     ensure_ascii=False))
    return 0


if __name__ == '__main__':
    cmd = sys.argv[1] if len(sys.argv) > 1 else ''
    if cmd == 'show':
        show()
    elif cmd == 'apply':
        sys.exit(apply())
    else:
        sys.exit('Usage: settings_form.py show | apply < changes.json')

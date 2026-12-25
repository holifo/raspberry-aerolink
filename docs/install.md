# Installing

You need a Raspberry Pi 3, 4 or 5 or a 64-bit Debian PC with **Bookworm** or **Trixie**, an RTL-SDR, an antenna
for 137 MHz, and at least 1 GB free on the disk (3 GB is better).

```bash
cd ~ && git clone https://github.com/holifo/raspberry-aerolink && cd raspberry-aerolink && ./install_and_upgrade.sh
```

Run it as your normal user, not with sudo. The folder must be `~/raspberry-aerolink`.

It asks for the station's name and position, the RTL-SDR and its gain, a second RTL-SDR for classic ACARS if you
have one, the web panel's port and the admin password (at least 8 characters), a Discord webhook
for [alerts](discord.md) if you want them, and whether the panel should be reachable from the internet. Enter keeps the value shown. A first install takes about 15 minutes, most of it
building the decoders; an upgrade takes a few. Everything it prints is also in `~/raspberry-aerolink/install.log`.

Then open the address it prints: [the web panel](webpanel.md).

| Option | What it does |
|---|---|
| `-y` | Asks nothing. A first install then has no admin password, so nobody can sign in until you run it without `-y`. |
| `--no-reboot` | Never reboots. A first install may need one reboot to free the RTL-SDR from the TV driver. |

## Updating

```bash
station-update            # every Raspberry project on this computer
station-update --check    # only say what is new
station-update aerolink   # only this one
station-update --force    # install again even when nothing is new
```

It pulls and installs what is new, one project after the other, and waits for a pass that is being
recorded. If one fails, the others go on, and the next run tries it again. It never reboots.

The station looks for a newer version once a day and says so at the bottom of the web panel and on its About
page. It never updates by itself; `update_check` switches the look off.

## What goes where

| | |
|---|---|
| Program, database, settings | `~/raspberry-aerolink` (`db/panel.db`, `config/settings.local.yml`) |
| Decoders | `/opt/aerolink` (another dumpvdl2 or acarsdec on the computer is not touched) |
| Raw messages, one file a day | `/srv/aerolink/raw` |
| Live spectrum, only in memory | `/run/aerolink` |
| Web panel | `/var/www/aerolink`, nginx site `aerolink` |
| Log | `/var/log/raspberry-aerolink/output.log` |
| Service | `al1-listen` (`systemctl status al1-listen`) |

On a computer where another project's web panel has port 80, the install suggests the next free one (8080,
8081, …).

## Removing it

```bash
~/raspberry-aerolink/scripts/uninstall.sh
```

It asks whether to delete your data; otherwise it saves the database and the raw messages in your home
folder first. Raspberry-SatWX and Raspberry-Downlink stay as they are, with nginx, PHP and the RTL-SDR driver they
use. Without them on the computer, it asks whether to remove those too.

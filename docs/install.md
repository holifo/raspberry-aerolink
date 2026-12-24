# Installing

```bash
cd ~ && git clone https://github.com/holifo/raspberry-aerolink && cd raspberry-aerolink && ./install_and_upgrade.sh
```

Run it as your normal user, not with sudo. The folder must be `~/raspberry-aerolink`.

| Option | What it does |
|---|---|
| `-y` | Asks nothing. A first install then has no admin password, so nobody can sign in until you run it without `-y`. |
| `--no-reboot` | Never reboots. A first install may need one reboot to free the RTL-SDR from the TV driver. |

## Updating

```bash
station-update            # every Raspberry project on this computer
station-update --check    # only say what is new
station-update aerolink   # only this one
```

It pulls and installs what is new, one project after the other, and waits for a pass that is being
recorded. If one fails, the others go on, and the next run tries it again. It never reboots.

## What goes where

| | |
|---|---|
| Program, database, settings | `~/raspberry-aerolink` (`db/panel.db`, `config/settings.local.yml`) |
| Decoders | `/opt/aerolink` (another dumpvdl2 or acarsdec on the Pi is not touched) |
| Raw messages, one file a day | `/srv/aerolink/raw` |
| Web panel | `/var/www/aerolink`, nginx site `aerolink` |
| Log | `/var/log/raspberry-aerolink/output.log` |
| Service | `al1-listen` (`systemctl status al1-listen`) |

On a Pi where another project's web panel has port 80, the install suggests the next free one (8080,
8081, …).

## Removing it

```bash
~/raspberry-aerolink/scripts/uninstall.sh
```

It asks whether to delete your data; otherwise it saves the database and the raw messages in your home
folder first. Raspberry-SatWX and Raspberry-Downlink stay as they are.

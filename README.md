<p align="center"><picture>
  <source media="(prefers-color-scheme: dark)" srcset="assets/raspberry-aerolink-dark.svg">
  <img src="assets/raspberry-aerolink-light.svg" alt="Raspberry-AeroLink" width="520">
</picture></p>

> **First version, 24 December 2026.** Checked with recorded and made-up messages, not yet for long on a
> real station. Tell us how it goes in the [issues](https://github.com/holifo/raspberry-aerolink/issues).

Airliners send short data messages to the ground near 137 MHz (VDL Mode 2). Raspberry-AeroLink
receives them on a Raspberry Pi with an RTL-SDR and shows, in your browser, which flights it heard,
what they sent and where they were.

It can use the receiver and antenna of [Raspberry-SatWX](https://github.com/holifo/raspberry-satwx)
or [Raspberry-Downlink](https://github.com/holifo/raspberry-downlink) between satellite passes, or run
alone. With a second RTL-SDR it receives classic ACARS near 131 MHz too.

```mermaid
flowchart LR
  A[137 MHz antenna] --> D[RTL-SDR]
  D -->|between passes| L[Raspberry-AeroLink]
  D -->|during a pass| S[Raspberry-SatWX]
  S -. pass times .-> L
  L --> W[Web panel]
```

<p align="center"><img src="docs/assets/screenshots/flights.jpg" alt="The Flights page" width="49%"> <img src="docs/assets/screenshots/live.jpg" alt="The Live page" width="49%"><br>
<img src="docs/assets/screenshots/messages.jpg" alt="The Messages page" width="49%"> <img src="docs/assets/screenshots/statistics.jpg" alt="The Statistics page" width="49%"><br>
<sub>All with sample data.</sub></p>

## What you get

- **Flights:** number, registration, type, operator, when it was last heard and how strongly, with a
  silhouette of the aircraft. Sort by any column, filter by day, kind of aircraft or operator, or download
  the list as CSV.
- **Messages:** airline messages (ACARS), controller messages (CPDLC), position reports and log-ons, each
  with a sentence in plain words and the original under it.
  Only the admin sees them unless you decide otherwise.
- **Live:** the signal on every channel and the messages as they arrive.
- **Map**, always dark: aircraft pointing the way they fly, exact positions as dots, and the rough ones aircraft send at log-on as 11 km circles.
- **Statistics:** messages per hour and channel, operators, the farthest aircraft, listening time.
- Nine languages, light and dark mode, HTTPS or a Cloudflare Tunnel set up by the install.

Not every aircraft uses VDL Mode 2 and few messages carry a position, so this isn't a full picture of
the sky. Don't use it for navigation.

## What you need

- A Raspberry Pi 3, 4 or 5 (or a 64-bit PC) with Raspberry Pi OS / Debian Bookworm or Trixie
- An RTL-SDR and an antenna for 137 MHz with a clear view: a QFH, V-dipole or turnstile for weather
  satellites works well
- For classic ACARS as well: a second RTL-SDR, with its own antenna or a splitter

## Install

```bash
cd ~ && git clone https://github.com/holifo/raspberry-aerolink && cd raspberry-aerolink && ./install_and_upgrade.sh
```

It asks a few questions, builds the decoders (about ten minutes on a Pi 4) and starts listening. Update
with `station-update`: one command for every Raspberry project on the computer.

## The sibling projects

| Project | Receives |
|---|---|
| [Raspberry-SatWX](https://github.com/holifo/raspberry-satwx) | Weather satellites: Meteor-M pictures, and a geostationary satellite on a dish |
| [Raspberry-Downlink](https://github.com/holifo/raspberry-downlink) | The ISS and other amateur satellites: SSTV, APRS, voice, pictures sent as data |
| **Raspberry-AeroLink** | Aircraft data messages |

Any of them runs alone or beside the others on one computer.

## More

[Installing](docs/install.md) · [Settings](docs/settings.md) · [Sharing the receiver](docs/sharing.md) ·
[Messages and privacy](docs/messages.md) · [Troubleshooting](docs/troubleshooting.md) ·
[Changelog](CHANGELOG.md)

## Rules

In many countries you may listen to these frequencies but not pass on or publish messages that aren't
meant for you. Check the rules where you live before you turn on `messages_public`.

## Credits

- [dumpvdl2](https://github.com/szpajder/dumpvdl2) and [libacars](https://github.com/szpajder/libacars)
  by Tomasz Lemiech, and [acarsdec](https://github.com/f00b4r0/acarsdec) by Thierry Leconte and Thibaut
  Varène, decode everything this project shows
- [tar1090-db](https://github.com/wiedehopf/tar1090-db) for the aircraft details,
  [OpenStreetMap](https://www.openstreetmap.org/copyright) and [Leaflet](https://leafletjs.com) for the map
- Raspberry-AeroLink by holifo (SV5QNF); its installer and web panel come from Raspberry-SatWX, which
  is based on [raspberry-noaa-v2](https://github.com/jekhokie/raspberry-noaa-v2)

GPL-3.0, see [LICENSE](LICENSE).

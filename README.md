<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/raspberry-aerolink-dark.svg">
    <img src="assets/raspberry-aerolink-light.svg" alt="Raspberry-AeroLink" width="560">
  </picture>
</p>

<h1 align="center">Raspberry-AeroLink</h1>

<p align="center">
  <b>Turn a Raspberry Pi and an RTL-SDR into a receiver for aircraft data messages.</b><br>
  VDL Mode 2 near 137 MHz, and classic ACARS near 131 MHz with a second RTL-SDR.<br>
  Free and open source. Raspberry Pi OS Bookworm or Trixie, 64-bit.
</p>

<p align="center">
  ⭐ <b>Do you like Raspberry-AeroLink?</b> <a href="https://github.com/holifo/raspberry-aerolink">Give it a star</a>: it costs nothing and helps other people find it.
</p>

<p align="center">
  <a href="https://github.com/holifo/raspberry-aerolink/releases/latest"><img src="https://img.shields.io/github/v/release/holifo/raspberry-aerolink?label=release&color=2f80ed" alt="Latest release"></a>
  <a href="https://github.com/holifo/raspberry-aerolink/actions/workflows/checks.yml"><img src="https://img.shields.io/github/actions/workflow/status/holifo/raspberry-aerolink/checks.yml?branch=main&label=checks" alt="Checks"></a>
  <a href="LICENSE"><img src="https://img.shields.io/github/license/holifo/raspberry-aerolink?color=5fd38a" alt="Licence GPL-3.0"></a>
  <img src="https://img.shields.io/badge/Raspberry%20Pi%20OS-Bookworm%20%7C%20Trixie-c51a4a?logo=raspberrypi&logoColor=white" alt="Raspberry Pi OS Bookworm or Trixie">
  <img src="https://img.shields.io/badge/decoders-dumpvdl2%20%7C%20acarsdec-f2b33d" alt="dumpvdl2 and acarsdec">
  <img src="https://img.shields.io/badge/web%20panel-9%20languages-7c5cd6" alt="9 languages">
  <a href="https://github.com/holifo/raspberry-aerolink/stargazers"><img src="https://img.shields.io/github/stars/holifo/raspberry-aerolink?style=flat&color=f472b6" alt="Stars"></a>
  <img src="https://img.shields.io/github/last-commit/holifo/raspberry-aerolink?color=4fd1c5" alt="Last commit">
</p>

<p align="center">
  <a href="#install"><b>Install</b></a>&nbsp;·&nbsp;
  <a href="docs/webpanel.md"><b>Web panel</b></a>&nbsp;·&nbsp;
  <a href="docs/settings.md"><b>Settings</b></a>&nbsp;·&nbsp;
  <a href="docs/messages.md"><b>Messages and privacy</b></a>&nbsp;·&nbsp;
  <a href="docs/troubleshooting.md"><b>Troubleshooting</b></a>&nbsp;·&nbsp;
  <a href="docs/sharing.md"><b>With SatWX and Downlink</b></a>&nbsp;·&nbsp;
  <a href="CHANGELOG.md"><b>Changelog</b></a>&nbsp;·&nbsp;
  <a href="https://github.com/holifo/raspberry-aerolink/issues"><b>Issues</b></a>
</p>

<p align="center">
  <a href="docs/assets/screenshots/flights.jpg"><img src="docs/assets/screenshots/flights.jpg" alt="The Flights page of the web panel" width="720"></a><br>
  <sub>The Flights page: who was heard, with a silhouette of each aircraft.</sub>
</p>

---

<div align="center">
<table>
  <tr>
    <td align="center" width="33%"><a href="docs/assets/screenshots/live.jpg"><img src="docs/assets/screenshots/live.jpg" width="300" alt="Live"></a><br><sub><b>Live</b>: the spectrum and waterfall as they are now</sub></td>
    <td align="center" width="33%"><a href="docs/assets/screenshots/messages.jpg"><img src="docs/assets/screenshots/messages.jpg" width="300" alt="Messages"></a><br><sub><b>Messages</b>: in plain words, with the original under each</sub></td>
    <td align="center" width="33%"><a href="docs/assets/screenshots/flight.jpg"><img src="docs/assets/screenshots/flight.jpg" width="300" alt="A flight"></a><br><sub><b>A flight</b>: the aircraft, its track, signal and messages</sub></td>
  </tr>
  <tr>
    <td align="center" width="33%"><a href="docs/assets/screenshots/statistics.jpg"><img src="docs/assets/screenshots/statistics.jpg" width="300" alt="Statistics"></a><br><sub><b>Statistics</b>: everything since the first day, as graphs to present</sub></td>
    <td align="center" width="33%"><a href="docs/assets/screenshots/settings.jpg"><img src="docs/assets/screenshots/settings.jpg" width="300" alt="Settings"></a><br><sub><b>Settings</b>: every setting in the browser, behind a sign-in</sub></td>
    <td align="center" width="33%"><a href="docs/assets/screenshots/phone.jpg"><img src="docs/assets/screenshots/phone.jpg" width="300" alt="On a phone"></a><br><sub><b>On a phone</b>: every page fits</sub></td>
  </tr>
  <tr>
    <td align="center" colspan="3"><a href="docs/assets/screenshots/themes.jpg"><img src="docs/assets/screenshots/themes.jpg" width="900" alt="The five themes"></a><br><sub><b>Themes</b>: Solarized Light, Nord, Dracula, Gruvbox and Neon for OLED screens, beside light and dark</sub></td>
  </tr>
</table>
<sub>Screenshots use sample flights and messages. Click one to enlarge.</sub>
</div>

## Contents

- [What it receives](#what-it-receives) · [What is new](#what-is-new) · [Install](#install) · [With the satellite projects](#with-the-satellite-projects) · [Quick start](#quick-start)
- [Features](#features) · [Update](#update) · [Files and paths](#files-and-paths) · [Documentation](#documentation) · [Licence](#licence) · [Credits](#credits)

## What it receives

Airliners send short data messages to the ground all day. Raspberry-AeroLink receives them with an
RTL-SDR and shows in your browser which flights it heard, what they sent and where they were.

| Kind | Where | What you get |
|---|:---:|---|
| **VDL Mode 2** | 136.675-136.975 MHz | Airline messages (ACARS), controller messages (CPDLC), position reports (ADS-C) and log-ons with a rough position |
| **Classic ACARS** *(second RTL-SDR)* | around 131 MHz | Airline messages; they join the same flights |

It is the third of the Raspberry projects, beside **[Raspberry-SatWX](https://github.com/holifo/raspberry-satwx)**
for the weather satellites and **[Raspberry-Downlink](https://github.com/holifo/raspberry-downlink)** for the
amateur satellites. It can use their RTL-SDR and antenna between passes, or run alone.

```mermaid
flowchart LR
  A[137 MHz antenna] --> D[RTL-SDR]
  D -->|between passes| L[Raspberry-AeroLink]
  D -->|during a pass| S[Raspberry-SatWX or Raspberry-Downlink]
  S -. pass times .-> L
  L --> W[Web panel]
```

Not every aircraft uses VDL Mode 2 and few messages carry a position, so this isn't a full picture of
the sky. Don't use it for navigation.

> [!IMPORTANT]
> In many countries you may listen to these frequencies but not pass on or publish messages that aren't
> meant for you. Only the admin sees the messages' text unless you turn on `messages_public`: check the
> rules where you live first.

> [!WARNING]
> **Use at your own risk.** This is a hobby project, much of it written with the help of AI. It is new:
> checked with recorded and made-up messages, not yet for long on a real station. Don't expose the web
> panel to the internet without HTTPS and a strong admin password.

## What is new

<details open>
<summary><b>1.12: the station at a glance</b></summary>

- The top of Admin says in one line whether all is well, with the receiver, the last signal, the disk and the last hour's messages.
- What needs attention is listed below it, with a link to where it can be looked into.

</details>

<details>
<summary><b>1.11: five colour themes</b></summary>

- Solarized Light, Nord, Dracula, Gruvbox, and Neon on true black for OLED screens, in the palette menu at the top right.
- Every page fits small phones and tablets in all nine languages, and small texts are easier to read.

</details>

<details>
<summary><b>1.10: aircraft to look out for</b></summary>

- A Discord message when a registration, type, airline or military aircraft of your choice is heard.
- More aircraft on the map, from the positions in the airlines' own messages.
- The pages need no other site for their looks any more.

</details>

<details>
<summary><b>1.9: messages decoded deeper</b></summary>

- Controllers' instructions in plain words: headings, speeds, crossing points, conditions and reasons.
- Flight plans with their waypoints, winds by level, clearances, ATIS, load sheets and Airbus fault reports, each with its values.
- Speed, wind and next point from position reports, and packed messages (MIAM) opened.

</details>

<details>
<summary><b>1.7 and 1.8: everything since the first day</b></summary>

- The install works where sudo asks for a password, as on a Debian PC (1.7.1).
- One page with all the station has heard since the start: totals, 11 graphs and records.
- Show the graphs on the whole screen as a presentation, or save each as a picture for a slide.
- A list of every aircraft ever heard, also as a CSV file.
- Filters by days, operator, kind and type of aircraft, and destination, for all of it.

</details>

<details>
<summary><b>1.6: airlines and destinations by name</b></summary>

- The airline of a flight, from its flight number: in the list, the filter, the search and the statistics.
- Destinations by name, a search by city, and the most common destinations in Statistics.
- Silhouettes of 677 aircraft types, fighters and helicopters included.
- The aircraft database is updated every week.

</details>

<details>
<summary><b>1.4 and 1.5: photos, FlightAware and more silhouettes</b></summary>

- A flight's page shows a photo of the aircraft, with its photographer, and links to FlightAware.
- Silhouettes of many more aircraft types, fighters included.

</details>

<details>
<summary><b>1.3: a phone app, more statistics, alerts and backups</b></summary>

- Install the web panel on your phone's home screen, with notifications if you want them.
- Statistics over 7, 30, 90 or 365 days, with aircraft types, regular visitors and records.
- For the admin: a live log with the computer's state, page views, and countries on the Security page.
- Alerts to Discord when the station needs a look, and a nightly backup to a USB stick.

</details>

<details>
<summary><b>1.2: the station checks itself</b></summary>

- The Live page tells the admin when the gain is too high or too low, measured in the samples, and when
  nothing has been heard for two hours of listening.
- A coverage plot: the farthest aircraft heard in each direction.
- Aircraft the station had never heard before are marked in the flights list.
- Searching stays fast with years of flights.

</details>

<details>
<summary><b>1.1: a live spectrum</b></summary>

- A moving spectrum and waterfall of the whole band on the Live page, for VDL2 and for ACARS, with your
  channels marked.

</details>

<details>
<summary><b>1.0: the first version</b></summary>

- VDL Mode 2 and classic ACARS at the same time, sharing the receiver with the satellite projects.
- Flights with silhouettes of 235 aircraft types, sorting, filters and CSV; messages in plain words; the
  signal on every channel; a map and statistics.
- `station-update`: one command updates every Raspberry project on the computer.

</details>

## Install

| What | You need | How |
|---|---|---|
| **Computer** | Raspberry Pi 3, 4 or 5, or a 64-bit Debian PC | Raspberry Pi OS / Debian **Bookworm** or **Trixie**, 64-bit |
| **Receiver** | An RTL-SDR | The install builds the RTL-SDR Blog driver |
| **Antenna** | One for 137 MHz with a clear view | A QFH, V-dipole or turnstile for weather satellites works well |
| **Classic ACARS** *(optional)* | A second RTL-SDR | With its own antenna or a splitter |

```bash
sudo apt install git -y
cd ~ && git clone https://github.com/holifo/raspberry-aerolink raspberry-aerolink
cd raspberry-aerolink
./install_and_upgrade.sh
```

> [!IMPORTANT]
> The folder must be `~/raspberry-aerolink`.

It asks a few questions, builds the decoders (about ten minutes on a Pi 4), starts listening and prints
the web panel's address. Your answers are saved in `config/settings.local.yml` (not in git), which overrides
`config/settings.yml`. More in [installing](docs/install.md).

## With the satellite projects

| Project | Receives |
|---|---|
| [Raspberry-SatWX](https://github.com/holifo/raspberry-satwx) | Weather satellites: Meteor-M pictures, and a geostationary satellite on a dish |
| [Raspberry-Downlink](https://github.com/holifo/raspberry-downlink) | The ISS and other amateur satellites: SSTV, APRS, voice, pictures sent as data |
| **Raspberry-AeroLink** | Aircraft data messages |

Any of them runs alone or beside the others on one computer, each with its own folder, settings and web
panel. When AeroLink uses an RTL-SDR that a satellite pass needs, it lets go of it two minutes before and
starts again after it; a pass on another RTL-SDR doesn't stop it. Use
Raspberry-SatWX 1.9.0 and Raspberry-Downlink 1.13.0 or newer beside it. See
[sharing the receiver](docs/sharing.md).

## Quick start

1. Install as above and open the address the install prints.
2. **Live** shows at once whether signals arrive; near a busy airport or airway that takes seconds.
3. **Flights** fills up as aircraft are heard. Open one for its track, signal and messages.
4. Sign in to read the **Messages**. Settings are at `/admin/settings`.

> [!TIP]
> Nothing arrives? Try the gain first: aim for the most dB above the noise on the **Live** page, then see
> [troubleshooting](docs/troubleshooting.md). Signed in, that page says when the gain is too high or too low.

## Features

**Listening**
- dumpvdl2 on up to eight VDL2 channels, and acarsdec on up to eight ACARS channels with a second RTL-SDR, day and night.
- Steps aside for the satellite passes of Raspberry-SatWX and Raspberry-Downlink by itself.
- Restarts a decoder that stops, and says on every page whether it is listening, paused or has a fault.

**The web panel** (nine languages: English, Deutsch, Français, Italiano, Español, Ελληνικά, 中文, हिन्दी, العربية; light, dark or one of [five themes](docs/webpanel.md))
- **Flights:** number, registration, type, airline, destination, signal and a silhouette of the aircraft. Sort by any column, filter by day, kind of aircraft, operator or position, download as CSV. Aircraft heard for the first time are marked.
- **A flight:** its details, a photo, a link to FlightAware, its track, signal, messages and the same aircraft's other flights.
- **Live:** a moving spectrum and waterfall of the band, the signal on every channel, the newest messages as they arrive, and a check of the gain and the antenna.
- **Messages:** each with a sentence in plain words and the original under it. Formats only the airline can read are shown as they are.
- **Map:** aircraft pointing the way they fly, exact positions as dots, rough ones as 11 km circles.
- **Statistics:** over 7, 30, 90 or 365 days: flights and messages per day, hours, channels, airlines, destinations, aircraft types, records, the coverage in each direction, listening time. **Since the start** has it all from the first day, with graphs to present or save as pictures, and every aircraft heard.
- **[Phone app](docs/webpanel.md#phone-app):** on the home screen, readable without a connection, with notifications while it is open.

**The Admin panel** (`/admin/settings`, behind a sign-in)
- **Settings:** every station setting, in sections. **Security:** wrong sign-ins and banned addresses, with their countries.
- **Live log:** the log as it is written, and the computer's state. **Analytics:** page views, without keeping addresses.

**Looking after itself**
- Old messages are deleted after 30 days (you choose); flights, positions and statistics stay.
- [Alerts](docs/discord.md) on the Live log page and in Discord when something needs a look.
- A nightly [backup](docs/backups.md) to a USB stick or network share, and a script to restore it.
- A daily update check and a weekly update of the aircraft list.
- Free HTTPS with a Let's Encrypt certificate through DuckDNS, or a Cloudflare Tunnel.

## Update

One command updates every Raspberry project on the computer (Raspberry-Downlink, Raspberry-SatWX,
Raspberry-AeroLink):

```bash
station-update
```

It installs only what is new, waits for a pass that is being recorded and never reboots;
`station-update --check` only says what is new. By hand:

```bash
cd ~/raspberry-aerolink && git pull && ./install_and_upgrade.sh
```

## Files and paths

| What | Where |
|---|---|
| Code, database, settings | `~/raspberry-aerolink` (`config/settings.yml`, your answers in `config/settings.local.yml`, `db/panel.db`) |
| Shell settings made by the install | `~/.raspberry-aerolink.conf` |
| Log | `/var/log/raspberry-aerolink/output.log` |
| Raw messages | `/srv/aerolink/raw`, readable only by your user |
| Decoders | `/opt/aerolink` |
| Web panel | `/var/www/aerolink` |

## Documentation

| Topic | Pages |
|---|---|
| **Start here** | [installing](docs/install.md) · [troubleshooting](docs/troubleshooting.md) · [changelog](CHANGELOG.md) |
| **Station** | [the web panel](docs/webpanel.md) · [settings](docs/settings.md) · [sharing the receiver](docs/sharing.md) · [backups](docs/backups.md) · [alerts to Discord](docs/discord.md) |
| **Messages** | [messages and privacy](docs/messages.md) |

## Licence

GPL-3.0. See [LICENSE](LICENSE).

## Credits

* **holifo (SV5QNF)**: Raspberry-AeroLink. Its installer and web panel come from Raspberry-SatWX, which is
  based on [raspberry-noaa-v2](https://github.com/jekhokie/raspberry-noaa-v2). Much of the code,
  documentation and translations was written with the help of AI ([Claude](https://www.anthropic.com/claude)
  by Anthropic), to holifo's instructions.

<details>
<summary><b>Software and data it uses</b></summary>

* **[dumpvdl2](https://github.com/szpajder/dumpvdl2)** and **[libacars](https://github.com/szpajder/libacars)** by
  Tomasz Lemiech, and **[acarsdec](https://github.com/f00b4r0/acarsdec)** by Thierry Leconte and Thibaut Varène:
  they decode everything this project shows.
* **[RTL-SDR Blog drivers](https://github.com/rtlsdrblog/rtl-sdr-blog)**: the RTL-SDR driver the install builds.
* **[tar1090-db](https://github.com/wiedehopf/tar1090-db)**: the aircraft details.
* **[OpenTravelData](https://github.com/opentraveldata/opentraveldata)** ([CC BY 4.0](https://creativecommons.org/licenses/by/4.0/),
  shortened, with some home countries added): the airlines. **[OurAirports](https://ourairports.com/data/)** (public domain): the airports.
* **[OpenStreetMap](https://www.openstreetmap.org/copyright)** and **[Leaflet](https://leafletjs.com)**: the map.
* **[flag-icons](https://github.com/lipis/flag-icons)** (MIT): the flags in the language menu.

</details>

---

<p align="center"><sub>Questions and bug reports: <a href="https://github.com/holifo/raspberry-aerolink/issues">GitHub Issues</a>. 73 de holifo.</sub></p>

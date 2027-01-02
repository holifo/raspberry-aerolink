# Changelog

All notable changes to Raspberry-AeroLink. Releases are `## Raspberry-AeroLink vX (date)`.

## Raspberry-AeroLink v1.12.0 (2027-01-02)

### Added
- **The station's state at the top of Admin**: one line in green, orange or red, and four tiles: the receiver, the last
  signal with its 30-day average, the disk and the messages in the last hour. Below them is what needs attention, each with a link
  to where it can be looked into. A pause for a satellite pass is not a problem. Raspberry-SatWX has the same strip.

## Raspberry-AeroLink v1.11.0 (2027-01-01)

### Added
- **Five colour themes**, in the palette menu at the top right: Solarized Light, Nord, Dracula, Gruvbox, and Neon for OLED
  screens (true black with cyan, magenta and green light). "As the device", Light and Dark are there as before. Each browser
  keeps its own choice, and the graphs, the map and the saved pictures follow it. Raspberry-SatWX and Raspberry-Downlink
  have the same themes.

### Fixed
- On a tablet the lists of flights and of aircraft were wider than the screen; on a small phone the flights, the
  receiver's state on Live and the install command in the settings ran off the edge. In the longer languages so did the
  Admin menu and the table of wrong sign-ins.
- The "Sign in" button on Live and on a flight's page could not be read in dark mode: its text had the button's own colour.
- Small grey texts are darker, so that every text stands out enough from what is behind it, in every theme.
- On a phone the settings show all six sections; three were hidden beyond the edge.
- In Arabic the menu's last icon was cut, airline names lost their beginning, and some titles were joined to the text beside them.
- While the station was paused, the spectrum turned pale grey in the light look.
- Ten airports had their city twice, such as "Istanbul İstanbul Atatürk".

## Raspberry-AeroLink v1.10.0 (2027-01-01)

### Added
- **Aircraft to look out for.** Name registrations, flight numbers, types, airlines, `military` or `helicopter` in Admin >
  Settings > Discord (`watch_aircraft`), and a message comes to Discord within about two minutes of hearing one.
- **More positions on the map.** Aircraft that say where they are in their airline's own messages are on it too, when the
  text itself gives north and east and isn't older than ten minutes. For messages received from now on.

### Changed
- **The station serves every file of its pages itself**: the layout, icons, map and chart libraries came from three other
  sites, and without them the pages looked broken. Only the map's pictures and the aircraft photos still come from elsewhere.

## Raspberry-AeroLink v1.9.1 (2027-01-01)

### Fixed
- A flight could lose its destination when the aircraft then sent an empty one (`....`); the CSV file showed those dots.
- A damaged message that the database refuses no longer stops the listening service.
- Nine airlines were missing: Southwind, Heston, Fly Lili, HelloJets, Leav Aviation, Mavi Gök, CMA CGM Air Cargo,
  DHL Air UK and AlMasria. Flights already in the list get their names too.

### Changed
- The listening service gives way more to a satellite pass that is being recorded on another RTL-SDR.
- The settings page of the docs says what each channel costs in processor time.

## Raspberry-AeroLink v1.9.0 (2026-12-31)

### Added
- **Messages are decoded much deeper**, in all nine languages, with the values under the sentence:
  - controllers and pilots (CPDLC): over 100 kinds of instruction, request and report, such as headings, speeds, crossing a
    point at a level, conditions ("at this point, climb to …"), offsets and reasons;
  - flight computers: the flight plan with its waypoints, runways and arrival route, winds by level, destination, runway and
    arrival time, and the temperature and wind in position reports;
  - Airbus fault reports and warnings in the aircraft's own words, with their time;
  - departure and oceanic clearances, ATIS (letter, runways, wind, pressure) and load sheets (passengers, weights, fuel);
  - which radio link an aircraft uses, and positions and times in several airlines' own formats.
- **Position reports to controllers (ADS-C)** keep speed, track, Mach, wind, temperature and the next point.
- **Packed messages (MIAM)** are stored opened, as the readable text that was inside.

Messages already stored gain from this too, except the last two, which need the message to be received again.

### Fixed
- An ADS-C report that arrived broken no longer gives a position.

## Raspberry-AeroLink v1.8.0 (2026-12-31)

### Added
- **Filters on Statistics > Since the start:** from and to a day, the operator, the kind and type of aircraft, and the
  destination, alone or together. Every number, graph, slide and saved picture follows them, and the slides say which are set.
- The same filters on **Every aircraft heard** and its CSV file.

## Raspberry-AeroLink v1.7.1 (2026-12-31)

### Fixed
- **The install where sudo asks for a password.** It stopped at Ansible with *sudo: a password is
  required* (Debian on a PC or in WSL; Raspberry Pi OS usually doesn't ask). It now asks for the password once, at the
  start, and hands it to Ansible without writing it anywhere. Where sudo needs no password nothing changes.

## Raspberry-AeroLink v1.7.0 (2026-12-31)

### Added
- **Statistics > Since the start:** everything the station has heard since its first day, on one page. How many flights,
  messages, aircraft, airlines, types and destinations; 11 graphs, such as flights over time, the busiest hours of the week,
  airlines, aircraft types and coverage; and the records.
- **Present** shows the graphs one by one on the whole screen. Every graph can be saved as a 1920 x 1080
  picture, light or dark, for a slide.
- **Every aircraft heard:** a list of all of them with type, operator, flights and messages, a search and a CSV file.

### Fixed
- An aircraft that sends two flight numbers in turn no longer gets a new flight at each change. The flights already
  stored stay as they are; the statistics count such parts as one flight.
- In Arabic, the logo at the foot of the page was cut off.

## Raspberry-AeroLink v1.6.1 (2026-12-31)

### Added
- **Silhouettes of 216 more aircraft types**, 677 in all: light aircraft, business jets, older airliners, helicopters
  and trainers. The Piaggio Avanti, the Cirrus Vision, the Skymaster, the Chinook and the Osprey have their own shape.
- Nine aircraft that had no type now have one.

### Changed
- The aircraft database is updated every week instead of every month, so new aircraft get their type sooner.

### Fixed
- On a phone, the names of channels close together no longer overlap above the spectrum.

## Raspberry-AeroLink v1.6.0 (2026-12-27)

### Added
- **The airline of a flight**, from its flight number: in the list, on its page, in the filter, the search, the CSV
  and the statistics. Before, most flights had no operator, because the aircraft database rarely has one outside the
  United States. A code used by someone else, such as a business jet, gets no name.
- **Destinations by name:** a column in the list on wide screens, a search by city, and the most common destinations
  in Statistics. More than 5,500 airports are known instead of about 150.

### Changed
- Statistics count a flight for its airline, not for the owner of the aircraft.

## Raspberry-AeroLink v1.5.1 (2026-12-25)

### Changed
- **A new logo**, the same left and right: the aircraft flies straight above the station and its waves. The app's
  icon, the browser tab's and the README's are made from it, and it stands in the menu on wide screens.
- A chart's highest value stands above the bars instead of behind them.
- In dark mode, flights and filter buttons are in the text's colour; blue is for links and what is selected.
- The flights filters fit on one line on a small computer screen, and Settings uses the panel's blue.

## Raspberry-AeroLink v1.5.0 (2026-12-25)

### Added
- **Fighters and other military jets** have silhouettes, each with its own wing: swept, delta, delta with canards,
  straight or long. "Military jet" is a kind in the flights filter. 461 types are drawn now.
- An aircraft whose type is unknown or not drawn shows a **dashed outline** that says so, instead of nothing.

## Raspberry-AeroLink v1.4.0 (2026-12-25)

### Added
- **A photo of the aircraft** on a flight's page, from airport-data.com, with the photographer's name and a link
  to the photo's page. `aircraft_photos` in Admin > Settings switches it off.
- **FlightAware:** a link on a flight's page opens the same aircraft there.
- **Silhouettes** of 394 aircraft types instead of 235: the RC-135, P-8, business jets, turboprops, light
  aircraft, helicopters and more.

### Changed
- An aircraft whose address isn't in the aircraft database gets its type, operator and silhouette from the
  registration it sent.

## Raspberry-AeroLink v1.3.0 (2026-12-24)

What Raspberry-SatWX and Raspberry-Downlink have and AeroLink lacked.

### Added
- **Phone app:** install the web panel on your home screen (About > Phone app). It opens full-screen and shows
  the last copy of Flights, Statistics and About when the station can't be reached. Notifications, if you want
  them, for an aircraft heard for the first time and for the station stopping or coming back.
- **Statistics over 7, 30, 90 or 365 days:** flights and messages per day, messages by time of day, aircraft
  types, the aircraft heard on most flights, and records.
- **Admin > Analytics:** the public pages' views by day, page, country and device, without keeping addresses.
- **Admin > Live log:** the log as it is written, and the computer's processor, temperature, memory and disk.
- **Alerts:** the station checks itself every ten minutes. Problems show on Live log and, with a webhook, in
  Discord ([docs/discord.md](docs/discord.md)).
- **Nightly backup** to a USB stick or network share, and restoring it ([docs/backups.md](docs/backups.md)).
- **Security** shows the country of each address.
- A link to the web panel shows its name and picture in chats.

### Changed
- Between a phone's and a computer's width the menu shows only its icons, so nothing is cut off in any language.

## Raspberry-AeroLink v1.2.0 (2026-12-24)

### Added
- **Reception check** on the Live page, for the admin: it measures the samples and says when the gain is
  too high (they are cut off) or too low, and when nothing has been heard for two hours of listening, which
  points to the antenna or its cable. That is also written to the log.
- **Coverage:** the farthest aircraft heard in each direction in the last 30 days, on the Statistics page.
- **First time heard:** aircraft the station had never heard before are marked in the flights list, with a
  filter and today's number in the statistics. It starts after the station's first week.

### Changed
- **Searching the flights stays fast** with years of data: 25 times faster in a test with 300,000 flights.
  A search or an earlier day refreshes once a minute instead of every ten seconds.
- Positions more than 800 km away no longer count as the farthest: no aircraft is heard directly from there.

### Fixed
- Signing in from the Live page leads back to it.
- The hours under the messages chart no longer overlap on a phone.

## Raspberry-AeroLink v1.1.0 (2026-12-24)

### Added
- **A live spectrum and waterfall** on the Live page, for VDL2 and for ACARS: the whole band as it is
  now, the highest of the last minute, and the last minute below it, with your channels marked. Move
  over it to read the frequency and level. The dongle is shared with the satellite projects exactly as before.
  It costs a few percent of one processor core; `live_spectrum` in Admin > Settings switches it off.

## Raspberry-AeroLink v1.0.0 (2026-12-24)

The first version, checked with recorded and made-up messages but not yet for long on a real station.

- **Listens to VDL Mode 2** with dumpvdl2 on up to eight channels around 136.8 MHz, day and night.
- **Classic ACARS** around 131 MHz with acarsdec, at the same time, when there is a second RTL-SDR.
- **Live page:** the signal and noise on every channel, and the newest messages as they arrive.
- **Shares the receiver:** on a Pi with Raspberry-SatWX or Raspberry-Downlink it stops two minutes
  before a pass that needs the same RTL-SDR and starts again after it.
- **Flights** with registration, type and operator, their messages, signal level and positions, and
  the same aircraft's other flights.
- **Sort and filter** the flights by any column, day, kind of aircraft, operator or position, and one
  flight's messages by kind, direction and text. The list downloads as CSV.
- **Silhouettes** of 235 aircraft types, drawn from their length and span, in the list, on the flight's
  page and on the map, where they point the way the aircraft flies.
- **Messages in plain words**, in the panel's language, with the original under each one. Airlines' own
  formats are shown as they are.
- **Messages** for the admin only, unless `messages_public` is on. They are kept for 30 days.
- **Map**, always dark, with exact positions as dots and rough ones, sent when an aircraft logs on, as circles.
- **Statistics:** messages per hour and channel, operators, the farthest aircraft, listening time.
- **One command updates every project** on the computer: `station-update`.
- The web panel in nine languages, with light and dark mode.

# Changelog

All notable changes to Raspberry-AeroLink. Releases are `## Raspberry-AeroLink vX (date)`.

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

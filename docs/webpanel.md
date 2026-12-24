# The web panel

The install prints its address. The pill at the top of every page says what the station is doing:
**Listening**, **Paused** (why, and until when), **Fault** or **Not running**. The menu at the top right
changes the language, and the moon switches between light and dark.

| Page | Who sees it |
|---|---|
| Flights, Live, Map, Statistics, About | Everyone who can open the web panel |
| The text of messages, on Messages, Live and a flight's page | The admin, or everyone with [`messages_public`](messages.md) |
| The check of the gain and antenna on Live, and Admin | The admin |

## Flights

The flights heard in the last 12 hours, newest first, up to 300 at a time.

- **Search** looks through every day: flight number, registration, type, operator, destination or ICAO address.
- **Filters:** a day, the kind of aircraft, an operator, only flights with a position, only aircraft heard
  for the first time.
- **Sort** by clicking a heading; click it again to turn the order round.
- **CSV** downloads the list with the same search, filters and order, up to 5000 flights.
- **new** marks an aircraft your station had never heard before. It starts after the station's first
  week, because until then almost every aircraft is new.
- The **silhouette** is drawn from the length and span of 235 aircraft types. Other types have none.

The list refreshes every ten seconds; a search or an earlier day once a minute. Open a flight for its
details, track, signal, messages and the same aircraft's other flights.

## Live

- **Spectrum and waterfall** for each RTL-SDR: blue is now, grey the highest of the last minute, and below
  them the last minute with the newest on top. The dashed lines are your channels. Move over it to read the
  frequency and level. [`live_spectrum`](settings.md#receiver) switches it off.
- **Signal on each channel:** each bar runs from the noise to the signal of the last thing heard, and the
  dots are the last 10 minutes.
- **Gain and antenna** (admin): says when the gain is too high, too low or right, measured over about 30
  seconds, and when a receiver has heard nothing for two hours of listening. Its limits were worked out,
  not yet tuned on many stations: if it disagrees with what you see in the spectrum, please
  [say so](https://github.com/holifo/raspberry-aerolink/issues).
- **Newest messages** as they arrive, once you are signed in.

## Messages

The newest 100, with a filter by kind and a search in the text, flight, registration or label.
[Messages and privacy](messages.md) explains the kinds.

## Map

Aircraft that sent a position in the last hour, 6 hours, 24 hours or 7 days. Exact positions are dots and
rough ones circles of about 11 km. Most flights never send a position, so they aren't here.

## Statistics

- Flights, messages and new aircraft today, and all the aircraft heard so far.
- Messages per hour (48 hours) and per channel (30 days), and the operators heard most (30 days).
- **Coverage:** the farthest aircraft heard in each direction in 30 days. A gap can be a hill or a building,
  or just no air traffic there. Positions more than 800 km away are taken as wrong and left out.
- How the last 7 days were spent: listening, paused for satellite passes, or stopped by a fault.

## Admin

- **Settings:** every [setting](settings.md) except the sign-in and the tokens, which are changed over SSH.
- **Security:** wrong sign-ins and banned addresses. Ten wrong sign-ins within 15 minutes ban an address
  for 15 minutes, then 6 hours, 7 days and 30 days. An address in your home network is never banned
  for more than 15 minutes, and you can lift a ban here.

You stay signed in for 12 hours, or 30 days with "Keep me signed in".

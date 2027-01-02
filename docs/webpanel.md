# The web panel

The install prints its address. The pill at the top of every page says what the station is doing:
**Listening**, **Paused** (why, and until when), **Fault** or **Not running**. The menu at the top right
changes the language, and the palette beside it the colours.

**Themes:** As the device (light or dark, as your phone or computer is set), Light, Dark, and five more: Solarized Light,
Nord, Dracula, Gruvbox and Neon. Neon is made for OLED screens: its black is true black, so those pixels are off. The
choice is kept in that browser only, so every visitor has their own. The graphs, the presentation and the saved pictures
take the theme's colours; the spectrum stays blue.

| Page | Who sees it |
|---|---|
| Flights, Live, Map, Statistics, About | Everyone who can open the web panel |
| The text of messages, on Messages, Live and a flight's page | The admin, or everyone with [`messages_public`](messages.md) |
| The check of the gain and antenna on Live, and Admin | The admin |

## Flights

The flights heard in the last 12 hours, newest first, up to 300 at a time.

- **Search** looks through every day: flight number, registration, type, operator, destination (its code or its city) or ICAO address.
- **Filters:** a day, the kind of aircraft, an operator, only flights with a position, only aircraft heard
  for the first time.
- **Operator** is the airline of the flight number, such as TK for Turkish Airlines. It is left empty when it isn't
  certain: business jets and some small operators use codes that belong to an airline elsewhere. Without an airline,
  it is the owner in the aircraft database, if that has one.
- **Destination** is where the aircraft said it is going, when it did. The column needs a wide screen; a flight's
  page always has it.
- **Sort** by clicking a heading; click it again to turn the order round.
- **CSV** downloads the list with the same search, filters and order, up to 5000 flights.
- **new** marks an aircraft your station had never heard before. It starts after the station's first
  week, because until then almost every aircraft is new.
- The **silhouette** is drawn from the length and span of 677 aircraft types, fighters and helicopters included. A dashed outline
  means that the type isn't in the aircraft database or has no drawing; point at it to read which.
- **FlightAware**, on a flight's page, opens the same aircraft at FlightAware, where it is now or was last.
- **Photo**, on a flight's page: of the same registration, from [airport-data.com](https://airport-data.com), with its
  photographer. A click opens the photo's page. The station asks for it when a flight is opened, remembers
  where it is for 30 days and never keeps the picture: the visitor's browser loads that from airport-data.com.
  Not every aircraft has one. [`aircraft_photos`](settings.md#housekeeping) switches it off.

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
rough ones circles of about 11 km. Most flights never send a position, so they aren't here. The exact ones are
from ADS-C reports and from the airlines' own messages.

## Statistics

- Flights, messages and new aircraft today, and all the aircraft heard so far.
- Messages per hour, for 48 hours.
- **Over time**, for the last 7, 30, 90 or 365 days: flights and messages per day, messages by time of day and per
  channel, the operators, destinations, aircraft types and aircraft heard most, and the records: the busiest day, the flight
  with the most messages, the one heard longest and the strongest signal.
- **Coverage:** the farthest aircraft heard in each direction, in 30 days at most. A gap can be a hill or a building,
  or just no air traffic there. Positions more than 800 km away are taken as wrong and left out.
- How the time was spent: listening, paused for satellite passes, or stopped by a fault.

### Since the start

The button at the top of Statistics opens everything the station has heard since its first day: the totals, 11 graphs and
the records. Flights, messages and different aircraft are drawn per day at first, then per week, month and year as the
station gets older. **The busiest hours of the week** are averages, with the hours of silence counted in.

- **The filters** under the title choose days, an operator, a kind or type of aircraft, and a destination. All the numbers and
  graphs follow them, and so do the slides, the pictures and the list of aircraft. A graph with only one bar left isn't
  shown. The station counts messages by the hour for all aircraft together, so with a filter other than the days a flight's messages
  count at the hour it was first heard, and there are no channels. The coverage of a filter is made from its newest 200,000 positions.
- **Present** shows a title slide and then each graph on the whole screen. Use the arrow keys, the space bar, a click or a
  swipe; Esc ends it.
- The arrow above a graph saves it as a 1920 x 1080 picture, in the colours you see. The table
  beside it shows the numbers.
- **Every aircraft heard** lists them all, 300 at a time, with a search and five orders. The CSV file has every one.

The numbers are counted again after an hour, not at every look: with years of flights that takes a few seconds.

## Phone app

**About > Phone app** puts the web panel on your home screen. It opens full-screen, and when the station can't be
reached it shows Flights, Statistics and About as you last saw them. Pages that can hold a message's text, and
Admin, are never kept on the phone.

- **Android, Windows, Mac:** the button "Install the app", when the browser offers it.
- **iPhone, iPad:** Share, then "Add to Home Screen".
- **Notifications**, if you turn them on: an aircraft heard for the first time, and the station stopping or coming
  back. They come while the panel or the app is open, also in the background. A closed app stays quiet.

Installing and notifications need HTTPS ([From the internet](settings.md#from-the-internet)). Over plain HTTP the page
can still be added to the home screen as a link.

## Admin

At the top of the first page, a strip says in one line whether the station is well: green, orange (it works, but
something needs a look) or red (nothing is received, or the disk is full). Its tiles show the receiver, the last signal
with its 30-day average, the disk and the messages in the last hour. What needs attention is listed below them with a
link. A pause for a satellite pass is not a problem.

- **Settings:** every [setting](settings.md) except the sign-in and the tokens, which are changed over SSH.
- **Live log:** the station's log as it is written, with a filter, and the computer's processor, temperature, memory,
  disk and load, each RTL-SDR, the last [backup](backups.md) and the [problems](discord.md) found.
- **Analytics:** how often the public pages are viewed, by day, hour, page, country, device and language. It is counted in
  the station's own database without keeping addresses: a visitor counts once a day and can't be followed to the
  next. Your own views while signed in, bots and link previews are left out. Views are deleted after 180 days;
  [`page_analytics`](settings.md#housekeeping) switches it off.
- **Security:** wrong sign-ins and banned addresses, with their countries. Ten wrong sign-ins within 15 minutes ban an address
  for 15 minutes, then 6 hours, 7 days and 30 days. An address in your home network is never banned
  for more than 15 minutes, and you can lift a ban here.

You stay signed in for 12 hours, or 30 days with "Keep me signed in".

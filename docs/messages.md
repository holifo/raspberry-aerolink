# Messages and privacy

| Kind | What it is |
|---|---|
| Airline messages | ACARS: weather, gates, engine reports, free text. |
| Controller messages | CPDLC: clearances and replies between controllers and pilots. |
| Position reports | ADS-C: exact positions sent automatically. |
| Log-ons | The aircraft joins a ground station and sends a rough position, to 0.1 degree (about 11 km). |
| Other | Readable text in another format. |

Each message has a sentence in plain words on top, in the panel's language, and the values that were in it.
**Original message** opens what the aircraft or the ground really sent, with its type (such as `H1 M1`),
frequency and level. Many airlines use formats of their own that nobody outside can read for certain:
those say so and show the original at once. AeroLink never guesses, and a controller's instruction it
doesn't know word for word is shown as sent, with its values in brackets: `CROSS [position] BETWEEN [time] AND [time] (ATVIM 12:00 13:30)`.

## What is decoded

| Message | What you see |
|---|---|
| Controllers and pilots (CPDLC) | Levels, headings, speeds, direct routes, crossing a point, offsets, frequencies, conditions (*At ATVIM: …*), reasons and replies |
| Position reports (ADS-C) | Position, altitude, ground speed, track, heading, Mach, wind, temperature, the next point |
| Flight computer (`H1`: FPN, PRG, PWI, POS) | Flight plan with waypoints, runways and procedures; destination and arrival time; winds by level; position with temperature and wind |
| Airbus faults (`H1`: FLR, WRN, MPF) | The warning or fault as the aircraft words it, and when |
| Clearances and ATIS (`A1`, `A3`, `A4`, `A9`) | Destination, runway, departure route, transponder code, frequency; ATIS letter, runways, wind, temperature, pressure |
| Load sheets | Passengers, weights and fuel, with the unit when the sheet says it |
| Radio links (`SA`) | Which link the aircraft uses, and the others it has |
| Airlines' own formats | Positions and gate or runway times, when the text itself says what each value is |
| Packed messages (MIAM) | The text that was inside |

Fuel in a flight computer's message is not shown: some aircraft send it in pounds and some in kilograms, and
the message doesn't say which. Many engine and maintenance reports are only named, because their fields are private, and encrypted
messages stay closed.

Everyone who can open the web panel sees flights, positions, signal levels and statistics. **The text of
the messages needs the admin sign-in**, on every page that shows it. `messages_public` opens it to
everyone. Many countries let you receive such messages but not pass them on, so check the rules where
you live first.

Messages and raw files are deleted after 30 days (`keep_days`); flights, positions and statistics stay.

The raw messages in `/srv/aerolink/raw` (JSON, one a line, packed after the day ends) are readable only by
your user.

A flight ends after 45 minutes without a message, or when the aircraft uses another flight number.

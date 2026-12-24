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
doesn't know word for word is shown as sent, with its values in brackets: `CROSS [position] AT [level] (ATVIM 370)`.

Everyone who can open the web panel sees flights, positions, signal levels and statistics. **The text of
the messages needs the admin sign-in**, on every page that shows it. `messages_public` opens it to
everyone. Many countries let you receive such messages but not pass them on, so check the rules where
you live first.

Messages and raw files are deleted after 30 days (`keep_days`); flights, positions and statistics stay.

The raw messages in `/srv/aerolink/raw` (JSON, one a line, packed after the day ends) are readable only by
your user.

A flight ends after 45 minutes without a message, or when the aircraft uses another flight number.

-- Raspberry-AeroLink's database (db/panel.db). Every statement can run again on an existing one:
-- the listening service applies this file each time it starts.
CREATE TABLE IF NOT EXISTS aircraft (            -- registrations, from tar1090-db (monthly)
  hex text PRIMARY KEY, reg text, type text, model text, operator text
) WITHOUT ROWID;
CREATE INDEX IF NOT EXISTS aircraft_reg ON aircraft (reg);
CREATE TABLE IF NOT EXISTS airlines (            -- filled by 01_airlines.sql; region = Flights::REGION's
  code text NOT NULL, region text NOT NULL, name text NOT NULL, PRIMARY KEY (code, region)
) WITHOUT ROWID;
CREATE TABLE IF NOT EXISTS flights (             -- one flight heard; kept for good
  id integer PRIMARY KEY AUTOINCREMENT,
  hex text NOT NULL,                             -- ICAO 24-bit address; '' = only its registration is known
  flight text, reg text, dest text,
  first integer NOT NULL, last integer NOT NULL,
  messages integer NOT NULL DEFAULT 0,           -- with content, not the link's own frames
  best_level real
);
CREATE INDEX IF NOT EXISTS flights_hex ON flights (hex, id);
CREATE INDEX IF NOT EXISTS flights_reg ON flights (reg, id);
CREATE INDEX IF NOT EXISTS flights_last ON flights (last);
CREATE TABLE IF NOT EXISTS messages (            -- kept for keep_days
  id integer PRIMARY KEY AUTOINCREMENT,
  flight_id integer NOT NULL, ts integer NOT NULL, freq integer, level real, noise real,
  direction text, kind text, label text, text text
);
CREATE INDEX IF NOT EXISTS messages_flight ON messages (flight_id, ts);
CREATE INDEX IF NOT EXISTS messages_ts ON messages (ts);
CREATE TABLE IF NOT EXISTS positions (           -- kept for good; coarse = 0.1 degree (log-on)
  flight_id integer NOT NULL, ts integer NOT NULL, lat real, lon real, alt integer,
  coarse integer NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS positions_flight ON positions (flight_id, ts);
CREATE INDEX IF NOT EXISTS positions_ts ON positions (ts);
CREATE TABLE IF NOT EXISTS hourly (              -- messages per hour and channel; kept for good
  hour integer NOT NULL, freq integer NOT NULL, n integer NOT NULL DEFAULT 0,
  PRIMARY KEY (hour, freq)
) WITHOUT ROWID;
CREATE TABLE IF NOT EXISTS pauses (              -- when it did not listen; end NULL = now
  id integer PRIMARY KEY AUTOINCREMENT, start integer NOT NULL, end integer, reason text
);
-- the public pages' views, for Admin > Analytics (webpanel/Lib/Analytics.php); kept 180 days
CREATE TABLE IF NOT EXISTS page_views (
  id integer PRIMARY KEY AUTOINCREMENT, ts integer NOT NULL, day text NOT NULL, hour integer,
  path text, visitor text,                       -- visitor: a hash that changes every day, not an address
  device text, browser text, lang text, referrer text, lan integer NOT NULL DEFAULT 0, country text
);
CREATE INDEX IF NOT EXISTS page_views_day ON page_views (day);
CREATE INDEX IF NOT EXISTS page_views_ts ON page_views (ts);
-- what takes long to count, for Statistics > Since the start (webpanel/App/Models/History.php): JSON, an hour old at most
CREATE TABLE IF NOT EXISTS summary (name text PRIMARY KEY, ts integer NOT NULL, data text NOT NULL) WITHOUT ROWID;
-- where an aircraft's photo is and whose it is (webpanel/Lib/Photo.php), never the picture; no image = none found
CREATE TABLE IF NOT EXISTS photos (
  aircraft text PRIMARY KEY, until integer NOT NULL, image text, link text, author text
) WITHOUT ROWID;
-- sign-in protection (webpanel/Lib/Security.php)
CREATE TABLE IF NOT EXISTS login_fails (
  id integer PRIMARY KEY AUTOINCREMENT, ts integer NOT NULL, ip text NOT NULL, user text,
  counted integer DEFAULT 0
);
CREATE INDEX IF NOT EXISTS login_fails_ip ON login_fails (ip, ts);
CREATE TABLE IF NOT EXISTS bans (
  ip text PRIMARY KEY, until integer NOT NULL, strikes integer NOT NULL DEFAULT 1,
  last integer NOT NULL, reason text
);
-- what the sign-in cookies are signed with, made by the web panel
CREATE TABLE IF NOT EXISTS secrets (name text PRIMARY KEY, value text NOT NULL);

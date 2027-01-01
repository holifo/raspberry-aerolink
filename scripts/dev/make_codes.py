#!/usr/bin/env python3
"""Make the airlines (db_migrations/01_airlines.sql) and airports (webpanel/Lib/icao_cities.php) from the open lists:

    scripts/dev/make_codes.py DIR

DIR gets the downloads the first time and is read after that. Airlines: OpenTravelData (CC BY 4.0). Airports:
OurAirports (public domain). An airline has a part of the world, from where most of its flights are: other operators
use some codes too, and then the aircraft's address is from somewhere else (Flights::REGION)."""
import collections
import csv
import re
import sys
import unicodedata
import urllib.request
from pathlib import Path

REPO = Path(__file__).resolve().parents[2]
OPTD = 'https://raw.githubusercontent.com/opentraveldata/opentraveldata/master/opentraveldata/'
SOURCES = {'optd_airlines.csv': OPTD, 'optd_airline_por.csv': OPTD,
           'airports.csv': 'https://raw.githubusercontent.com/davidmegginson/ourairports-data/main/'}
# countries whose aircraft have addresses among Europe's (first digit 1, 3-6), whatever their continent
EUROPE = set('TR CY GE AM AZ KZ KG UZ TJ TM MN BT RU'.split())
# where an airline is at home, when the list has no flights for it or most of them are elsewhere
HOME = dict(x.split(':') for x in (
    'UU:RE FR:IE EC:AT DS:CH VF:TR RR:PL MW:MT W4:MT BY:GB DI:EE CV:LU CD:NL D8:SE FH:TR U8:CY CS:CH QP:IN C6:UZ QY:DE '
    'FX:US 8H:BG N0:NO Z0:GB DK:DK SD:SD 3V:BE X7:BE 5C:IL HB:HK E6:AT X9:LT 5K:PT XZ:IT 3Z:PL 7O:HU MB:TR ZT:GB A0:GB '
    'HH:UZ FS:KZ 3F:AM QB:IR Y9:IR BQ:IT K4:US N8:US OY:US CK:CN MP:NL ZN:ZM CB:BE 4O:ME V3:RO F6:BG TE:PL 2W:ES 3P:PT '
    'D0:GB UJ:EG B8:ER 2U:IL 5G:AM MC:US 9P:PK UC:CL QT:CO U5:MT P5:CO XP:US MX:US VR:CV VI:RU MR:MN').split())
# they often fly aircraft leased from Europe, with addresses from there
LEASING = set('LB IL EG AE JO SA'.split())
# two airlines with one code in the same part of the world: the one that still flies, or the bigger one
KEEP = {'LH': 'Lufthansa', 'U5': 'SkyUp MT', 'CS': 'Chair Airlines', 'CB': 'Air Belgium', 'K4': 'Kalitta Air',
        'UJ': 'AlMasria Universal Airlines'}
# airhex.com, CMA CGM's Wikipedia page; not in the list yet
EXTRA = [('4S', 'EG', 'Red Sea Airlines'), ('FL', 'RO', 'Fly Lili'), ('H3', 'RO', 'HelloJets'), ('HN', 'LT', 'Heston Airlines'), ('2S', 'TR', 'Southwind Airlines'),
         ('KK', 'DE', 'Leav Aviation'), ('4M', 'TR', 'Mavi Gök Airlines'), ('2C', 'FR', 'CMA CGM Air Cargo')]


def plain(s):
    """Without accents and capitals, one letter for one: İstanbul and Istanbul are the same place."""
    return ''.join(unicodedata.normalize('NFKD', c)[0] for c in s.replace('ı', 'i')).lower()


def with_city(city, name):
    """The airport's name with its city in front, never said twice; the city as its own column spells it."""
    if plain(name).startswith(plain(city)):
        return city + name[len(city):]
    return name if plain(city) in plain(name) else city + ' ' + name


def table(folder, name, delimiter=','):
    path = folder / name
    if not path.exists():
        urllib.request.urlretrieve(SOURCES[name] + name, path)
    with open(path, encoding='utf-8', newline='') as f:
        return list(csv.DictReader(f, delimiter=delimiter))


def airlines(folder, airports):
    country, continent = {}, collections.defaultdict(collections.Counter)
    for a in airports:
        continent[a['iso_country']][a['continent']] += 1       # a few airports have the wrong one
        if a['iata_code'] and a['type'] != 'closed':
            country[a['iata_code']] = a['iso_country']

    def region(c):
        return 'EU' if c in EUROPE else continent[c].most_common(1)[0][0]

    flights = collections.defaultdict(collections.Counter)
    for r in table(folder, 'optd_airline_por.csv', '^'):
        for k in ('apt_org', 'apt_dst'):
            if r[k] in country:
                flights[r['airline_code']][country[r[k]]] += float(r['flt_freq'] or 0)
    found, leased = collections.defaultdict(set), collections.defaultdict(set)
    for r in table(folder, 'optd_airlines.csv', '^'):
        code, name = r['2char_code'], re.sub(r' AOC$', '', r['name'])
        if not re.match(r'^[A-Z0-9]{2}$', code) or r['validity_to'] or re.search('[GRT]', r['type']):
            continue                               # booking systems and railways have codes too
        if name != KEEP.get(code, name):
            continue
        home = HOME.get(code) or country.get(r['bases'].split('=')[0]) or (flights[code].most_common(1) or [(None,)])[0][0]
        if home:
            found[code, region(home)].add(name)
            if home in LEASING:
                leased[code, 'EU'].add(name)
    for code, home, name in EXTRA:
        found[code, region(home)].add(name)
    # two with the same code: nobody knows which one it is
    return {k: min(v) for k, v in {**leased, **found}.items() if len(v) == 1}


def cities(airports):
    hand = set(re.findall(r"'([A-Z]{4})' =>", (REPO / 'webpanel/Lib/Airports.php').read_text()))
    rows = []
    for a in airports:
        code = a['icao_code'] or a['ident']
        if not re.match(r'^[A-Z]{4}$', code) or a['type'] not in ('large_airport', 'medium_airport', 'small_airport'):
            continue
        if a['type'] == 'small_airport' and a['scheduled_service'] != 'yes':
            continue
        city = re.sub(r'\s*\(.*', '', a['municipality'].split(',')[0].split('/')[0]).strip()
        name = re.sub(r'\s*\(.*|\s+(International|Intl|Airport|Aerodrome|Air Base)\b', '', a['name']).split('/')[0].strip(' -–')
        rows.append((code, city, name, a['iso_country'], a['scheduled_service'] == 'yes'))
    # a city with several airports needs their names too
    many = collections.Counter((c, land) for _, c, _, land, busy in rows if busy)
    out = {}
    for code, city, name, land, busy in rows:
        if code in hand or not (city or name):
            continue
        if city and (not busy or many[city, land] > 1) and name:
            out[code] = with_city(city, name)
        else:
            out[code] = city or name
    return out


def main():
    folder = Path(sys.argv[1])
    folder.mkdir(parents=True, exist_ok=True)
    airports = table(folder, 'airports.csv')
    lines = airlines(folder, airports)
    q = lambda s: "'" + s.replace("'", "''") + "'"
    (REPO / 'db_migrations/01_airlines.sql').write_text(
        '-- The airlines behind the first two characters of a flight number, by the part of the world they are from.\n'
        '-- Made by scripts/dev/make_codes.py from OpenTravelData (https://github.com/opentraveldata/opentraveldata,\n'
        '-- CC BY 4.0), shortened and with some homes added. Applied like the schema, each time the service starts.\n'
        'BEGIN IMMEDIATE;\nDELETE FROM airlines;\nINSERT INTO airlines (code, region, name) VALUES\n'
        + ',\n'.join('(%s,%s,%s)' % (q(c), q(r), q(n)) for (c, r), n in sorted(lines.items())) + ';\nCOMMIT;\n')
    p = lambda s: "'" + s.replace('\\', '\\\\').replace("'", "\\'") + "'"
    towns = cities(airports)
    (REPO / 'webpanel/Lib/icao_cities.php').write_text(
        '<?php\n# ICAO code => city, beside those of Airports.php. Made by scripts/dev/make_codes.py from OurAirports\n'
        '# (https://ourairports.com/data/, public domain).\nreturn array(\n'
        + '\n'.join('%s => %s,' % (p(c), p(n)) for c, n in sorted(towns.items())) + '\n);\n')
    print('%d airlines, %d airports' % (len(lines), len(towns)))


if __name__ == '__main__':
    main()

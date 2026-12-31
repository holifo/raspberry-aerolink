"""Registrations, types and operators by ICAO address, from wiedehopf's tar1090-db.

Its aircraft.csv.gz has one aircraft a line: hex;registration;type;flags;model;year;operator;…"""
import csv
import gzip
import io
import re
import sqlite3
import zlib
from pathlib import Path

URL = 'https://github.com/wiedehopf/tar1090-db/raw/refs/heads/csv/aircraft.csv.gz'
EXTRA = Path(__file__).resolve().parents[2] / 'db_migrations' / '02_aircraft.sql'   # what it lacks
MINIMUM = 100000             # fewer rows than this: not the real file


def rows(path):
    try:
        with gzip.open(path, 'rb') as f:
            text = f.read().decode('utf-8', 'replace')
    except (OSError, EOFError, zlib.error) as e:
        raise ValueError('not a readable gzip file: %s' % e)
    for r in csv.reader(io.StringIO(text), delimiter=';', quoting=csv.QUOTE_NONE):
        if len(r) >= 3 and re.match(r'^[0-9A-Fa-f]{6}$', r[0]):
            r = [x.strip() or None for x in r] + [None] * 5
            yield r[0].upper(), r[1], r[2], r[4], r[6]


def load(db_path, csv_path, minimum=MINIMUM):
    """Replace the aircraft table with the file's rows; the old ones stay if it isn't complete."""
    found = list(rows(csv_path))
    if len(found) < minimum:
        raise ValueError('only %d aircraft in it' % len(found))
    db = sqlite3.connect(str(db_path), timeout=30)
    try:
        with db:
            db.execute('DELETE FROM aircraft')
            db.executemany('INSERT OR REPLACE INTO aircraft (hex, reg, type, model, operator) VALUES (?,?,?,?,?)', found)
            db.execute(EXTRA.read_text(encoding='utf-8'))
    finally:
        db.close()
    return len(found)

#!/usr/bin/env python3
"""Stands in for acarsdec in the tests: prints a JSON line every 0.05 s. FAKE_ACARS: normal, fails."""
import json
import os
import pathlib
import sys
import time

log = os.environ.get('FAKE_ACARS_LOG')
if log:
    with open(log, 'a') as f:
        f.write(json.dumps({'t': time.time(), 'argv': sys.argv[1:],
                            'preload': os.environ.get('LD_PRELOAD'), 'spectrum': os.environ.get('AL1_SPECTRUM')}) + '\n')
if os.environ.get('FAKE_ACARS') == 'fails':
    print('ERROR: Failed to open device', file=sys.stderr)
    sys.exit(1)
line = json.loads((pathlib.Path(__file__).resolve().parents[2] / 'tests/fixtures/poa.json').read_text())
while True:
    line['timestamp'] = time.time()
    print(json.dumps(line), flush=True)
    time.sleep(0.05)

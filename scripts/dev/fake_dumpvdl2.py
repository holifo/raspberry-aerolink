#!/usr/bin/env python3
"""Stands in for dumpvdl2 in the tests: prints a JSON line every 0.05 s.

FAKE_VDL2: normal (default), stubborn (ignores SIGTERM), fails (exits at once)."""
import json
import os
import pathlib
import signal
import sys
import time

mode = os.environ.get('FAKE_VDL2', 'normal')
log = os.environ.get('FAKE_VDL2_LOG')
if log:
    with open(log, 'a') as f:
        f.write(json.dumps({'t': time.time(), 'argv': sys.argv[1:]}) + '\n')
if mode == 'fails':
    print('usb_claim_interface error -6', file=sys.stderr)
    sys.exit(1)
if mode == 'stubborn':
    signal.signal(signal.SIGTERM, signal.SIG_IGN)
line = json.loads((pathlib.Path(__file__).resolve().parents[2] / 'tests/fixtures/acars.json').read_text())
while True:
    line['vdl2']['t'] = {'sec': int(time.time()), 'usec': 0}
    print(json.dumps(line), flush=True)
    time.sleep(0.05)

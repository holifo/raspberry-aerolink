#!/usr/bin/env python3
"""Stands in for dumpvdl2 in the tests: prints a JSON line every 0.05 s.

FAKE_VDL2: normal (default), stubborn (ignores SIGTERM), fails (exits at once), silent (hears nothing),
crash (dies with the spectrum library in it), odd (a height no database holds, then as usual)."""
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
        f.write(json.dumps({'t': time.time(), 'argv': sys.argv[1:],
                            'preload': os.environ.get('LD_PRELOAD'), 'spectrum': os.environ.get('AL1_SPECTRUM')}) + '\n')
if mode == 'fails':
    print('usb_claim_interface error -6', file=sys.stderr)
    sys.exit(1)
if mode == 'crash' and os.environ.get('AL1_SPECTRUM'):
    os.kill(os.getpid(), signal.SIGSEGV)
if mode == 'stubborn':
    signal.signal(signal.SIGTERM, signal.SIG_IGN)
line = json.loads((pathlib.Path(__file__).resolve().parents[2] / 'tests/fixtures/acars.json').read_text())
if mode == 'odd':
    odd = json.loads((pathlib.Path(__file__).resolve().parents[2] / 'tests/fixtures/xid.json').read_text().replace('7000', '1' + '0' * 30))
    print(json.dumps(odd), flush=True)
while mode == 'silent':
    time.sleep(1)
while True:
    line['vdl2']['t'] = {'sec': int(time.time()), 'usec': 0}
    print(json.dumps(line), flush=True)
    time.sleep(0.05)

#!/usr/bin/env python3
"""Raspberry-AeroLink's listening service, started by scripts/listen.sh (unit al1-listen)."""
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from aerolink.listener import Listener  # noqa: E402

if __name__ == '__main__':
    Listener(os.environ).run()

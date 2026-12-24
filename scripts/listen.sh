#!/bin/bash
# The listening service (unit al1-listen) with the station's settings.
set -a
. "$HOME/.raspberry-aerolink.conf" || exit 1
set +a
exec python3 "$AEROLINK_HOME/scripts/listen.py"

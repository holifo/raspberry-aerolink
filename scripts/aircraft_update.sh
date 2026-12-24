#!/bin/bash
# Download the aircraft database (registration, type, operator by ICAO address) from tar1090-db.
# Monthly from cron and at a first install. The old one stays when the download isn't complete.
. "$HOME/.raspberry-aerolink.conf"
. "$AEROLINK_HOME/scripts/common.sh"
tmp=$(mktemp) || exit 1
trap 'rm -f "$tmp"' EXIT
url=$(cd "$AEROLINK_HOME/scripts" && python3 -c 'from aerolink.aircraft import URL; print(URL)')
if ! curl -fsSL -m 300 -o "$tmp" "$url"; then
  log "The aircraft database could not be downloaded" WARN; exit 1
fi
if n=$(cd "$AEROLINK_HOME/scripts" && python3 -c 'import sys; from aerolink import aircraft; print(aircraft.load(sys.argv[1], sys.argv[2]))' "$DB_FILE" "$tmp" 2>&1); then
  log "Aircraft database: $n aircraft" INFO
else
  log "The aircraft database was not changed: ${n##*$'\n'}" WARN; exit 1
fi

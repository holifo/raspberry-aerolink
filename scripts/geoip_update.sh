#!/bin/bash
#
# Country lookup table for Admin > Analytics and Security (setting page_analytics): DB-IP's free
# "IP to Country Lite" database (CC BY 4.0, db-ip.com) turned into db/geoip.sqlite by
# scripts/tools/geoip.py. Cron runs it on the 5th of each month (DB-IP updates monthly), and the
# install runs it when the table is missing. Visitors' addresses never leave the station: the web
# panel looks them up in this table. With page_analytics off it downloads nothing and removes it.
#
#   geoip_update.sh          download now (prints the result)

. "$HOME/.raspberry-aerolink.conf"
. "$AEROLINK_HOME/scripts/common.sh"

OUT="$(dirname "$DB_FILE")/geoip.sqlite"
if [ "${PAGE_ANALYTICS:-false}" != "true" ]; then
  rm -f "$OUT"
  echo "Page analytics is off (page_analytics: false)"
  exit 0
fi
if msg=$(nice -n 15 python3 "$AEROLINK_HOME/scripts/tools/geoip.py" update "$OUT" 2>&1); then
  log "Country table for the page analytics: $msg" "INFO" > /dev/null
  echo "$msg"
else
  log "Country table for the page analytics not updated: $(echo "$msg" | tail -1)" "WARN" > /dev/null
  echo "$msg" >&2
  exit 1
fi

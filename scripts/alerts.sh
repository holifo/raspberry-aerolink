#!/bin/bash
#
# Station alerts (docs/discord.md; cron every 10 minutes): scripts/tools/alerts.py looks for problems,
# writes them to $LIVE_PATH/alerts.json for Admin > Live log and posts what is new to Discord.
#
#   alerts.sh          check now
#   alerts.sh status   the problems now
#   alerts.sh test     post a test message to Discord

set -a          # the settings reach alerts.py as its environment: the webhook must not be an argument
. "$HOME/.raspberry-aerolink.conf"
set +a
exec python3 "$AEROLINK_HOME/scripts/tools/alerts.py" "${1:-check}"

#!/bin/bash
# Admin > Settings runs this as the station user, through the sudo rule in
# /etc/sudoers.d/030_al1-www-data (these two commands only):
#   settings_web.sh show    the settings and this station's values, as JSON
#   settings_web.sh apply   save the changes given as JSON on stdin (scripts/tools/settings_form.py)
# After a change to the receiver or the messages, the listening service ends itself and systemd
# starts it again with the new settings.
REPO="$(cd "$(dirname "$0")/.." && pwd)"
case "${1:-}" in
  show) exec python3 "$REPO/scripts/tools/settings_form.py" show ;;
  apply)
    . "$HOME/.raspberry-aerolink.conf"
    . "$REPO/scripts/common.sh"
    result=$(python3 "$REPO/scripts/tools/settings_form.py" apply)
    code=$?
    echo "$result"
    [ $code -eq 0 ] || exit $code
    read -r restart saved <<< "$(python3 -c 'import json,sys; r=json.load(sys.stdin); print(int(r["restart"]), *r["saved"])' <<< "$result")"
    [ -z "$saved" ] && exit 0
    log "Settings changed from the web panel: $saved" INFO > /dev/null
    if [ "$restart" = 1 ]; then
      pid=$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["pid"])' "$LIVE_PATH/status.json" 2>/dev/null)
      [ -n "$pid" ] && grep -qa 'scripts/listen\.py' "/proc/$pid/cmdline" 2>/dev/null && kill "$pid"
    fi
    exit 0 ;;
  *) echo "Usage: $0 show | apply < changes.json"; exit 1 ;;
esac

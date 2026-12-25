#!/bin/bash
#
# Nightly backup (docs/backups.md; cron, settings backup_dir and backup_keep): one archive in
# BACKUP_DIR, raspberry-aerolink-<host>-YYYYmmdd-HHMM.tar.gz, with
#   db/panel.db                   the database: flights, positions, statistics, the kept messages
#   config/settings.local.yml     the setup answers (secrets too: the archive is mode 600)
# The newest BACKUP_KEEP stay. The result goes to $LIVE_PATH/backup.json for Admin > Live log.
#
#   backup.sh           back up now (does nothing while backup_dir is empty)
#   backup.sh status    the last backup

. "$HOME/.raspberry-aerolink.conf"
. "$AEROLINK_HOME/scripts/common.sh"

STATE="$LIVE_PATH/backup.json"
note() {    # note ok|error "text" [file size]
  python3 -c 'import json, os, sys, time
d = {"made": int(time.time()), "ok": sys.argv[1] == "ok", "text": sys.argv[2], "file": sys.argv[3], "size": int(sys.argv[4] or 0)}
json.dump(d, open(sys.argv[5] + ".tmp", "w")); os.replace(sys.argv[5] + ".tmp", sys.argv[5])' "$1" "$2" "${3:-}" "${4:-0}" "$STATE"
}

if [ "${1:-}" = status ]; then
  [ -f "$STATE" ] && cat "$STATE" && echo || echo "No backup yet"
  exit 0
fi
if [ -z "${BACKUP_DIR:-}" ]; then
  rm -f "$STATE"
  echo "Backups are off (backup_dir is empty)"
  exit 0
fi
fail() { log "Backup failed: $1" ERROR >&2; note error "$1"; exit 1; }
[ -d "$BACKUP_DIR" ] || fail "$BACKUP_DIR is not there (is the USB stick or share mounted?)"
[ -w "$BACKUP_DIR" ] || fail "$BACKUP_DIR can't be written by $(whoami)"
if [ "$(stat -c %d "$BACKUP_DIR")" = "$(stat -c %d "$AEROLINK_HOME")" ]; then
  log "Backup folder $BACKUP_DIR is on the same disk as the station: it won't survive that disk failing" WARN
fi

umask 077
WORK=$(mktemp -d "$BACKUP_DIR/.al1-backup.XXXXXX") || fail "no temporary folder in $BACKUP_DIR"
trap 'rm -rf "$WORK"' EXIT
need=$(( $(stat -c %s "$DB_FILE") * 2 / 1048576 + 20 ))        # the copy, and the archive made from it
free=$(df -Pm "$BACKUP_DIR" | awk 'NR==2 { print $4 }')
[ "${free:-0}" -gt "$need" ] || fail "not enough room in $BACKUP_DIR (${free} MB free, about ${need} MB needed)"

mkdir "$WORK/db" "$WORK/config"
# SQLite's own copy, safe while the station writes to it
err=$(nice -n 19 python3 -c 'import sqlite3, sys
a, b = sqlite3.connect(sys.argv[1], timeout=30), sqlite3.connect(sys.argv[2])
a.backup(b); b.close(); a.close()' "$DB_FILE" "$WORK/db/panel.db" 2>&1) || fail "the database copy failed: ${err##*$'\n'}"
[ -f "$AEROLINK_HOME/config/settings.local.yml" ] && cp -p "$AEROLINK_HOME/config/settings.local.yml" "$WORK/config/"
echo "$(cat "$AEROLINK_HOME/VERSION" 2>/dev/null) $(hostname) $(date -Is)" > "$WORK/BACKUP_INFO"

NAME="raspberry-aerolink-$(hostname -s)-$(date +%Y%m%d-%H%M).tar.gz"
err=$(nice -n 19 tar -czf "$WORK/out.tar.gz" -C "$WORK" BACKUP_INFO db config 2>&1) || fail "tar: ${err:0:300}"
mv -f "$WORK/out.tar.gz" "$BACKUP_DIR/$NAME" || fail "could not name $BACKUP_DIR/$NAME"
size=$(stat -c %s "$BACKUP_DIR/$NAME")

# keep the newest BACKUP_KEEP
ls -1t "$BACKUP_DIR"/raspberry-aerolink-*.tar.gz | tail -n +$(( ${BACKUP_KEEP:-7} + 1 )) | while read -r old; do
  rm -f "$old" && log "Backup removed: $(basename "$old")" INFO
done
log "Backup made: $BACKUP_DIR/$NAME ($(( (size + 524288) / 1048576 )) MB)" INFO
note ok "" "$NAME" "$size"

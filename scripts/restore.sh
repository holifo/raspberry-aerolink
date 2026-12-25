#!/bin/bash
#
# Restore a backup made by scripts/backup.sh (docs/backups.md).
#
#   restore.sh FILE [-y] [--no-settings]
#
# Puts back the database and the setup answers; the current ones are kept beside them as
# *.before-restore-<date>. The listening service stops meanwhile. Then run ./install_and_upgrade.sh,
# which applies the settings and brings an older database up to date.

. "$HOME/.raspberry-aerolink.conf"
. "$AEROLINK_HOME/scripts/common.sh"

FILE="" YES=0 SETTINGS=1
for a in "$@"; do
  case "$a" in
    -y|--yes) YES=1 ;;
    --no-settings) SETTINGS=0 ;;
    -h|--help) sed -n 3,9p "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
    *) FILE=$a ;;
  esac
done
[ -n "$FILE" ] && [ -f "$FILE" ] || { echo "Usage: restore.sh FILE [-y] [--no-settings]" >&2; exit 2; }
umask 077
WORK=$(mktemp -d "$(dirname "$DB_FILE")/.restore.XXXXXX") || exit 1
trap 'rm -rf "$WORK"' EXIT
tar -xzf "$FILE" -C "$WORK" db/panel.db 2>/dev/null || { echo "$FILE is not a Raspberry-AeroLink backup (no db/panel.db)." >&2; exit 1; }
tar -xzf "$FILE" -C "$WORK" config BACKUP_INFO 2>/dev/null
python3 -c 'import sqlite3, sys
db = sqlite3.connect(sys.argv[1])
ok = db.execute("PRAGMA integrity_check").fetchone()[0] == "ok"
db.execute("SELECT 1 FROM flights LIMIT 1")
sys.exit(not ok)' "$WORK/db/panel.db" 2>/dev/null || { echo "The backup's database is damaged: nothing was changed." >&2; exit 1; }

echo "Backup    : $(basename "$FILE")"
echo "Made      : $(cat "$WORK/BACKUP_INFO" 2>/dev/null || echo unknown)"
echo "Puts back : the database$( [ $SETTINGS -eq 1 ] && echo " and the settings")"
if [ $YES -eq 0 ]; then
  read -r -p "Restore it over this station? [y/N] " ans </dev/tty || ans=n
  [[ "$ans" =~ ^[Yy] ]] || { echo "Nothing was changed."; exit 0; }
fi

stamp=$(date +%Y%m%d-%H%M%S)
sudo systemctl stop al1-listen
# through SQLite both ways: the web panel may have the database open. The file stays the same one, so
# it keeps its owner, group www-data and mode
if python3 -c 'import sqlite3, sys
def copy(a, b):
    x, y = sqlite3.connect(a, timeout=30), sqlite3.connect(b, timeout=30)
    x.backup(y); y.close(); x.close()
now, old, back = sys.argv[1:]
copy(now, old); copy(back, now)' "$DB_FILE" "$DB_FILE.before-restore-$stamp" "$WORK/db/panel.db"; then
  echo "Database restored (the old one: $DB_FILE.before-restore-$stamp)"
else
  sudo systemctl start al1-listen
  echo "The database could not be restored." >&2; exit 1
fi
local_yml="$AEROLINK_HOME/config/settings.local.yml"
if [ $SETTINGS -eq 1 ] && [ -f "$WORK/config/settings.local.yml" ]; then
  [ -f "$local_yml" ] && cp -p "$local_yml" "$local_yml.before-restore-$stamp"
  install -m 600 "$WORK/config/settings.local.yml" "$local_yml" && echo "Settings restored (config/settings.local.yml)"
fi
sudo systemctl start al1-listen
log "Backup restored: $(basename "$FILE")" INFO >/dev/null
echo ""
echo "Now run:  cd $AEROLINK_HOME && ./install_and_upgrade.sh"

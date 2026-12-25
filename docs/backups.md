# Backups

The station backs itself up every night at 03:17, once you tell it where to.

## Turning it on

1. Plug in a USB stick, or mount a network share, and note its folder, for example `/media/usb`. A backup on
   the station's own disk is lost with that disk; it still works, and the log warns you.
2. Set **Backup folder** (`backup_dir`) in Admin > Settings. The folder must exist and the station's user must
   be able to write to it.
3. **Backups kept** (`backup_keep`, 7) is how many stay.

Try it at once with `~/raspberry-aerolink/scripts/backup.sh`. Admin > Live log shows the last backup and whether it
worked; a failed one is also an [alert](discord.md).

## What is in it

One file, `raspberry-aerolink-<host>-YYYYmmdd-HHMM.tar.gz`:

| Inside | What |
|---|---|
| `db/panel.db` | The database: flights, positions, statistics and the messages of the last `keep_days` |
| `config/settings.local.yml` | Your answers to the setup questions, passwords and tokens included |

**Keep it private:** it holds the messages and your passwords. Only the station's user can read it, but a USB
stick with FAT or exFAT has no such protection. The raw files and the aircraft database's monthly update are not in it.

## Restoring

On the same computer, or on a fresh install:

```bash
cd ~/raspberry-aerolink
./scripts/restore.sh /media/usb/raspberry-aerolink-mypi-20261224-0317.tar.gz
./install_and_upgrade.sh
```

`restore.sh` checks the backup and asks before it changes anything (`-y` skips the question). It stops listening
for a moment and keeps the current database and settings beside the restored ones as `*.before-restore-<date>`.
`--no-settings` restores only the database. The install then applies the settings.

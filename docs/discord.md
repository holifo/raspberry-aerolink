# Alerts to Discord

The station checks itself every ten minutes. What it finds is listed at the top of **Admin > Live log**, and with a
webhook it is posted to a Discord channel too:

- the listening service is not running, or an RTL-SDR is missing or not receiving
- a receiver has heard nothing for six hours of listening (pauses for satellites don't count)
- the disk is 95 % full
- the computer is at 80 °C or more, or a Pi's power supply is too weak
- the HTTPS certificate (`tls_auto`) runs out within ten days
- the last [backup](backups.md) failed

Each problem is posted once, again every 24 hours while it lasts, and once more when it is fixed. **What an aircraft
sent is never posted**, nor any path or address of your station.

## Set it up

1. In Discord: **Edit Channel > Integrations > Webhooks > New Webhook**, then **Copy Webhook URL**.
2. On the station, run `./install_and_upgrade.sh`, answer `n` to "Keep these settings?" and paste the URL at
   **Discord webhook** (`-` for none).
3. Check it with `./scripts/alerts.sh test`: a test message appears in the channel.

`./scripts/alerts.sh status` lists the problems now. **Station alerts** (`discord_alerts`) in Admin > Settings turns the
posts off and leaves the webhook where it is.

**Keep the webhook URL private:** whoever has it can post to your channel. It is kept in files only the station's user
can read and never written to the log. If it leaks, delete the webhook in Discord and make a new one.

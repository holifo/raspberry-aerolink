# Troubleshooting

The state at the top of every page says what the station is doing. The log has more:

```bash
tail -50 /var/log/raspberry-aerolink/output.log
journalctl -u al1-listen -n 50
```

| What you see | What to do |
|---|---|
| **Fault**, "no free RTL-SDR found" | Plug it in; check it with `rtl_test`. If `sdr_device` is set, check the serial number. |
| **Fault**, "usb_claim_interface error -6" | Another program has the dongle. It is tried again by itself, at the latest after 5 minutes. On a first install, reboot once. |
| **Not running** | `sudo systemctl restart al1-listen` and look at the journal. |
| **Paused** for a long time | A satellite pass needs the RTL-SDR. If it also pauses for passes on another one, update Raspberry-Downlink to 1.13.0 or newer ([sharing the receiver](sharing.md)). |
| ACARS doesn't appear on the Live page | It needs a second RTL-SDR that no other project uses. A new one is noticed within 10 minutes, or at once after `sudo systemctl restart al1-listen`. |
| Listening, but no flights | Check the antenna. Try a gain of 30 and of 49.6. Away from airports and air routes, messages can be minutes apart. |
| Flights without type | `~/raspberry-aerolink/scripts/aircraft_update.sh` downloads the aircraft database again. It also happens every week. New aircraft can take a while to be in it. |
| The Live page says the gain is too high or too low | Change `gain` in Admin > Settings a few dB at a time until it says it fits (sign in to see it). It is measured over about 30 seconds. |
| "has heard nothing" in the log | It listened for two hours, not counting satellite passes, without one signal. Check the antenna, its cable and the gain. |
| The Live page has no spectrum | Switch on `live_spectrum`, then run the install again. "without the live spectrum" in the log: the decoder crashed with it and goes on alone; please report it. |
| An aircraft has no **new** mark, or none has | Marks start after the station's first week ([the web panel](webpanel.md#flights)). |
| "Blocked after too many wrong sign-ins" | Wait, or lift the ban in Admin > Security from another address. |
| The map stays grey | The browser can't reach OpenStreetMap's servers. |
| No "Install the app" button | The app and notifications need HTTPS ([settings](settings.md#from-the-internet)). On an iPhone use Share, then "Add to Home Screen". |
| Admin > Analytics or Security shows no countries | `~/raspberry-aerolink/scripts/geoip_update.sh` downloads the country table again. `page_analytics` must be on. |
| No backup appears | Run `~/raspberry-aerolink/scripts/backup.sh` and read what it says ([backups](backups.md)). |
| No alert in Discord | `~/raspberry-aerolink/scripts/alerts.sh test` ([alerts](discord.md)). |
| The admin password is lost | Run `./install_and_upgrade.sh`, answer `n` to "Keep these settings?" and enter a new one. |

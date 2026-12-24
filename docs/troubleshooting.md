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
| **Paused** for a long time | A pass is on, or the pause in [Sharing the receiver](sharing.md#sharing-the-receiver) for Raspberry-Downlink applies. |
| ACARS doesn't appear on the Live page | It needs a second RTL-SDR that no other project uses. A new one is noticed within 10 minutes, or at once after `sudo systemctl restart al1-listen`. |
| Listening, but no flights | Check the antenna. Try a gain of 30 and of 49.6. Away from airports and air routes, messages can be minutes apart. |
| Flights without type and operator | `~/raspberry-aerolink/scripts/aircraft_update.sh` downloads the aircraft database again. |
| The map stays grey | The browser can't reach OpenStreetMap's servers. |
| The admin password is lost | Run `./install_and_upgrade.sh`, answer `n` to "Keep these settings?" and enter a new one. |

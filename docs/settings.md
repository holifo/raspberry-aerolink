# Settings

Change them in the web panel (**Admin > Settings**) or over SSH:

```bash
cd ~/raspberry-aerolink && python3 scripts/tools/settings.py set gain 35 && ./install_and_upgrade.sh -y
```

Your values are kept in `config/settings.local.yml`, over the defaults in `config/settings.yml`.

In the web panel, receiver settings work at once: the listening service restarts by itself. The ones about
ports, HTTPS and the tunnel are saved, but wait for the next `./install_and_upgrade.sh`; the page says which.
The sign-in and the tokens can only be changed over SSH.

## Station

| Setting | Default | |
|---|---|---|
| `station_title` | | The station's name, on every page and in the browser tab. |
| `latitude`, `longitude`, `altitude` | | Decimal degrees (north and east positive) and metres. For the map, distances and coverage. |
| `lang_setting` | `en` | The language for visitors who haven't picked one: `en` `de` `fr` `it` `es` `gr` `cn` `hi` `ar`. |

## Receiver

| Setting | Default | |
|---|---|---|
| `sdr_device` | empty | The RTL-SDR's serial number (`rtl_test` shows it). Empty: Raspberry-SatWX's dongle if it is on this computer, else the first one no other project uses. |
| `gain` | 40 | dB, 0 to 49.6. Lower it near an airport or a strong transmitter. |
| `ppm` | 0 | Frequency correction. |
| `bias_tee` | off | Powers an LNA through the antenna cable. |
| `live_spectrum` | on | The moving spectrum and waterfall on the Live page, for both receivers. It costs a few percent of one processor core. |
| `channels` | empty | Up to 8, in MHz, at most 0.8 MHz apart. Empty: 136.675 136.725 136.775 136.825 136.850 136.875 136.900 136.975. In North America try `136.650 136.700 136.800 136.975`. Each channel costs processor time, heard or not: when Statistics > Messages per channel shows only a few in use after some weeks, name just those (three instead of eight take about 60 % less). |
| `station_id` | empty | A name written into the raw messages: letters, digits, `-` and `_`. |

### A second RTL-SDR for classic ACARS

| Setting | Default | |
|---|---|---|
| `acars_sdr_device` | empty | The second RTL-SDR's serial number. Empty: the first one that is free, if there is one. `off`: none. |
| `acars_gain`, `acars_ppm`, `acars_bias_tee` | 40, 0, off | The same as above, for this RTL-SDR. |
| `acars_channels` | empty | Up to 8, in MHz, at most 2 MHz apart. Empty: 131.525 131.550 131.725 131.825. In North America try `130.025 130.450 131.125 131.550`. |

Both decoders run at the same time and their messages join the same flights. Classic ACARS sends the
aircraft's registration but not its ICAO address, which is looked up in the aircraft database.

Give the two RTL-SDRs different serial numbers, or the automatic choice may swap them after a restart:
unplug one and run `rtl_eeprom -s 00000002` for the other.

**Raspberry-SatWX's dongle is never used for ACARS**, not even when you name it: between the
passes it is only lent for VDL2. Gain is easiest to set on the **Live** page: aim for the most dB above
the noise, not for the strongest signal. Signed in, that page also says when the gain is too high or too low.

## Messages

| Setting | Default | |
|---|---|---|
| `messages_public` | off | Lets everyone read the messages. See [Messages and privacy](messages.md). |
| `keep_days` | 30 | Messages and raw files are deleted after this. Flights, positions and statistics stay. |

## Web panel

| Setting | Default | |
|---|---|---|
| `web_port` | 80 | The install suggests a free one when another web site has it. |
| `web_server_name` | | The station's host name. |
| `web_datetime_format` | `d/m/Y H:i:s` | As in PHP's `date()`. |
| `enable_non_tls` | on | Plain HTTP. |
| `enable_tls`, `web_tls_port` | off, 443 | HTTPS with your own certificate, in `/etc/letsencrypt/live/<web_server_name>/`. |
| `admin_username`, `admin_password` | `admin`, empty | Over SSH only. Nobody can sign in while the password is empty. |

## Discord

| Setting | Default | |
|---|---|---|
| `discord_webhook` | empty | The channel the [alerts](discord.md) go to. A password: over SSH only. |
| `discord_alerts` | on | Post when the station needs a look, and when it is fine again. |
| `watch_aircraft` | empty | Post when one of these [aircraft](discord.md#aircraft-to-look-out-for) is heard: `SX-DVG, A388, Emirates, military, SX-*`. |

## Housekeeping

| Setting | Default | |
|---|---|---|
| `page_analytics` | on | Counts the public pages' views for Admin > Analytics, without keeping addresses. Also needed for the countries on Admin > Security. |
| `aircraft_photos` | on | A [photo](webpanel.md#flights) of the aircraft on a flight's page, from airport-data.com, which gets the aircraft's registration. |
| `backup_dir` | empty | The folder of a USB stick or network share for the nightly [backup](backups.md). |
| `backup_keep` | 7 | How many backups stay. |
| `update_check` | on | Looks for a newer version on GitHub once a day. Nothing is installed by itself. |
| `log_level` | `INFO` | `DEBUG`, `INFO`, `WARN` or `ERROR`. |

## From the internet

- **Cloudflare Tunnel** (`cloudflare_tunnel`): visitors come through Cloudflare, your address stays
  hidden and no router port is opened. `quick` gives a random address to try it; `named` uses your own
  domain. For a named tunnel, point its public hostname to `http://localhost:PORT` (the web panel's
  port) in Cloudflare's dashboard, set `cloudflare_hostname` to that name and give its token
  (`cloudflare_token`) to the install.
- **HTTPS through DuckDNS** (`tls_auto`): the install gets and renews a free certificate for your
  `xxx.duckdns.org` name. It needs `web_server_name`, `letsencrypt_email` and `duckdns_token`; set
  `tls_public_port` when your router forwards another port to it.

`lock_admin_page: false` turns the sign-in off. **Everyone who reaches the web panel can then change the
settings and read the messages.**

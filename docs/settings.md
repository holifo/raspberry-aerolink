# Settings

Change them in the web panel (**Admin > Settings**) or over SSH:

```bash
cd ~/raspberry-aerolink && python3 scripts/tools/settings.py set gain 35 && ./install_and_upgrade.sh -y
```

Your values are kept in `config/settings.local.yml`, over the defaults in `config/settings.yml`.

## Receiver

| Setting | Default | |
|---|---|---|
| `sdr_device` | empty | The RTL-SDR's serial number (`rtl_test` shows it). Empty: Raspberry-SatWX's dongle if it is on this Pi, else the first one no other project uses. |
| `gain` | 40 | dB, 0 to 49.6. Lower it near an airport or a strong transmitter. |
| `ppm` | 0 | Frequency correction. |
| `bias_tee` | off | Powers an LNA through the antenna cable. |
| `live_spectrum` | on | The moving spectrum and waterfall on the Live page, for both receivers. It costs a few percent of one processor core. |
| `channels` | empty | Up to 8, in MHz, at most 0.8 MHz apart. Empty: 136.675 136.725 136.775 136.825 136.850 136.875 136.900 136.975. In North America try `136.650 136.700 136.800 136.975`. |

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

**Raspberry-SatWX's dongle is never used for ACARS**, not even when you name it: SatWX can only end
the VDL2 decoder before a pass. Gain is easiest to set on the **Live** page: aim for the most dB above
the noise, not for the strongest signal.

## Messages

| Setting | Default | |
|---|---|---|
| `messages_public` | off | Lets everyone read the messages. See [Messages and privacy](messages.md). |
| `keep_days` | 30 | Messages and raw files are deleted after this. Flights, positions and statistics stay. |

## From the internet

- **Cloudflare Tunnel** (`cloudflare_tunnel`): visitors come through Cloudflare, your address stays
  hidden and no router port is opened. `quick` gives a random address to try it; `named` uses your own
  domain. For a named tunnel, point its public hostname to `http://localhost:PORT` (the web panel's
  port) in Cloudflare's dashboard and give its token to the install.
- **HTTPS through DuckDNS** (`tls_auto`): the install gets and renews a free certificate for your
  `xxx.duckdns.org` name.

`lock_admin_page: false` turns the sign-in off. **Everyone who reaches the web panel can then change the
settings and read the messages.**

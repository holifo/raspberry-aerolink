# Sharing the receiver

On one Pi, Raspberry-AeroLink, Raspberry-SatWX and Raspberry-Downlink meet in `~/.ground-station`.
Satellite passes always come first.

```
      13:58:00            14:00:00                 14:15:00     14:15:30
 ─────────┼───────────────────┼────────────────────────┼────────────┼─────────
 AeroLink │ lets go           │                        │            │ listens again
 SatWX    │                   │ records the pass ──────┤            │
```

| File | Written by | What AeroLink does |
|---|---|---|
| `satwx-passes.json` | SatWX | Lets go 2 minutes before a pass on the same dongle, listens again 30 s after it |
| `satwx-live.json` | SatWX | Lets go within a second or two if a pass wasn't in the list |
| `satwx-scan.json` | SatWX 1.8.0 | Lets go for a band scan, self-test or gain sweep |
| `downlink-passes.json` | Downlink | Lets go for its passes when they use the same dongle |
| `holds/<pid>` | whoever borrowed a dongle | AeroLink writes `<index> <serial> aerolink` while it listens |

**Use Raspberry-SatWX 1.8.0 or newer.** AeroLink lets go by itself, and from 1.8.0 SatWX also ends its
decoder if it is still there when a pass starts.

Each RTL-SDR is handled by itself: with two, a pass on one leaves the other listening. The one for
classic ACARS is never SatWX's ([Settings](settings.md)).

With a dongle of its own (`sdr_device`), AeroLink never pauses.

**With Raspberry-Downlink 1.13.0 or newer**, AeroLink pauses only for the passes that use its dongle: a
70 cm satellite doesn't stop it on the 2 m one. An older Downlink doesn't say which dongle a pass uses, so
AeroLink pauses for all of them when the dongle is one of Downlink's, or borrowed by it
(`sdr_2m_device: meteor`).

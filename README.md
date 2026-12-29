# Proxmotion QNAP

An optional, read-only extension for [Proxmotion](https://github.com/proxmotion-devs/proxmotion) that shows the health of QNAP NAS devices next to the servers whose backups they hold. It needs panel 1.1.0 or newer (extension contract 1.0).

**On 2026-12-30 the extension signed in to a real TS-431P running QTS 5.2.11 and read its status.**

## What it reads

- **System**: the overall health QTS reports, model, serial number, firmware, name, uptime, processor and memory use.
- **Disks**: bay, model, serial number, capacity, SMART state and temperature against the limits set on the NAS. Installed disks and empty bays are counted.
- **Storage pools** (QTS versions that offer them): state and use, with the limit set on the NAS.
- **Volumes**: RAID level, disks, state, the progress of a running rebuild or check, used and free space. You choose the percentage at which a filling volume becomes a warning (90 by default); from 98 % on it is critical.
- **Temperatures, fans, power supplies** where the model reports them.
- **Network ports** show the link speed and the highest speed each connected physical port supports. A port capable of 1000 Mbit/s or more shows a warning if its link speed is above zero and below 1000 Mbit/s. A 10 Gbit/s port connected at 1000 Mbit/s is fine. If QTS does not provide the network page, the panel shows only the highest speed and gives no speed warning.

What the NAS does not report is left out, never shown as 0. These cases stay apart:

| Case | What the panel shows |
|---|---|
| Healthy | The part, with its last figures |
| Missing: a disk or volume was there and is no longer reported | A warning on the part for 7 days, with the time it went missing. A disk that was replaced or put into another bay is not missing. |
| Stale: the NAS did not give the part this time | The part as it was last read, with that time, as *Unknown*. A warning or fault stays for a day. |
| Unsupported: this QTS does not have the part | *Not offered by this QTS* under *Reading* |

Temperatures, used and free space, pool use and rebuild progress are kept as history by the panel.

## Models and firmware

The support dates are from QNAP's [product support status](https://www.qnap.com/en/product/status) as of 2026-12-29. Look there again before you rely on them.

| Model | Newest QTS | Security updates | This extension |
|---|---|---|---|
| TS-431 (the original) | 4.3.6 | ended 2021-12-31 | Written for it, not tried. Keep it off every network that customers or the internet reach. |
| TS-431+ | listed for [5.2.12](https://www.qnap.com/en-us/release-notes/qts/5.2.12.3715/20261216) | limited | Should answer the same pages, not tried |
| TS-431P | 5.2 | ended 2023-12-31 | Tested with QTS 5.2.11 on 2026-12-30 (fixture `ts431p-5.2`) |
| TS-431P2 | 5.2 | ended 2024-12-31 | Should answer the same pages, not tried |
| TS-431K, TS-431P3 | 5.2 | until 2027-12-31 | Should answer the same pages, not tried |
| Other models with QTS | see QNAP | see QNAP | Not looked at |
| QuTS hero, QES | | | Not supported |

The three names TS-431, TS-431+ and TS-431P are different devices with different processors, so a result on one says nothing certain about the others. If you try one, please open an issue with the model, the QTS version and what was missing.

## What it sends

The extension signs in, reads six status pages of the web interface and signs out. It also requests details for up to eight storage pools. [extension.json](extension.json) lists every allowed request. When you upgrade to 0.3.0, the panel asks once more for approval to read the network page.

The panel sends the requests itself, only to the address you enter, with the TLS key you confirmed. The extension never sees the password. It cannot change settings, install updates, restart the NAS or modify files.

## Setup

1. Turn on **HTTPS** for the web interface: *Control Panel → System → General Settings → System Administration*. Keep it on the management network, not on the internet.
2. Create an account of its own for the panel. QTS shows the system status to administrators, so the account has to be in the *administrators* group. Limit where it may sign in from with *Control Panel → Security → Allow/Deny List*, give it no shared folders, and leave 2-step verification off for this account only.
3. In the panel, open *Extensions*, install the package, then add the NAS with its address, the HTTPS port (443 by default) and the account. Compare the TLS fingerprint before you confirm it.

Devices are read every 5 minutes. Each reading opens a session on the NAS and closes it again.

## Limits

- Not covered: QuTS hero pools, expansion units, snapshots and the jobs of backup applications on the NAS. SNMP is not used, as extensions speak only HTTP.
- QNAP does not document the numbers QTS gives as volume states. 0 is ready. -7 (ready, in a storage pool), -5 (degraded) and -4 (error) are taken from another open-source client, [qnap-cli](https://docs.rs/crate/qnap/latest), which was tried on a NAS with QTS 5.2. Every other number is shown as a warning with its code. For storage pools only 0 is known.
- QTS offers no documented page for the members of a RAID group, so the disks of a volume are shown as the NAS lists them.
- SMART is the state QTS gives for each disk, not the single counters.
- Very old QTS versions that accept a sign-in only in the address of a page are refused, because the password would end up in logs.

## Development

```
php tests/run.php <panel>/panel/resources/extensions/runtime.php
php artisan extensions:check <this directory> --recorded=<this directory>/fixtures/ts431.json
```

The fixtures hold no answers of real devices; `ts431p-5.2` keeps the form of real ones with invented names and numbers. Please remove serial numbers, names and addresses before sending one in an issue.

Further plans: [monitoring and backups](PLAN.md), [events and phones](EVENTS.md), [roadmap](ROADMAP.md).

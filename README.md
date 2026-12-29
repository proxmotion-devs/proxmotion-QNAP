# Proxmotion QNAP

An optional, read-only extension for [Proxmotion](https://github.com/proxmotion-devs/proxmotion) that shows the health of QNAP NAS devices next to the servers whose backups they hold. It needs panel 1.1.0 or newer (extension contract 1.0).

**Written from public documentation and tested with made-up answers in the shape QTS uses. It has not been tried on a real NAS yet.**

## What it reads

- **System**: the overall health QTS reports, model, serial number, firmware, name, uptime, processor and memory use.
- **Disks**: bay, model, serial number, capacity, SMART state and temperature against the limits set on the NAS. Empty bays are left out.
- **Volumes**: RAID level, disks, state, used and free space. You choose the percentage at which a filling volume becomes a warning (90 by default); from 98 % on it is critical.
- **Temperatures, fans, power supplies** where the model reports them, and the connected network ports.

What the NAS does not report is left out, never shown as 0. When a part does not answer, the reading says so.

## What it sends

Only what [extension.json](extension.json) lists: signing in and out, and four status pages of the web interface. The panel sends the requests itself, only to the address you enter, with the TLS key you confirmed. The extension never sees the password. It changes nothing on the NAS: no settings, no updates, no restarts, no files.

## Setup

1. Turn on **HTTPS** for the web interface: *Control Panel → System → General Settings → System Administration*. Keep it on the management network, not on the internet.
2. Create an account of its own for the panel. QTS shows the system status to administrators, so the account has to be in the *administrators* group. Limit where it may sign in from with *Control Panel → Security → Allow/Deny List*, give it no shared folders, and leave 2-step verification off for this account only.
3. In the panel, open *Extensions*, install the package, then add the NAS with its address, the HTTPS port (443 by default) and the account. Compare the TLS fingerprint before you confirm it.

Devices are read every 5 minutes. Each reading opens a session on the NAS and closes it again.

## Limits

- Not covered: QuTS hero pools, expansion units, snapshots and the jobs of backup applications on the NAS. SNMP is not used, as extensions speak only HTTP.
- QTS gives volume states as numbers. 0 is the normal state; every other number is shown as a warning with its code.
- Very old QTS versions that accept a sign-in only in the address of a page are refused, because the password would end up in logs.

## Development

```
php tests/run.php <panel>/panel/resources/extensions/runtime.php
php artisan extensions:check <this directory> --recorded=<this directory>/fixtures/ts431.json
```

The fixtures hold no answers of real devices. Please remove serial numbers, names and addresses before sending one in an issue.

Further plans: [monitoring and backups](PLAN.md), [events and phones](EVENTS.md), [roadmap](ROADMAP.md).

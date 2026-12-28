# Monitoring and backup design

## Device inventory

Link an optional NAS record to a site, responsible administrators and one or more Proxmox storage destinations. Use stable identifiers so a renamed share or node retains its history. A shared NAS counts once across nodes. Keep the module independently versioned and allow the core panel to work when it is disabled.

Start with read-only polling of the web interface over HTTPS on a private management network. SNMP is left out: extensions of the panel speak only HTTP. Check the device MIB and supported vendor interfaces before enabling each metric. Keep credentials encrypted and out of logs and browser responses. No SSH, public NAS exposure, storage changes or automatic repairs.

## Staff view

Show model, firmware, uptime, last contact, capacity, RAID state and rebuild progress when available. Show each bay's presence, disk health, SMART summary and temperature in °C where exposed. Keep missing, unsupported, stale and healthy states distinct. Label the last sample time. Provide Turkish and English views.

## Backup evidence

| Workload | Primary evidence | Independent check |
| --- | --- | --- |
| VM backup to a QNAP share | Proxmox job result via the panel | Archive inventory on the mapped destination |
| NAS replication or backup | Compatible QNAP job history or supported event source | Destination evidence if available |
| Future panel database backup | Panel backup job result | Integrity check and isolated restore drill |

Track last attempt, last success, archive presence and last successful restore test separately. A recent file alone cannot prove job success. If job history is unavailable, show unknown. Map source, destination, schedule, timezone and grace period per job. Alert on failure or overdue success. Keep the previous success visible after a failed attempt. Suppress misleading missing-file alarms when inventory is unreachable.

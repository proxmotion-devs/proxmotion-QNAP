# Pilot and release criteria

| Phase | Scope | Exit criteria |
| --- | --- | --- |
| M0 | Original TS-431 inventory | Record exact QTS build, available MIB fields, backup applications and phone pairing support. Do not assume TS-431P or TS-431+ compatibility. |
| M1 | Read-only dashboard | Compare bay readings, RAID and capacity against QTS. Simulate missing sensors and lost connectivity. |
| M2 | Backup history | Match a successful test VM backup to its archive. Replay failed, late and missing archive cases. Verify a restore in isolation. |
| M3 | Notifications | Test a paired phone where supported and panel fallback separately. Replay duplicate events, an outage and recovery. Confirm only assigned recipients receive alerts. |
| M4 | Shared incident view | Confirm core and IPMI events correlate without conflating devices. Check restart recovery, access control, localization and module removal. |

Use synthetic fixtures for automated checks. Run physical checks only on an approved lab setup with disposable data. Never induce disk failure on a live array. Publish a sanitized model and firmware compatibility matrix before promising support. No release date is committed.

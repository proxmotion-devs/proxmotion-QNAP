# Event synchronization and mobile delivery

Propose a shared incident format for core, IPMI and QNAP. Include site, device, component, source, condition, severity, event ID, observed time and received time in UTC. Keep each source authoritative for its own observations.

1. Poll in background with bounded retries. Accept supported vendor events for earlier warning. Reconcile with periodic snapshots after missed events or restarts.
2. Deduplicate repeated observations by device, component and condition. Ignore older state changes. Correlate a NAS outage with affected jobs while retaining each job result.
3. Open one incident, notify assigned owners, record delivery attempts and escalate on persistent failure. Acknowledgement silences reminders. Only fresh evidence clears the condition and triggers one recovery message.
4. When the NAS stops responding, mark telemetry stale and let the panel send an independent outage alert. A panel outage requires a separate delivery path.

## Phone channels

Where compatible, pair the owner's Qmanager app through QTS Notification Center for native NAS push. Test delivery on the actual phone. Native delivery and acknowledgement remain independent unless a supported interface proves otherwise. Assign each alert class a preferred sender to limit duplicate notifications.

Offer opt-in Telegram and email through the panel for backup deadlines, NAS outages and cross-module incidents. Verify recipient ownership and staff permissions. Include a device alias, condition, time and authenticated panel link. Exclude credentials, customer data and backup files. Track accepted delivery separately from human acknowledgement.

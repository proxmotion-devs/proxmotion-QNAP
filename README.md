# Proxmotion QNAP

Planning only. An optional staff module for monitoring QNAP backup destinations alongside [Proxmotion](https://github.com/proxmotion-devs/proxmotion) and [Proxmotion IPMI](https://github.com/proxmotion-devs/proxmotion-IPMI). No agent, installer or working integration is included.

Start with one original TS-431. Operators should be able to answer three questions from the panel. Is the NAS healthy? Which backups are overdue? Has the device owner been notified?

- [Monitoring and backup design](PLAN.md)
- [Event synchronization and mobile delivery](EVENTS.md)
- [Pilot and release criteria](ROADMAP.md)

## Manufacturer references

Check the installed firmware against the [TS-431 specifications](https://www.qnap.com/en/product/ts-431/specs/software/software), [QNAP SNMP guidance](https://www.qnap.com/en/how-to/faq/article/how-to-get-the-list-of-messages-send-by-the-snmp-server) and [Notification Center guide](https://www.qnap.com/en/how-to/tutorial/article/notification-center-quick-start-guide). Record verified capabilities per device. Never publish real device addresses, identifiers, credentials or backup contents.

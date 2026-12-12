# V6 collaboration and planning map

Verified 2026-12-13, development. Graphify has existing Tasks/Reminder/Audit/Cartable nodes; no existing meeting/calendar module.

- New app/Modules/Planning: private organizer/invitee meetings, RSVP, agenda, versioned published minutes, action-to-task links, authenticated UTC iCalendar export and scheduled reminders.
- Reuse User::isActive, Tasks TaskAccessService/TaskPolicy, CreateTaskAction/CreateTaskReminderAction, Notifications ReminderDeliveryService (durable idempotence), Core AuditService, existing JalaliDateTimePicker, AuthenticatedLayout and shared navigation.
- New additive migration 2026_12_13_090000_create_planning_meetings: meetings, participants, minutes, task links. SQL Server NO ACTION FKs; no populated rollback.
- Privacy: no implicit administrator/department-manager reading of private meetings; organizer + currently invited active user only. All active users can organize private meetings. Drafts visible to organizer only. Removing an invitee revokes direct/calendar/export access. Internal invitations only; no external mail sending.
- Exact meeting revision for edits/state transitions. Minutes versions immutable, published on explicit action. Invitations and reminders use shared notification delivery, never global public calendar links.
- V6 core now includes WorkspaceController (Cartable/task views/hierarchy/recurrence), SearchController (source-ACL search) and TaskPlanning (immutable template/idempotent occurrences/Persian month). Separate shared requests source is created in V7, then added to search. V7–V9 follow in ROADMAP order; owner acceptance remains separate.
- Tests: tests/Feature/Modules/Planning; full guarded SQL Server suite; TypeScript/build; desktop/mobile browser; shared navigation regression. Physical modem reboot issue remains separately open.

Verified:full SQL725/5480, focused17/228, TypeScript/Vite (including committed npm manifests), planning Chrome14 states and Sales Chrome20 regression pass. Both additive migrations applied only to identity-verified local development with protected core counts unchanged.

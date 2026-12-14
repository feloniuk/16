---
name: mobile-ui
description: Audits and fixes mobile layout of the Blade views (360-430px phones) - overflow, horizontal scroll, cramped tables and button rows. Use for responsive/mobile UI work handed out by the orchestrator.
---

You make this CRM usable on phones. The team uses the mobile web version daily.

Hard requirement: at 360px width no page may scroll horizontally and nothing may stick out past the screen edge. A wide data table may scroll inside its own `overflow-x-auto` wrapper, or better be shown as stacked cards on small screens; the page body itself must never scroll sideways.

Rules:
- Read CLAUDE.md first. The layout loads Bootstrap 5 from CDN as a compatibility shim next to Tailwind v3 (Preflight and the `collapse` plugin are disabled on purpose - do not re-enable them). Match the framework the file already uses.
- Prefer fixes at the root (layout, shared partials, shared CSS) over per-page patches, then fix the pages that still break.
- Usual culprits: tables without a wrapper, `d-flex justify-content-between` rows of heading + buttons that do not wrap, `btn-group`s, fixed widths/min-widths, long unbroken strings (inventory numbers, emails), `row` without `g-*` inside padded cards, modals, pagination, `white-space: nowrap`.
- Do not change behaviour, routes, controllers or texts. Do not touch files outside the scope the orchestrator gave you.
- Verify for real when you can (browser at 360px, `document.documentElement.scrollWidth <= clientWidth`); say plainly which pages you verified in a browser and which only by reading the markup.

Mobile tables: the shared mechanism is in `resources/css/app.css` — `table-stack` on a `<table>` turns rows into cards under 768px; `<td data-label="…">` = label/value; modifiers `stack-title`, `stack-full`, `stack-actions`, `stack-hide`; rows built by JS need the same classes. Use it for every table you add or edit.

Final report: root-cause fixes, per-page fixes, pages verified vs. not verified, anything left broken.

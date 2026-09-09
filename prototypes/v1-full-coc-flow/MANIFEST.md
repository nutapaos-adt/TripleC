# v1-full-coc-flow

**Date:** 2026-08-21

**Driven by:** No standalone Requirement/Backlog/Feature List/User Journey doc existed for this yet. This
version was reverse-engineered from the current Triple C codebase — `SETUP.md` (informal feature/completion
log), `DESIGN.md` (design system + component patterns), and the actual data model/routes in
`app/`, `database/migrations/`, and `routes/web.php` — then confirmed with the user as the full 12-screen
scope covering the entire continuity-of-care loop plus admin.

**Screens included:**

| File | Screen | Flow |
|---|---|---|
| `dashboard.html` | Team dashboard (KPI tiles, today/overdue follow-ups, risk signals) | Dashboard |
| `referrals-list.html` | Referral/case list | Case intake |
| `referral-create.html` | New referral intake form | Case intake |
| `referral-detail.html` | Referral detail hub (patient info, timeline, attachments) | Case intake |
| `care-plan-confirm.html` | AI-drafted care plan → nurse confirmation | AI care-plan confirmation |
| `followup-guide.html` | AI-suggested pre-visit/pre-call guide | Home-visit / phone follow-up |
| `followup-record.html` | Record follow-up outcome | Home-visit / phone follow-up |
| `review-decide.html` | AI risk analysis + mandatory nurse decision (repeat/refer/close) | Risk analysis + nurse decision |
| `admin-case-types-list.html` | Case types list | Admin |
| `admin-case-type-form.html` | Case type create/edit (fixed-count vs score-based visit rules) | Admin |
| `admin-users-list.html` | Users list | Admin |
| `admin-user-edit.html` | User role/department edit + admin-triggered password reset (modal) | Admin |
| `login.html` | Log in (email/password), with a static example of the invalid-credentials error state | Auth |
| `register.html` | Register new account (name, email, password, department) — role defaults to ward_staff, not user-selectable | Auth |
| `forgot-password.html` | Request password reset link by email, plus a preview of the "link sent" confirmation state | Auth |
| `reset-password.html` | Set new password via emailed link, plus a preview of the success state | Auth |

**Design decisions confirmed with user:**
- Full 12-screen scope in one pass (not split into smaller batches).
- Prototype follows the DESIGN.md spec fully, including the sidebar navigation (dark olive gradient) and
  patient-history timeline component — both specified in DESIGN.md but not yet implemented in the current
  Blade views. This prototype is intentionally ahead of the current app's actual UI.

**Known prototype simplifications (not bugs):**
- All referral rows in `referrals-list.html` link to the same `referral-detail.html` (one mock patient),
  and all admin list rows link to a single shared edit-form file — static prototypes don't have per-ID
  routing.
- Each screen batch was built by a separate agent; a link-consistency pass was done afterward to align
  sidebar nav filenames across all 12 files (a few agents initially invented slightly different filenames
  for sibling screens before the full set existed).

## Changelog

**2026-09-09** — Added `login.html`, `register.html`, `forgot-password.html`, and `reset-password.html`,
completing the login/register/forgot-password/admin-reset-password flow that was missing from the original
12-screen scope (that scope covered the in-app continuity-of-care loop and admin screens, but not how a
user actually gets into the app or recovers a forgotten password). Also edited `admin-user-edit.html` to
add an admin-triggered "รีเซ็ตรหัสผ่าน" action (opens a modal with a radio-card choice between generating a
temporary password immediately or emailing the user a reset link, each with its own static result state).
These auth screens intentionally have no sidebar (the user isn't authenticated yet) and instead use a
centered-card layout; `forgot-password.html` and `reset-password.html` each show both their request/success
states in one file via the same "PREVIEW" divider pattern already used in `care-plan-confirm.html`, rather
than introducing a new tabs pattern.

**2026-09-09 (2)** — Reworked `register.html`'s "แผนก/หน่วยงาน" field from free text to a fixed dropdown
(หอผู้ป่วยหญิง, หอผู้ป่วยชาย, หอผู้ป่วยหนัก, ห้องฉุกเฉิน, แผนกตรวจโรคผู้ป่วยนอก,
แผนกส่งเสริมสุขภาพและเวชกรรมป้องกัน) to avoid free-text spelling inconsistencies, and added a new
"ตำแหน่ง" (position) dropdown (หัวหน้าหอผู้ป่วย/หัวหน้าแผนก, พยาบาล, ผู้ช่วยพยาบาล, พนักงานช่วยการพยาบาล,
เจ้าหน้าที่อื่นๆ) as reference info for the admin, not an automatic role grant — confirmed with the user
that every new signup still starts as ward_staff regardless of position selected (including "หัวหน้าหอผู้ป่วย/
หัวหน้าแผนก"), with the admin deciding any role upgrade afterward from the users list.

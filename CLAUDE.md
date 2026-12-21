# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this repository is

A runnable **Laravel 12** app (framework scaffolding, `artisan`, `composer.json`, `phpunit.xml`, `.env.example`
are all tracked). Standard commands: `php artisan serve` (single-threaded — a page that triggers the AI
analysis blocks every other request until Ollama answers, ~85–200 s), `php artisan migrate`,
`php artisan tinker`, `php artisan test` (≈398 feature/unit tests, SQLite in-memory — keep the suite green).
Local dev uses SQLite; the demo user seeds are in `database/seeders/DemoUserSeeder.php` (fictional data only).
[SETUP.md](SETUP.md) documents the original from-scratch scaffolding steps (historical).

**Production** (https://triplec.chiraprawat.com) is shared hosting reached only by **FTP/WinSCP + phpMyAdmin —
no SSH, no artisan.** Consequences that shape every change:
- DB changes can't be migrated there: give the user the **SQL in chat** (never in deploy folders), and make code
  degrade gracefully while the new tables/columns are absent via `…Supported()` static Schema checks
  (pattern: `Referral::closeReasonSupported()`, `HealthFacility::supported()`,
  `FollowUpRecord::referFacilitySupported()`). Index key length is limited to 1000 bytes on that MySQL
  (utf8mb4) — keep indexed varchar columns short; the host account can't read `information_schema`
  (use `SHOW COLUMNS`/`SHOW TABLES` to verify).
- Releases are hand-built upload folders `deploy/upload-YYYYMMDDx-<name>/2_ไปที่_triplec/<same paths as repo>` +
  `README_วิธีอัป.txt` (`deploy/` is gitignored). After uploading, the user deletes every `*.php` in
  `/triplec/storage/framework/views/`. A later folder that includes the earlier one's files supersedes it.

## What the app does

**Chira Continuity Care (Triple C)** is a continuity-of-care system for a Thai hospital's home-visit/
follow-up team, replacing the discontinued national "Thai COC" system. The end-to-end loop (see SETUP.md's
closing summary) is:

รับเคส (intake) → AI สรุปข้อมูล → พยาบาลตรวจสอบ/ยืนยันแผนดูแล → สร้างกำหนดการติดตามอัตโนมัติ →
เยี่ยมบ้าน/โทรติดตาม → บันทึกผล → AI วิเคราะห์ความเสี่ยง →
**พยาบาลยืนยันการตัดสินใจเสมอ 100%** (ติดตามซ้ำ / ส่งต่อ / ปิดเคส) → สร้างกำหนดการถัดไปอัตโนมัติ หรือปิดเคส

### The one rule that governs every AI-touching feature

**Human-in-the-loop is non-negotiable** (DESIGN.md §4.1). `AiService` only ever produces a *draft*
(`ai_summary`, `ai_analysis`) — nothing it returns is committed to a decision-bearing
field until a nurse explicitly reviews/edits and confirms it (`confirmed_summary`, `nurse_decision`, etc.).
When touching any AI-adjacent controller/view, preserve this separation — never wire an AI response directly
into a field that drives scheduling or case status.

### Roles

Defined as constants on `App\Models\User` (`ROLE_WARD_STAFF` / `ROLE_HOME_VISIT_TEAM` / `ROLE_ADMIN`,
column `role`, default `ward_staff` for new signups). Enforced via the `role` middleware alias
(`App\Http\Middleware\EnsureUserHasRole::handle`, usage: `->middleware('role:admin,home_visit_team')`) —
only `admin` can reach the `/admin/*` routes.

**ER Refer-out module** (`/er-refers`, `ErReferController` / `ErReferService` / models `ErRefer` + `ErReferCall`): a
separate module (not a Referral case type) where the emergency-room nurse records patients referred *out* to another
hospital and phones the destination to follow up. Access = `admin` or a `ward_staff` whose ward is `ห้องฉุกเฉิน`
(`User::canUseErRefer()`, middleware `EnsureCanUseErRefer`); ER users also lose the "บันทึกการเยี่ยมบ้าน" menu item.
Rules (single source: `ErRefer` + `ErReferService`): follow-up #1 due within **48 h** of `referred_at`; follow-up #2
exists **only for `patient_status = military`** and its date is picked by the nurse (no criteria defined yet — never
auto-overdue); "ติดต่อไม่ได้" is a `retry` call that never advances the sequence; "forward to home visit" is allowed only
for in-area, discharged (not died), fully-followed-up, not-yet-forwarded cases and merely creates a `pending_review`
Referral with source = ER — the home-visit nurse still confirms the plan. No AI is used. Production needs the SQL for
`er_refers`, `er_refer_calls` and widening `referrals.patient_status` (new values `military_pensioner`,
`military_pensioner_family`); pages degrade via `ErRefer::supported()` / `Referral::patientStatusWidened()` until then.
Design reference: `prototypes/v8-er-refer-out/` and `docs/design/ER_REFER_OUT_VIEW_CONTRACT.md`.

### Core data flow / model relationships

`Referral` is the central "case" entity, tying together:
- `Patient` (demographics, `zone` enum `in_area`/`out_area`, resolved by `ZoneResolver` against
  `config/catchment.php`'s `in_area_sub_districts` list — falls back to manual selection if that list is
  empty)
- `CaseType` → `VisitRule` (one active rule per case type; `rule_type` is `fixed_count` — N visits every
  fixed interval — or `score_based` — interval looked up from a JSON `score_rules` table of
  `{min, max, interval_days, label}` ranges, driven by PPS Score for Palliative Care)
- `FollowUpPlan` (a scheduled visit/call; `plan_number` sequence) → `FollowUpRecord` (the recorded outcome;
  `next_follow_up_plan_id` self-links to whatever plan gets generated after a nurse decision)
- `ReferralAttachment` (private-disk-only file uploads, never public; download gated through
  `ReferralController::downloadAttachment`)

`App\Services\VisitPlanService` owns all scheduling logic and is the one place that knows how
`fixed_count` vs `score_based` rules translate into `FollowUpPlan` rows:
- `generateInitialPlans()` — fixed_count creates every visit up front; score_based creates only plan #1
  (later intervals depend on a PPS Score that doesn't exist yet). If a referral's case type has no active
  `VisitRule` at all, plan #1 is still created (capped per the deadline rule below); a `severity_group`
  of `red` with no matching rule then falls back to automatic monthly-interval plans once
  `generateNextPlan()` starts being called (see below) — this still only fires from an explicit nurse
  decision, never unattended.
- `generateNextPlan()` — called after a nurse decision of "repeat"/"refer"; no-ops if an upcoming
  `scheduled` plan already exists (the fixed_count case, pre-generated). For a `severity_group=red`
  referral with no active `VisitRule`, generates a new plan every ~30 days indefinitely.
- `cancelRemainingPlans()` — called on "close"; cancels all still-`scheduled` plans.
- **First-visit deadline cap** — plan #1's due date is capped to `min(now + rule-derived interval, referral
  created_at + severity deadline)` (the deadline is counted from the **referral date**, matching the monthly
  report's timeliness): green ≤30 days / yellow ≤14 days / red ≤5 days (palliative has no cap, since PPS Score
  already governs its interval). This cap applies to plan #1 only — for `fixed_count` rules, plan #2
  onward use the rule's raw `fixed_interval_days * plan_number` uncapped, not chained off the
  (possibly-shortened) plan #1 date. This is a deliberate, confirmed choice, not a bug.

**Decision "refer" = referral to a health facility (ส่งต่อสถานพยาบาล).** The nurse picks the facility on the
decision page (`follow-up/_refer-facility*.blade.php`): suggestions come from `HealthFacilityFinder` (registry
`health_facilities` — 671 MOPH-hcode rows for health region 3, `database/data/health_facilities_r3.csv`,
auto-imported on first use when the table is empty; same sub-district first, then district hospitals), a search box
(`GET /health-facilities/search`), or a typed name. **AI is never used to find facilities** (hallucination + PHI).
Confirming a refer (when `FollowUpRecord::referFacilitySupported()`) ends our follow-up: remaining plans cancelled,
referral `status=closed`, `close_reason='referred'`; `FollowUpRecord::endsFollowUp()` is the single test for
"this decision ended the case" (`close`, or `refer` with a facility). Old `refer` records without a facility keep
the legacy meaning. `follow_up_records.refer_facility_{code,name,phone}` store the choice; the optional phone is
remembered on `health_facilities.phone` and pre-filled next time (the registry itself has no phone numbers).
Admin amend can flip refer↔repeat (reopens the case and requires a next date). Shared validation lives in
`App\Http\Requests\Concerns\HasReferFacility`.

`App\Services\AiService` is the only thing that talks to the LLM (self-hosted Ollama over HTTP,
`config/ai.php` → `OLLAMA_URL`/`OLLAMA_MODEL`/`OLLAMA_TIMEOUT`). **The Ollama URL must always be an
intranet address** — patient data (PHI) must never leave the hospital network, so never point this at a
public/cloud endpoint. Its two methods (`summarizeReferral`, `analyzeFollowUpRecord`) each build a
Thai prompt demanding a strict-JSON response and parse it via
`parseJsonResponse()`, which sets `parse_error: true` and preserves `raw_response` if the model didn't
return valid JSON — callers/views must handle that fallback state rather than assuming AI output always
parses.

### Routes → controllers

See [routes/web.php](routes/web.php) for the full map. Key groupings: `referrals.*` (intake + care-plan
confirm, `ReferralController`), `follow-up-plans.*` (record/review/decision, `FollowUpController`),
`admin.case-types.*` / `admin.users.*` (gated by `role:admin`, under `Admin\CaseTypeController` /
`Admin\UserController`).

## Design system

[DESIGN.md](DESIGN.md) is the source of truth for all UI work — colors/type/spacing tokens, and named
component patterns that recur across every screen: the **AI-Draft box** (§3.3, dashed border +
"ร่างจาก AI — ยังไม่ยืนยัน" label → solid border + "ยืนยันแล้วโดย [name] เมื่อ [datetime]" once confirmed),
the **Nurse-Decision box** (§3.4, thick solid border, radio-cards not dropdowns), status/zone **badges**
(§3.2, always color + text, never color alone), **KPI stat tiles** (§3.5), **timeline** (§3.6), and
**sidebar navigation** (§3.7). Read the relevant section before building or editing any view — this is what
keeps the several dozen screens feeling like one product instead of ad hoc pages. Note: the actual Blade
views under `resources/views/` still use Breeze's default top-nav layout, not the sidebar DESIGN.md
specifies — don't assume the current views already match the design system.

## Prototypes

Clickable HTML/CSS/JS prototypes (built via the `create-prototype` skill and the `prototype-builder` agent)
live under `prototypes/v<N>-<slug>/`, each with a `MANIFEST.md` describing what it covers and why. These are
static mockups for stakeholder review, not part of the Laravel app itself.

## Detailed design docs

Internal/technical design documents — conceptual design (actors/components/responsibilities) plus at least
one Mermaid sequence-flow diagram per flow — are built via the `detailed-design` skill and the
`detailed-design-writer` agent, and live under `docs/design/<SLUG>_DESIGN.md` (one file per feature/flow,
same naming convention as `docs/testing/*.md`). Unlike prototypes, these are updated in place rather than
versioned per attempt. Any architecturally significant point left unresolved gets its own "Open Decisions"
section (problem + ≥3 options + pros/cons) rather than being silently decided.

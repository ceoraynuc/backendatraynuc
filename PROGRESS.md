# PROGRESS — Raynuc Learning backend (Part 1 of 3)

> **15 Dec, hosting:** deploys to Wasmer Edge from `main` (https://backendatraynuc.wasmer.app). Added `/api/v1/health`, automatic content seeding on the first production migrate, CORS defaults for the Vercel site and its previews, and merged `claude/frontend-token-auth` (Bearer-only Sanctum, `replay_mock`). Still needed in the Wasmer dashboard: a MySQL database + `APP_KEY` and the other secrets in [`docs/DEPLOY.md`](docs/DEPLOY.md). 63 tests passing.

_Last updated: 14 Dec 2026 (day planner + habits added; Part 1 run 9 Dec). Read this first in Part 2 (frontend, Mon 14 Dec 9:00) and Part 3 (finish + integrate, Mon 14 Dec 15:30)._

Legend: ✅ done and covered by tests or verified in the browser · 🚧 partly done / needs owner input · ⬜ not started

**Test status:** 61 tests (60 feature + 1 unit), 1277 assertions, all passing locally and in GitHub Actions. CI: `.github/workflows/ci.yml` (composer install → migrate + seed on SQLite → Pint → tests).

## Students

| Feature | Status | Notes |
|---|---|---|
| Sign up / log in (email + password) | ✅ | `POST /auth/register`, `/auth/login`. Cookie (SPA) or Bearer token. |
| Google login | ⬜ | Optional in brief. `users.google_id` column exists; add Socialite + `/auth/google` in Part 3 if wanted. |
| Email verification | ✅ | Signed link → redirects to `FRONTEND_URL/dashboard?verified=1`. Needs `MAIL_*` in production. Required only for payments. |
| Password reset | ✅ | Email links to `FRONTEND_URL/reset-password?token=…&email=…` → frontend calls `POST /auth/reset-password`. |
| Profile (target universities, city, class, avatar) | ✅ | `GET/PUT /auth/me`, multipart `POST /auth/me` for avatar. |
| Entry-test catalog + test detail with pattern | ✅ | 11 tests seeded from public sources (docs/SOURCES.md); editable in admin. Shows `pattern_confidence` + sources. |
| Practice by test → subject → topic, instant feedback, explanation | ✅ | `POST /practice/sessions` then `/attempts/{id}/answers`. |
| Bookmark, report an error | ✅ | `/bookmarks`, `/error-reports` → admin queue. |
| Adaptive tests (weak-topic weighting: accuracy + recency + difficulty) | ✅ | `App\Services\AdaptiveEngine`; tested for bias toward weak topics. |
| University mocks (full timed, pattern-based, review, percentile) | ✅ | 2 mocks per test seeded (full free + 25 % Pro). Server-side timer with auto-submit; negative marking incl. per-section overrides. |
| Section timers | 🚧 | `test_sections.duration_minutes` stored and returned per item; server enforces only the overall mock time. Frontend can show per-section countdowns. |
| Rank / percentile among users | ✅ | Mid-rank percentile per mock / event. |
| Analytics: accuracy by subject/topic, weak topics, score history, streaks, time per question | ✅ | `/analytics/*`. Streak updates on any answer/submit. |
| "Study next" list | ✅ | `/analytics/study-next`: weak topics → library items + practice link (falls back to unexplored topics). |
| Content library (notes, slides, lectures, formula sheets, past papers; free/Pro) | ✅ | Files stored privately and streamed through `/library/{slug}/file` with access check. 6 original sample notes/formula sheets seeded. |
| Lecture video uploads | 🚧 | Lectures take a video URL (YouTube/Vimeo/storage link). Large video uploads should go to object storage (S3/R2) — not set up. |
| Past papers / slides content | 🚧 | Supported in admin; none seeded (need real files the owner may legally share). |
| Vocabulary flashcards | ✅ | 2 original sample decks (20 vocab cards free, 10 constants Pro). |
| Events: Prepathon / Mockathon, registration, live leaderboard, results | ✅ | One sample Mockathon next week. Leaderboard shows first name + city only. |
| Aggregate calculator (formulas in DB) | ✅ | 11 formulas seeded; `POST /aggregate/calculate`. |
| Raynuc AI side panel (ask + "Explain with Raynuc"), no answers in live exams, daily limits | ✅ | Drivers: `fake`, `ollama`, `openai_compatible`. Guard tested (no key/explanation sent to model during live mock; explain → 423). |
| Pages data: Home, Pricing, About, Team, FAQs, Contact, Privacy, Terms | 🚧 | API covers FAQs, plans, contact form, announcements, settings, stats. About/Team/Privacy/Terms are static pages for Part 2 (no fake team members or stats). |

## Day planner + habits (14 Dec)

Contract shared with the frontend and its demo engine: `docs/planner-api.md` in `ceoraynuc/raynuclearning` (mirrored in `docs/openapi.yaml`, tags *Planner* and *Habits*). Dates are the student's local `Y-m-d` sent by the client; weekdays `0..6` with 0 = Sunday; weeks are Mon–Sun.

| Feature | Status | Notes |
|---|---|---|
| Profile: `test_date`, `onboarded_at` | ✅ | In the `/auth/me` user. `PUT /auth/me` takes `test_date` (Y-m-d or null) and `onboarded` (true → `onboarded_at = now`, false → null). |
| Planner blocks CRUD | ✅ | `GET/POST /planner/blocks`, `PUT/DELETE /planner/blocks/{id}`. Validation: end after start, topic must belong to subject (subject filled in from a lone topic), palette colours, reminder 0–240, range ≤ 62 days (default: current week). |
| Recurrence (none / daily / weekdays / custom, repeat_until, skip one day) | ✅ | `App\Services\PlannerService`. `DELETE /planner/blocks/{id}?date=` on a repeating block adds a skip date (and clears that day's status). |
| Per-day status (planned / done / skipped) | ✅ | `POST /planner/blocks/{id}/status`; 422 if the block doesn't occur on that date. |
| Copy a day | ✅ | `POST /planner/copy` copies one-off blocks only. |
| Planner stats | ✅ | `GET /planner/stats`: minutes exclude `break` blocks; block counts include them; `days` has every date in the range. |
| Habits CRUD + pause/archive | ✅ | `GET/POST /habits`, `PUT/DELETE /habits/{id}`; list filters `status=active|paused|archived|all`. |
| Check-ins (add / set / undo) | ✅ | `POST /habits/{id}/checkins` (`count`, `set`), `DELETE /habits/{id}/checkins/{date}`. Count 0 removes the day. |
| Streaks + stats (daily / days / weekly) | ✅ | `App\Services\HabitStats`. Unfinished today doesn't break a streak; the current week counts once met; paused/archived never due. Every habit endpoint accepts `today` (client date); default is the server date (`config('app.timezone')`), or a check-in `date` up to 1 day ahead of it. |
| Ownership | ✅ | Other students' blocks/habits → 404 `not_found` (same as attempts). |
| Reminders (push/email) | ⬜ | `reminder_minutes` is stored and returned only; the frontend shows reminders. No server-side notifications. |
| Admin (Filament) screens for planner/habits | ⬜ | Not needed for students; data is personal. |

## Plans & payments

| Feature | Status | Notes |
|---|---|---|
| Free + Pro (Rs 399/month), editable limits/features | ✅ | Seeded; edit in *Billing → Plans & pricing*. Limit keys: `daily_practice_questions`, `daily_adaptive_tests`, `daily_ai_requests`, `mocks`, `library`, `events`. |
| Plan limits middleware/service | ✅ | `PlanLimitService` (429 `plan_limit_reached` with details). |
| Coupons | ✅ | Percent / fixed, max uses, expiry, plan-specific. `POST /billing/quote`. |
| Manual payments (JazzCash / Easypaisa / bank) with receipt upload + admin approval → Pro with expiry | ✅ | Renewals extend from the current expiry. Payment accounts are set in *AI & site settings* and returned by `/payment-methods`. |
| Gateway integration behind a flag | 🚧 | `PaymentGateway` interface + `SafepayGateway` (hosted checkout + HMAC webhook) — **not tested against the Safepay sandbox**; JazzCash/Easypaisa drivers are placeholders that report "unavailable". Off by default (`PAYMENT_GATEWAY_ENABLED=false`). Owner must supply merchant keys. |
| Email the student when a payment is approved/rejected | ⬜ | Status is visible via `/billing/payments`; add a notification in Part 3. |

## Admin (Filament, `/admin`)

| Feature | Status |
|---|---|
| Subjects, topics, questions (options, key, explanation, difficulty, tags, exam mapping, image, LaTeX), sample flag | ✅ |
| CSV / Excel import with validation + preview + template download | ✅ |
| Error-reports queue | ✅ |
| Entry tests + patterns (sections, counts, time, marking, sources, confidence) | ✅ |
| Mocks: auto-build from pattern (shortfall report) or hand-pick | ✅ |
| Events with schedules, registrations, leaderboard (+ recompute ranks) | ✅ |
| Library + flashcards (free/Pro) | ✅ |
| Plans & pricing, coupons, subscriptions, payment approvals (receipt viewer) | ✅ |
| Users & roles (admin / editor / student), grant plan, suspend | ✅ |
| Announcements, FAQs, contact messages | ✅ |
| Site settings (AI provider/model, payment accounts, contact) + "test AI" | ✅ |
| Analytics overview (stats, 14-day activity chart, pending payments) | ✅ |
| AI usage logs | ✅ |
| Editors limited to content; billing/users/settings admin-only | ✅ (tested) |

## Platform

| Item | Status | Notes |
|---|---|---|
| Versioned REST API `/api/v1`, consistent JSON errors, rate limits | ✅ | Error shape `{message, error: {code, details}}`. |
| CORS for raynuclearning.vercel.app + localhost | ✅ | `config/cors.php`, credentials enabled. |
| OpenAPI spec + docs page | ✅ | `docs/openapi.yaml`, rendered with Redoc at `/docs/api` (loads Redoc from jsDelivr). |
| Seed: ≥600 original MCQs | ✅ | 652 (390 hand-written + 262 template-generated with computed answers), all flagged sample. |
| Dockerfile, docker-compose (app, db, queue, optional Ollama), CI | ✅ | Docker image not built in this environment (no Docker daemon); CI runs tests. |
| Deployment | ⬜ | Owner must pick a host (README lists Railway / Render / Hostinger / VPS). |

## Known gaps / risks

1. **Question bank depth:** 652 questions. MDCAT full mock has 159/180 (Biology bank is 60 questions); other mocks are complete. Add questions via CSV import.
2. **Patterns with low confidence:** IBA and LUMS do not publish counts/time/marking; NUST official page could not be fetched. Verify against current notices (docs/SOURCES.md).
3. **Reference sites** (acemaxpakistan.com, openprep.com.pk) could not be fetched during this run (the fetch needed an approval nobody was present to give). Features were taken from the brief's description of those sites; nothing was copied.
4. Safepay driver unverified (see above). Manual payments are the supported path.
5. No email provider configured — verification/reset emails go to the log until `MAIL_*` is set.
6. Cookie auth across `*.vercel.app` and a different API domain will not work (browser third-party cookie rules). Part 2 should implement **Bearer token** auth (store token, send `Authorization`), or the owner moves both to one parent domain.

## Notes for Part 2 (frontend in `ceoraynuc/raynuclearning`)

- Add `NEXT_PUBLIC_API_URL` (e.g. `http://localhost:8000/api/v1`). Login with `device_name: "web"` to get a token.
- Attempt flow: start → render `data.items` → `POST /attempts/{id}/answers` per question (practice shows `feedback`; mocks show nothing) → `POST /attempts/{id}/submit` → review uses the same `items` with `correct_option`/`explanation` now present. Countdown = `expires_at − server_time`.
- Question text may contain `$…$` LaTeX and `\n` line breaks → render with KaTeX and `white-space: pre-line`.
- Show real numbers from `GET /stats` (never hard-code "50,000+ MCQs").
- `locked: true` on mocks/library/decks → show a Pro badge and link to Pricing; API answers 402 `pro_required` if opened.
- Handle 429 `plan_limit_reached` (show upgrade prompt), 423 `ai_blocked_live_exam` (Raynuc: "available after you submit").

## API endpoints (v1)

🔒 = requires authentication.

| Method | Path | Auth |
|---|---|---|
| `POST` | `/api/v1/adaptive/sessions` | 🔒 |
| `GET` | `/api/v1/aggregate-formulas` |  |
| `POST` | `/api/v1/aggregate/calculate` |  |
| `POST` | `/api/v1/ai/ask` | 🔒 |
| `POST` | `/api/v1/ai/explain` | 🔒 |
| `GET` | `/api/v1/ai/usage` | 🔒 |
| `GET` | `/api/v1/analytics/history` | 🔒 |
| `GET` | `/api/v1/analytics/overview` | 🔒 |
| `GET` | `/api/v1/analytics/study-next` | 🔒 |
| `GET` | `/api/v1/analytics/subjects` | 🔒 |
| `GET` | `/api/v1/analytics/topics` | 🔒 |
| `GET` | `/api/v1/announcements` |  |
| `GET` | `/api/v1/attempts` | 🔒 |
| `GET` | `/api/v1/attempts/{attempt}` | 🔒 |
| `POST` | `/api/v1/attempts/{attempt}/answers` | 🔒 |
| `POST` | `/api/v1/attempts/{attempt}/submit` | 🔒 |
| `POST` | `/api/v1/auth/email/resend` | 🔒 |
| `GET` | `/api/v1/auth/email/verify/{id}/{hash}` |  |
| `POST` | `/api/v1/auth/forgot-password` |  |
| `POST` | `/api/v1/auth/login` |  |
| `POST` | `/api/v1/auth/logout` | 🔒 |
| `GET` | `/api/v1/auth/me` | 🔒 |
| `PUT` | `/api/v1/auth/me` | 🔒 |
| `POST` | `/api/v1/auth/me` | 🔒 |
| `PUT` | `/api/v1/auth/password` | 🔒 |
| `POST` | `/api/v1/auth/register` |  |
| `POST` | `/api/v1/auth/reset-password` |  |
| `POST` | `/api/v1/billing/checkout` | 🔒 |
| `GET` | `/api/v1/billing/payments` | 🔒 |
| `POST` | `/api/v1/billing/payments` | 🔒 |
| `POST` | `/api/v1/billing/quote` | 🔒 |
| `GET` | `/api/v1/billing/subscription` | 🔒 |
| `GET` | `/api/v1/bookmarks` | 🔒 |
| `POST` | `/api/v1/bookmarks` | 🔒 |
| `DELETE` | `/api/v1/bookmarks/{questionId}` | 🔒 |
| `POST` | `/api/v1/contact` |  |
| `GET` | `/api/v1/entry-tests` |  |
| `GET` | `/api/v1/entry-tests/{entryTest:slug}` |  |
| `POST` | `/api/v1/error-reports` | 🔒 |
| `GET` | `/api/v1/events` |  |
| `GET` | `/api/v1/events/{slug}` |  |
| `GET` | `/api/v1/events/{slug}/leaderboard` |  |
| `POST` | `/api/v1/events/{slug}/register` | 🔒 |
| `POST` | `/api/v1/events/{slug}/start` | 🔒 |
| `GET` | `/api/v1/faqs` |  |
| `GET` | `/api/v1/flashcard-decks` |  |
| `GET` | `/api/v1/flashcard-decks/{slug}` |  |
| `GET` | `/api/v1/habits` | 🔒 |
| `POST` | `/api/v1/habits` | 🔒 |
| `PUT` | `/api/v1/habits/{id}` | 🔒 |
| `DELETE` | `/api/v1/habits/{id}` | 🔒 |
| `POST` | `/api/v1/habits/{id}/checkins` | 🔒 |
| `DELETE` | `/api/v1/habits/{id}/checkins/{date}` | 🔒 |
| `GET` | `/api/v1/library` |  |
| `GET` | `/api/v1/library/{slug}` |  |
| `GET` | `/api/v1/library/{slug}/file` |  |
| `GET` | `/api/v1/mocks` |  |
| `GET` | `/api/v1/mocks/{slug}` |  |
| `POST` | `/api/v1/mocks/{slug}/start` | 🔒 |
| `GET` | `/api/v1/payment-methods` |  |
| `POST` | `/api/v1/payments/webhook` |  |
| `GET` | `/api/v1/plans` |  |
| `GET` | `/api/v1/planner/blocks` | 🔒 |
| `POST` | `/api/v1/planner/blocks` | 🔒 |
| `PUT` | `/api/v1/planner/blocks/{id}` | 🔒 |
| `DELETE` | `/api/v1/planner/blocks/{id}` | 🔒 |
| `POST` | `/api/v1/planner/blocks/{id}/status` | 🔒 |
| `POST` | `/api/v1/planner/copy` | 🔒 |
| `GET` | `/api/v1/planner/stats` | 🔒 |
| `POST` | `/api/v1/practice/sessions` | 🔒 |
| `GET` | `/api/v1/settings` |  |
| `GET` | `/api/v1/stats` |  |
| `GET` | `/api/v1/subjects` |  |
| `GET` | `/api/v1/subjects/{slug}` |  |
| `GET` | `/api/v1/topics/{slug}/preview` |  |

Plus: `GET /sanctum/csrf-cookie` (SPA cookie mode), `GET /docs/api`, `GET /docs/openapi.yaml`, `GET /up` (health), `/admin` (Filament).

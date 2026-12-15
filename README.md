# Raynuc Learning — backend & admin

**Deploy:** Wasmer Edge (API) + Vercel (site), step by step in [`docs/DEPLOY.md`](docs/DEPLOY.md). Health check: `/api/v1/health`.

Laravel 13 API + Filament 5 admin panel for **Raynuc Learning**, an AI-assisted prep platform for Pakistani university entry tests (NUST NET, FAST, NED, GIKI, UET ECAT, IBA, LUMS, PIEAS, COMSATS, Air, MDCAT).
The student app is the Next.js site in [`ceoraynuc/raynuclearning`](https://github.com/ceoraynuc/raynuclearning).

- **Spec:** [`PLATFORM_BRIEF.md`](PLATFORM_BRIEF.md) · **Status:** [`PROGRESS.md`](PROGRESS.md) · **API reference:** [`docs/openapi.yaml`](docs/openapi.yaml) (rendered at `/docs/api`) · **Sources:** [`docs/SOURCES.md`](docs/SOURCES.md)
- Screenshots and a short screen recording of the admin are in [`media/`](media/).

## Stack

| | |
|---|---|
| Framework | Laravel 13 (PHP 8.3+) |
| Auth | Sanctum: SPA cookie **or** Bearer tokens; email verification; password reset; roles `admin`, `editor`, `student` |
| Admin | Filament 5 at `/admin` |
| DB | MySQL / PostgreSQL in production, SQLite locally and in CI |
| AI | Provider-agnostic service: `ollama`, `openai_compatible` (Groq, OpenRouter… serving open models), `fake` |
| Import | OpenSpout (CSV / XLSX) |

## Quick start (local)

```bash
git clone https://github.com/ceoraynuc/backendatraynuc && cd backendatraynuc
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed      # 652 original sample MCQs, 11 entry tests, mocks, plans, sample event
php artisan serve               # http://localhost:8000
```

- Admin panel: <http://localhost:8000/admin> — sign in with `SEED_ADMIN_EMAIL` / `SEED_ADMIN_PASSWORD` from `.env` (defaults in `.env.example`: `admin@raynuclearning.local` / `change-me-now`; **local use only — change them before deploying**).
- API docs: <http://localhost:8000/docs/api>
- Live counts: <http://localhost:8000/api/v1/stats>
- Tests: `php artisan test` (61 tests). Style: `vendor/bin/pint`.

### Docker

```bash
cp .env.example .env            # set APP_KEY (php artisan key:generate --show) and passwords
docker compose up -d --build    # app on :8000, MySQL, queue worker
docker compose exec app php artisan db:seed --force
docker compose --profile ai up -d ollama   # optional self-hosted model
```

## Environment

Everything is documented in [`.env.example`](.env.example). The important ones:

| Variable | Purpose |
|---|---|
| `APP_URL` | Public URL of this API |
| `FRONTEND_URL` | Next.js URL, used in email links (verify / reset password) |
| `CORS_ALLOWED_ORIGINS` | Comma list; defaults to `https://raynuclearning.vercel.app` and localhost:3000 |
| `CORS_ALLOWED_ORIGIN_PATTERN` | Optional regex for Vercel preview URLs |
| `SANCTUM_STATEFUL_DOMAINS`, `SESSION_DOMAIN` | Cookie auth. Cookies only work when API and site share a parent domain (e.g. `api.raynuclearning.com` + `raynuclearning.com`). On `*.vercel.app` + another domain, use **Bearer tokens** (`device_name` on login). |
| `AI_DRIVER` + `AI_*` / `OLLAMA_*` | Raynuc AI provider (see below) |
| `PAYMENT_GATEWAY_ENABLED` + `SAFEPAY_*` | Online checkout; off by default (manual receipts always work) |
| `MAIL_*` | Needed for verification and password-reset emails (any SMTP: Brevo, Mailgun, Gmail app password…) |
| `SEED_ADMIN_*` | Admin account created by the seeder |

## Connecting Raynuc AI (free, open models)

Raynuc never receives the answer key while a mock or event is in progress, and **Explain** is refused until the student submits. Daily limits per plan are in *Admin → Billing → Plans & pricing*. The driver and model can also be switched in *Admin → Raynuc AI → AI & site settings* (with a **Save & test AI** button).

**Option A — hosted open model (easiest, free tier):**
1. Create a free API key at Groq (<https://console.groq.com>) or OpenRouter (<https://openrouter.ai>, pick a `:free` model).
2. In `.env`:
   ```
   AI_DRIVER=openai_compatible
   AI_BASE_URL=https://api.groq.com/openai/v1        # or https://openrouter.ai/api/v1
   AI_API_KEY=your-key
   AI_MODEL=llama-3.1-8b-instant                      # or e.g. qwen/qwen-2.5-7b-instruct:free on OpenRouter
   ```

**Option B — self-hosted with Ollama (fully open source):**
```bash
ollama pull qwen2.5:7b-instruct
# .env
AI_DRIVER=ollama
OLLAMA_BASE_URL=http://localhost:11434   # or http://ollama:11434 inside docker compose
OLLAMA_MODEL=qwen2.5:7b-instruct
```
A 7B model needs ~8 GB RAM; a small VPS without GPU will answer in several seconds.

`AI_DRIVER=fake` (default) returns a clearly labelled demo reply, for development and tests.

## Deploying

The API is a standard Laravel app; the frontend stays on Vercel. Whichever host you pick: set `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, a real database, `MAIL_*`, `FRONTEND_URL`, `CORS_ALLOWED_ORIGINS`, then run `php artisan migrate --force` and (once) `php artisan db:seed --force`. Change the seeded admin password immediately. Make sure `storage/app` is on persistent storage (receipts and library files are private files there).

| Option | Notes |
|---|---|
| **Railway** | New project → *Deploy from GitHub* (uses the `Dockerfile`) → add a MySQL plugin → set variables (`DB_*` from the plugin). Add a second service from the same repo with `CONTAINER_ROLE=queue`. Attach a volume at `/var/www/html/storage/app`. |
| **Render** | *New Web Service* → Docker → add a Render PostgreSQL (`DB_CONNECTION=pgsql`) → persistent disk at `/var/www/html/storage/app`. Background worker with `CONTAINER_ROLE=queue`. |
| **Hostinger (shared / Cloud)** | Upload via Git, point the domain's document root to `public/`, create a MySQL DB in hPanel, run `composer install --no-dev` and `php artisan migrate --force` over SSH, add a cron `* * * * * php artisan schedule:run`. Queue: `QUEUE_CONNECTION=sync` is fine at small scale. |
| **VPS (Hetzner, DigitalOcean, Hostinger VPS…)** | `docker compose up -d --build` behind Caddy/Nginx with HTTPS. Add the `ai` profile to self-host Ollama on the same box (≥ 8 GB RAM). |

Recommended domain setup: `api.<your-domain>` for this API and the Vercel site on `<your-domain>`, so Sanctum cookies work (`SESSION_DOMAIN=.<your-domain>`). Until then, the frontend can use Bearer tokens.

## Admin panel

| Group | What's there |
|---|---|
| Question bank | Subjects, topics, questions (options, key, explanation, difficulty, tags, exam mapping, image, LaTeX), **CSV/Excel import with validation + preview**, error-report queue |
| Exams | Entry tests and patterns (sections, counts, time, marking, sources), mocks (**auto-build from pattern** or hand-pick), Prepathon/Mockathon events with registrations + leaderboard, aggregate formulas |
| Library | Notes, slides, lectures, formula sheets, past papers (free/Pro), flashcard decks |
| Billing | Plans & pricing (Free, Pro Rs 399/month), coupons, **payment approvals** (view receipt → approve/reject), subscriptions |
| Raynuc AI | AI & site settings (driver, model, payment accounts, contact), AI usage logs |
| Users & site | Users and roles (grant plan), announcements, FAQs, contact messages |

Admins see everything; content editors see the content groups only.

## Content honesty

All seeded questions, notes and flashcards are original and flagged **sample** in the admin. The API exposes the **real** question count (`GET /api/v1/stats`); marketing copy should use it. No testimonials, student counts or payments are fabricated. See [`docs/SOURCES.md`](docs/SOURCES.md).

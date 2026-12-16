# Deploying Raynuc Learning

Two separate apps, both deployed from GitHub:

| Part | Repo / branch | Host | URL |
|---|---|---|---|
| API + admin (Laravel) | `ceoraynuc/backendatraynuc` · `main` | Wasmer Edge (GitHub import, auto-detected Laravel) | https://backendatraynuc.wasmer.app |
| Student site (Next.js) | `ceoraynuc/raynuclearning` · `main` | Vercel (Git import) | https://raynuclearning.vercel.app |

Check the API at any time: **https://backendatraynuc.wasmer.app/api/v1/health** (no secrets). `"status": "ok"` means the app key is set and the database is reachable, migrated and seeded; `needs_setup` (HTTP 503) says which part is missing.

## Backend on Wasmer Edge

Wasmer builds the repo itself (it detects `composer.json`) and reads settings from the app's **Secrets / Environment variables**. Wasmer does not run `php artisan migrate`, so the app does it itself: the first request after a deploy runs any pending migrations (`App\Http\Middleware\RunPendingMigrations`, one at a time with a database lock; turn off with `AUTO_MIGRATE=false`). On a fresh production database the migration `2026_12_15_120000_seed_production_content` loads the content (11 entry tests, plans, 652 MCQs, library, FAQs) once and creates the admin login. Opening `/api/v1/health` after a deploy is enough to trigger it. The admin panel's styles and scripts (`public/css/filament`, `public/js/filament`, `public/fonts/filament`) are committed, because Wasmer doesn't run Composer's scripts; after updating Filament, run `php artisan filament:upgrade` and commit the changed files.

1. **Database (persistent).** The SQLite file Wasmer creates during the build is *not* persistent: sign-ups, attempts and plans are lost on every redeploy. In the Wasmer dashboard open the app → **Databases** → create a MySQL database, then add its connection as secrets:
   `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
2. **App secrets** (app → Settings → Secrets):
   | Key | Value |
   |---|---|
   | `APP_KEY` | output of `php artisan key:generate --show` (any machine with PHP), keep it secret, never change it later |
   | `APP_ENV` | `production` |
   | `APP_DEBUG` | `false` |
   | `APP_URL` | `https://backendatraynuc.wasmer.app` |
   | `FRONTEND_URL` | `https://raynuclearning.vercel.app` |
   | `SANCTUM_STATEFUL_DOMAINS` | *(empty: the site uses Bearer tokens)* |
   | `SEED_ADMIN_EMAIL`, `SEED_ADMIN_PASSWORD` (10+ chars) | your admin login for `/admin`; created on the first migrate of a fresh database |
   | `AI_DRIVER` + its keys | `fake` until you add a real model (see `.env.example`) |
   | `MAIL_*` | for verification and password-reset emails |
   CORS already allows `https://raynuclearning.vercel.app` and every `raynuclearning-*.vercel.app` preview; add others with `CORS_ALLOWED_ORIGINS`.
3. **Redeploy** (push to `main`, or "Redeploy" in the dashboard), then open `/api/v1/health`.

## Backend on Railway (alternative)

Railway finds the `Dockerfile` and builds it by itself (PHP-FPM + Nginx; the container listens on Railway's `$PORT`).

1. New Project → **Deploy from GitHub repo** → `ceoraynuc/backendatraynuc`.
2. In the same project: **+ New → Database → MySQL** (or PostgreSQL).
3. App service → **Variables**: the same secrets as the Wasmer table above, with the database ones taken from the Railway database
   (`DB_CONNECTION=mysql`, `DB_HOST=${{MySQL.MYSQLHOST}}`, `DB_PORT=${{MySQL.MYSQLPORT}}`, `DB_DATABASE=${{MySQL.MYSQLDATABASE}}`, `DB_USERNAME=${{MySQL.MYSQLUSER}}`, `DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}`), and `APP_URL` = the Railway domain.
4. Settings → Networking → **Generate Domain**. Migrations run on every start (`RUN_MIGRATIONS=true`). Check `/api/v1/health`.

Vercel is not a fit for this Laravel app (no PHP runtime with a database and queues); use Wasmer or Railway for the API and Vercel for the Next.js site.

## Frontend on Vercel

The Vercel project is imported from GitHub; `main` deploys to production and every branch/PR gets a preview.

- Framework preset: Next.js (defaults; no `vercel.json` needed).
- Environment variables (Project → Settings → Environment Variables):
  - `NEXT_PUBLIC_API_URL` = `https://backendatraynuc.wasmer.app/api/v1` → the site uses the real API.
  - `NEXT_PUBLIC_SITE_URL` = `https://raynuclearning.vercel.app`
  - Leave `NEXT_PUBLIC_API_URL` unset to run the site in **demo mode** (in-browser copy of the API, demo logins).
- `NEXT_PUBLIC_*` values are baked in at build time: redeploy after changing them.

Switch the site to the real API only after `/api/v1/health` says `ok` **with a MySQL database**, otherwise accounts disappear on each backend redeploy.

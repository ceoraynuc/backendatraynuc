# Raynuc Learning: platform brief (from Rayyan, 5 Dec 2026)

**Raynuc Learning** is an AI-powered prep platform for Pakistani university entry tests: NUST NET, FAST, NED, GIKI, UET ECAT, IBA, LUMS and more. It builds every test from a large MCQ bank, adapts to the topics a student keeps missing, shows exactly what to study next, and runs university mocks that follow each entry test's real pattern. **Raynuc**, its AI study partner, explains any question step by step.

## Repos
| Part | Repo | Notes |
|---|---|---|
| Backend + admin dashboard | `ceoraynuc/backendatraynuc` (this repo) | **Laravel** (latest stable), REST API with Sanctum, Filament admin panel, MySQL/PostgreSQL (SQLite for local/tests), queues, storage |
| Frontend | `ceoraynuc/raynuclearning` | Existing Next.js 16 + React 19 + TypeScript + Tailwind site, live on Vercel (raynuclearning.vercel.app). Monochrome premium design, Lucide icons. Work on a branch + PR (main deploys to Vercel). |

## Reference sites (features and structure only)
- **acemaxpakistan.com**: entry-test catalog, question bank by subject/topic/exam, mocks with real pattern + timing, adaptive tests, weak-topic analytics, score history, streaks, AI study partner, formula sheets, aggregate calculator, Prepathon + Mockathon events with national rankings, squad/ambassadors, FAQs, about, team, contact, Free / Pro / Max plans.
- **openprep.com.pk**: per-exam subject pages, questions with explanations, mock tests, past papers, vocabulary flashcards, dashboard + profile, contributors program, premium pack with live lectures + recordings and topic-wise practice linked to lectures.

**Rule:** copy their features, page types and flows, NOT their content. Don't copy their questions, explanations, notes, text, logos, images, names (e.g. their AI's name), stats or testimonials. If a site's content is published under an open licence (check the licence; OpenPrep calls itself open source), it may only be reused if that licence allows it, with the attribution it requires; otherwise write original content.

## Everything the platform needs

**Students**
- Sign up / log in (email + password, Google optional), email verification, password reset, profile (target universities, city, class).
- Entry-test catalog: NUST NET, FAST (NU), NED, GIKI, UET ECAT, IBA (Karachi), LUMS (LCAT/SAT-based), PIEAS, COMSATS, Air, MDCAT and more. Each test page: pattern (sections, MCQ counts, time, negative marking) taken from official/public sources and stored in the DB so admins can update it.
- Practice: by test → subject → topic; instant feedback; explanation; bookmark; report an error.
- **Adaptive tests:** pick questions weighted toward the student's weakest topics (per-topic accuracy + recency + difficulty).
- **University mocks:** full timed mocks following each test's real pattern; section timers; review screen; results with rank/percentile among users.
- **Analytics:** accuracy by subject/topic, weak topics, score history chart, streaks, time per question, and a "Study next" list linking to notes/lectures/practice for weak topics.
- **Content library:** notes, slides (PDF), lectures (video links/uploads), formula sheets, past papers, vocabulary flashcards. Some free, some Pro.
- **Events:** Prepathon and Mockathon: scheduled timed events, registration, live leaderboard, results.
- Aggregate calculator for each university's merit formula (formulas stored in the DB).
- **Raynuc AI study partner:** a small side panel / pop-up window available while solving. Asks about the current question; when a student answers wrong, offers "Explain with Raynuc" with a step-by-step explanation. It must not reveal answers during a live mock or event (only after submitting). Daily limits per plan.
- Pages: Home, Entry tests, Test detail, Practice, Mocks, Events (Prepathon, Mockathon), Library, Raynuc AI, Aggregate calculator, Pricing, About, Team, FAQs, Contact, Privacy, Terms, Dashboard, Profile, Billing.

**Plans**
- **Free:** limited adaptive tests and Raynuc questions per day, some mocks and notes.
- **Pro: Rs 399 / month** (main paid plan): unlimited practice and adaptive tests, all mocks, full library, more Raynuc AI.
- Plans, prices, limits and features are editable in the admin panel. Coupons.
- Payments: manual first (JazzCash / Easypaisa / bank transfer: student uploads the receipt, admin approves, Pro is activated with an expiry date). Gateway integration (JazzCash / Easypaisa / Safepay) behind a config flag, ready for the owner's merchant keys. No fake payments.

**Admin dashboard (Filament)**
- Question banks, subjects, topics, questions (MCQ text, options, correct answer, explanation, difficulty, tags, exam mapping, images/LaTeX), bulk import from CSV/Excel with validation and preview, error reports queue.
- Entry tests and their patterns, mocks (auto-build from pattern or hand-pick), events (Prepathon / Mockathon) with schedules and leaderboards.
- Library: notes, slides, lectures, formula sheets, past papers, flashcards; free/Pro flag.
- Plans and pricing, coupons, subscriptions, payment approvals.
- Users and roles (admin, content editor, student), announcements, FAQs, site settings (AI provider, limits), analytics overview.

**AI (open-source and free)**
- Use an open-weight model (e.g. Llama, Qwen, Mistral) through a provider-agnostic service:
  - `ollama` driver for self-hosting (free, open source),
  - `openai_compatible` driver for free hosted endpoints that serve open models (e.g. Groq, OpenRouter free models), with base URL + key in `.env`,
  - a `fake` driver for tests and local demo.
- Prompting: send the question, options, the student's answer, the correct answer and the stored explanation; ask for a short step-by-step explanation. Log usage per user for limits.

## Content seeding (honesty rule)
- Seed with **original** MCQs written for this platform (at least ~600 across Physics, Chemistry, Maths, English, Biology, IQ/analytical, Computer basics), each with a correct answer and explanation, tagged by topic and difficulty, plus sample notes/flashcards. Mark seed content as "sample" in the admin.
- The site shows the **real live count** of questions from the database. Marketing copy may say "50,000+ MCQs" only when the database really has that many; until then show the real number.
- No made-up testimonials, student counts or results.

# Xplora

Educational mathematics learning web application for Grade 10 students —
an interactive learning path instead of a lecture-and-test experience.

**Stack:** Laravel 13 · Inertia.js · React · TypeScript · Tailwind CSS · MySQL

## Getting started

```bash
composer install
cp .env.example .env          # set DB credentials
php artisan key:generate
php artisan migrate
php artisan db:seed           # demo accounts + sample curriculum
npm install
npm run build                 # or: npm run dev
php artisan serve
```

Requirements: PHP 8.3+, Composer, MySQL, Node 20+.

### Demo accounts

| Username  | Password   | Role                 |
| --------- | ---------- | -------------------- |
| `student` | `password` | Student              |
| `content` | `password` | Content administrator|
| `admin`   | `password` | System administrator |

> The seeded curriculum is placeholder material for development. Replace it
> with adviser-approved content before real use.

## What the MVP includes

- Username/password authentication (session based, rate limited, CSRF protected)
- 3 configurable academic terms, topics, lesson sections, short videos
- Topic learning flow: introduction → lesson → optional video → evaluation → mini-game → completion
- Topic evaluations with multiple choice, true/false and numeric questions
- Server-authoritative scoring (the browser only ever submits answers)
- A reusable mini-game mechanism (`number_match`) validated server-side
- Progress tracking from real learning events (start, lesson read, evaluation, activity, completion)
- Cumulative term assessments with attempt history and per-question review
- Basic content administration: terms, topics, lessons, questions, evaluations, assessments, users
- Responsive, mobile-first UI (usable at 360 px) with accessible feedback states

## Architecture notes

```
Route → Controller → Form Request / Policy → Action → Eloquent → Database
                                                              ↓
React page ← Inertia props ← Resource shaping in controller
```

- `app/Actions/` — meaningful operations: `SubmitEvaluation`, `SubmitTermAssessment`,
  `SubmitActivity`, `RecordTopicProgress`, `CompleteTopicProgress`, `RecordAuditLog`
- `app/Support/AnswerGrader.php` — server-side answer validation per question type
- `app/Policies/` — authorization (topic/term visibility, attempt ownership, admin capability)
- `config/xplora.php` — configurable completion rule, video limit, assessment length
- `resources/js/pages/` — Inertia pages; `components/` holds reusable UI,
  evaluation and mini-game pieces

### Security rules enforced

- Scores, correctness and completion are always calculated on the server
- `is_correct` / `correct_answer` never reach the browser before submission
- Attempt results are only visible to their owner (or a system administrator)
- Draft content is hidden from students
- Duplicate submissions are prevented with `client_token` idempotency keys
- Login is rate limited per account and per endpoint

## Testing

```bash
php artisan test     # 36 tests: scoring, completion, progress, authorization, admin content, auth
```

There is also a headless-browser smoke test that drives the real UI
(Chrome) and fails on any console error, page error, or 4xx/5xx response:

```bash
php artisan serve            # in one terminal (port 8899)
node scripts/browser-smoke.mjs
```

It covers: landing → login → dashboard → terms → topic learning flow →
evaluation submission → result feedback → mini-game → progress → profile →
assessment → admin (terms/topics/editor/assessments/users) → registration.

## Configuration

Configurable values live in `config/xplora.php` (or their env overrides):

- `XPLORA_VIDEO_MAX_SECONDS` — video duration limit (default 179 s = 2:59)
- `XPLORA_REQUIRE_LESSON` / `XPLORA_REQUIRE_EVALUATION` / `XPLORA_REQUIRE_ACTIVITY`
- `XPLORA_ASSESSMENT_QUESTIONS_PER_TOPIC`
- `XPLORA_ASSESSMENT_ALLOW_RETRIES`

<p align="center">
  <img src="public/mascot.jpg" alt="Xplora application logo" width="120" height="120">
</p>

<h1 align="center">Xplora</h1>

<p align="center">An interactive mathematics learning platform for students, teachers, and curriculum administrators.</p>

Xplora organizes mathematics study into manageable lessons, guided practice, topic evaluations, mini-games, and cumulative assessments. Students can revisit material, review their answers, keep a personal topic notebook, and follow their progress. Teachers monitor their assigned classes, while administrators maintain the curriculum and manage access to the platform.

Built with Laravel, Inertia.js, React, and TypeScript, the application includes a sample Grade 10 mathematics curriculum. Academic terms and class sections are configurable to support additional grade levels.

## Contents

- [Project overview](#project-overview)
- [Features](#features)
- [User roles and account access](#user-roles-and-account-access)
- [Learning workflow](#learning-workflow)
- [Technology stack](#technology-stack)
- [Requirements](#requirements)
- [Local installation](#local-installation)
- [Demo accounts and curriculum](#demo-accounts-and-curriculum)
- [Configuration](#configuration)
- [Architecture and project structure](#architecture-and-project-structure)
- [Security and data integrity](#security-and-data-integrity)
- [Testing and validation](#testing-and-validation)
- [Troubleshooting](#troubleshooting)
- [Current limitations](#current-limitations)

## Project overview

Xplora provides a shared study environment with separate responsibilities for learners, teaching staff, content administrators, and system administrators. The curriculum follows this hierarchy:

```text
Academic term
  Topic
    Lesson and ordered lesson sections
    Supporting videos
    Question bank and topic evaluation
    Practice activity
  Cumulative term assessment
```

Progress is recorded from learning events and submitted work. Topic completion depends on configurable requirements rather than a score or completion flag supplied by the browser.

## Features

### Student learning

- A personal dashboard with learning shortcuts, progress summaries, and a suggested next step.
- Term and topic browsing with objectives, estimated study time, and previous/next topic navigation.
- Structured lessons with introductions, worked examples, and supporting videos.
- Topic evaluations supporting multiple-choice, true/false, and numeric questions.
- Server-calculated scores, passing results, explanations, and per-question answer review.
- Evaluation and assessment attempt history, with configurable retries.
- Number Match and generated Topic Challenge mini-games with arithmetic, true/false, and multiple-choice rounds.
- A personal drawing notebook saved separately for each topic.
- Topic and term progress tracking based on lesson viewing, evaluations, and activity completion.
- Profile settings for display name, recovery email, preset avatar, username, and password.

### Teacher monitoring

- A dedicated dashboard for sections assigned by a system administrator.
- Student completion percentages, evaluation and assessment averages, and recent activity.
- Search and pagination for students and submitted work.
- Answer reviews for students in the teacher's assigned sections.
- Setup guidance when a teacher has no assigned sections.

### Curriculum administration

- Management of academic terms, topics, lesson sections, questions, evaluations, and assessments.
- Draft, published, and archived content states.
- Manual video attachment and automatic YouTube video discovery.
- Mini-game generation from existing lesson and question content.
- Assessment creation and rebuilding from published topic questions.
- Student progress overviews and individual submission reviews.
- Audit logging for administrative changes.

### Accounts and public pages

- Username/password authentication with session handling and request throttling.
- Student registration with a unique school ID, grade level, and valid class section.
- Administrator approval or rejection of pending registrations.
- Teacher account creation, role management, section creation, and teacher-to-section assignment.
- Password recovery through an account's configured email address.
- Landing, about, and contact pages.
- Responsive layouts and shared navigation, forms, feedback, dialogs, and pagination components.

## User roles and account access

| Role | Responsibilities | Access boundaries |
| --- | --- | --- |
| Student | Study lessons, submit evaluations and assessments, play activities, save notes, and review personal progress. | Can review their own attempts. Self-registered accounts require approval. |
| Teacher | Monitor assigned sections and review student submissions. | Student monitoring and attempt access are limited to assigned sections. Teachers do not author curriculum or submit student quizzes. |
| Content administrator | Maintain curriculum and assessments, and review student progress and attempts. | Can manage content and review student work; system account management requires the system administrator role. |
| System administrator | Manage content, users, registration decisions, roles, and class assignments. | Holds both content and system management capabilities. |

### Registration and approval

1. A system administrator creates the available grade levels and sections.
2. A student registers with a username, password, school ID, grade level, and matching section. A recovery email and display name are optional.
3. The account receives the `pending` approval status and returns to the login page.
4. A system administrator accepts or rejects the registration from user management.
5. Only approved accounts can sign in. Pending and rejected accounts cannot retain an authenticated session.

Self-registration creates student accounts. System administrators can also create approved teacher accounts directly and assign the sections they handle.

## Learning workflow

1. **Choose a term and topic.** Review the introduction, objective, and estimated duration.
2. **Read the lesson.** Work through the sections and examples; the application records the lesson view.
3. **Use supporting material.** Watch an available video or save working notes in the topic notebook.
4. **Take the evaluation.** Submit answers for server-side grading and review the result.
5. **Complete the activity.** If a published activity exists, reach its passing percentage.
6. **Continue or revise.** Progress updates as the configured requirements are met. Revisit lessons and attempt history as needed.
7. **Take the term assessment.** Complete a cumulative assessment built from the term's published topic questions.

By default, topic completion requires a viewed lesson, a completed evaluation, and a completed activity when one is published. An evaluation does not have to pass unless `XPLORA_EVALUATION_MUST_PASS` is enabled. Video viewing and notebook notes are supplementary and do not count as completion requirements.

## Technology stack

| Layer | Technology | Version family |
| --- | --- | --- |
| Backend runtime | PHP | 8.4 project runtime |
| Web framework | Laravel | 13 |
| Server/client integration | Inertia.js Laravel and React adapters | 3 |
| Frontend | React and TypeScript | React 19; TypeScript 7 |
| Styling | Tailwind CSS | 4 |
| Asset tooling | Vite and Laravel Vite plugin | Vite 8 |
| Application database | MySQL | Configured in `.env.example` |
| Icons | Phosphor Icons for React | 2 |
| Backend tests | PHPUnit | 12 |
| Browser validation | Puppeteer Core with a local Chrome installation | 25 |

Exact dependency versions are recorded in `composer.lock` and `package-lock.json`. Install from the lockfiles for a consistent environment.

## Requirements

- PHP 8.4 for the project's development environment. The Composer PHP constraint is `^8.3`; installed dependencies and extensions must also be compatible.
- Composer 2 and the PHP extensions required by the locked packages. Run `composer check-platform-reqs` after installation to verify them.
- A running MySQL server, a dedicated application database, and the MySQL PDO driver.
- Node.js 20.19+ within the 20.x line, or Node.js 22.12+, matching the installed Vite engine requirement.
- npm and Git.
- The SQLite PDO driver for the backend test suite.
- Google Chrome for the existing browser validation scripts.

Internet access is needed to install dependencies and use YouTube discovery or an external AI provider. Mini-game generation can use the built-in rule-based generator without an AI API key.

## Local installation

Run these commands from the repository root.

### 1. Install dependencies

```bash
composer install
npm ci
```

### 2. Create the environment file

On Windows PowerShell:

```powershell
Copy-Item .env.example .env
```

On macOS or Linux:

```bash
cp .env.example .env
```

For an existing checkout, preserve its `.env` and update the required values instead of replacing it.

Create an empty MySQL database named `xplora`, or use another dedicated database name. Set the matching credentials in `.env`:

```dotenv
APP_NAME=Xplora
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=xplora
DB_USERNAME=your_database_user
DB_PASSWORD=your_database_password
```

### 3. Initialize the application

```bash
php artisan key:generate --no-interaction
php artisan migrate --no-interaction
```

Migrations create the learning tables and the database-backed session, cache, and queue tables used by the example configuration.

For a local demonstration, populate the sample accounts, sections, and curriculum:

```bash
php artisan db:seed --no-interaction
```

Use the demo seeder with a development database. It creates known credentials and sample content, and updates some existing demo account details and section assignments.

### 4. Start development

```bash
composer run dev
```

The configured processes start the Laravel server, queue listener, and Vite development server. Open [the local application](http://localhost:8000).

Alternatively, run these in separate terminals:

```bash
php artisan serve --host=127.0.0.1 --port=8000 --no-interaction
```

```bash
npm run dev
```

For a local preview with compiled assets, run `npm run build` and then start the Laravel server. Vite does not need to keep running when using the compiled build.

## Demo accounts and curriculum

The development seeder creates these accounts:

| Username | Password | Role |
| --- | --- | --- |
| `student` | `password` | Student |
| `teacher` | `password` | Teacher |
| `content` | `password` | Content administrator |
| `admin` | `password` | System administrator |

On a fresh seeded database, these accounts are approved. The demo student belongs to Grade 10, section Amarillo. The demo teacher is assigned to Amarillo and Mabini. A Grade 11 section named Rizal is also included as sample class data.

| Term | Sample topics |
| --- | --- |
| Term 1 | Linear Equations, Quadratic Equations, Functions |
| Term 2 | Triangle Properties, Area and Perimeter |
| Term 3 | Central Tendency, Basic Probability |

The seeder includes lesson sections, evaluation questions, a Number Match activity, and cumulative assessments for the sample terms. This development material requires teacher or adviser review before classroom use. Demo credentials are intended for local demonstrations.

## Configuration

Application settings live in [config/xplora.php](config/xplora.php). Defaults below assume `.env` was copied from [.env.example](.env.example); settings absent from that file use the configuration defaults.

### Completion, evaluations, and assessments

| Environment variable | Default | Purpose |
| --- | --- | --- |
| `XPLORA_REQUIRE_LESSON` | `true` | Require a recorded lesson view for completion. |
| `XPLORA_REQUIRE_EVALUATION` | `true` | Require a completed topic evaluation. |
| `XPLORA_REQUIRE_ACTIVITY` | `true` | Require a completed activity when a published one exists. |
| `XPLORA_EVALUATION_MUST_PASS` | `false` | Require a passing evaluation attempt for completion. |
| `XPLORA_EVALUATION_MAX_ATTEMPTS` | `0` | Evaluation attempt limit; `0` means unlimited. |
| `XPLORA_ACTIVITY_PASSING_PERCENTAGE` | `60` | Default passing percentage for generated activities. |
| `XPLORA_ASSESSMENT_QUESTIONS_PER_TOPIC` | `3` | Questions selected per topic when building an assessment. |
| `XPLORA_ASSESSMENT_ALLOW_RETRIES` | `true` | Allow repeated term assessment attempts. |
| `XPLORA_NOTE_MAX_BYTES` | `2000000` | Maximum drawing data URL size in bytes. |

### Lesson videos

| Environment variable | Default | Purpose |
| --- | --- | --- |
| `XPLORA_VIDEO_MAX_SECONDS` | `179` | Duration limit validated for manually attached videos. |
| `XPLORA_YOUTUBE_ENABLED` | `true` | Enable automatic YouTube discovery. |
| `XPLORA_YOUTUBE_RESULTS` | `10` | Search result count requested by discovery. |
| `XPLORA_YOUTUBE_CACHE_MINUTES` | `720` | Search result cache lifetime. |
| `XPLORA_YOUTUBE_TIMEOUT` | `15` | Search request timeout in seconds. |
| `XPLORA_YOUTUBE_MAX_SECONDS` | `1500` | Preferred maximum duration for discovered videos. |

YouTube discovery runs on the server, searches using the topic title and objective, and does not require a YouTube API key. Administrators can attach a video manually or request discovery again.

Manual video validation and discovery use separate duration settings. Discovery prefers clips within its budget but can select another result when none fit; it does not enforce a strict duration cap. Search failures return without attaching a new video.

### Mini-game generation

| Environment variable | Default | Purpose |
| --- | --- | --- |
| `XPLORA_AI_ENABLED` | `true` | Permit AI generation when a key is present. |
| `XPLORA_AI_API_KEY` | Empty | Optional server-side provider credential. |
| `XPLORA_AI_BASE_URL` | `https://openrouter.ai/api/v1` | Provider URL selected in the example environment. |
| `XPLORA_AI_MODEL` | `google/gemma-4-31b-it:free` | Model identifier selected in the example environment. |
| `XPLORA_AI_TIMEOUT` | `30` | Provider request timeout in seconds. |
| `XPLORA_AI_ROUNDS` | `6` | Target round count; generation requests at least three. |

The generator uses lesson text and question content to build practice rounds. Saving a lesson generates an activity when a usable one does not already exist. Administrators can explicitly regenerate an existing activity.

When AI is disabled, no key is configured, or the provider returns no usable rounds, the rule-based generator takes over. It derives rounds from existing questions and recognizable arithmetic in lesson text; the available content determines how many rounds it can produce.

The example environment selects OpenRouter. Change the provider and model through configuration, and keep credentials in `.env` for backend use.

### Mail, sessions, and configuration refresh

The example environment uses database-backed sessions, cache, and queues. `MAIL_MAILER=log` writes password reset mail to the application log during development. Configure a delivery mailer and an account recovery email to send reset links to a real inbox.

Contact form enquiries are validated and logged; contact email delivery is not implemented.

After changing `.env`, clear cached configuration:

```bash
php artisan config:clear --no-interaction
```

## Architecture and project structure

Laravel owns routing, authentication, validation, authorization, grading, and persistence. Inertia passes controller data to React pages. Actions handle learning operations, while services handle discovery and content generation.

```text
Browser request
  Laravel route and middleware
  Controller, request validation, and authorization
  Action or service
  Eloquent models and database
  Inertia page props
  React page and shared components
```

| Path | Responsibility |
| --- | --- |
| `app/Actions/` | Submissions, activity grading, progress, game generation, video discovery, and audit logging. |
| `app/Enums/` | Roles, approval and content statuses, question types, and activity types. |
| `app/Http/Controllers/` | Public, authentication, learning, profile, teacher, and administration endpoints. |
| `app/Http/Requests/` | Authentication, profile, content, and submission validation. |
| `app/Http/Middleware/` | Account approval enforcement and shared Inertia data. |
| `app/Models/` | Users, sections, curriculum, attempts, answers, progress, notes, and audit records. |
| `app/Policies/` | Content visibility, submission permissions, and result access. |
| `app/Services/` | AI client, rule-based generation, and cached YouTube search. |
| `app/Support/` | Answer grading and formatting. |
| `config/xplora.php` | Learning and integration settings. |
| `database/migrations/` | Database schema and schema changes. |
| `database/seeders/` | Demo accounts, class sections, and curriculum. |
| `resources/js/pages/` | Public, authentication, student, learning, assessment, teacher, and admin pages. |
| `resources/js/components/` | Shared controls, question rendering, games, and notebook tools. |
| `resources/js/layouts/` | Page shells and navigation for each user area. |
| `resources/css/` | Application styles and bundled font assets. |
| `public/mascot.jpg` | Logo image used by the website and this README. |
| `routes/web.php` | Named application routes. |
| `scripts/` | Browser validation and demo reset utilities. |
| `tests/` | PHPUnit unit and feature coverage. |

### Main application areas

| Route or route group | Purpose |
| --- | --- |
| `/`, `/about`, `/contact` | Public pages. |
| `/login`, `/register`, `/forgot-password` | Authentication and recovery. |
| `/dashboard` | Role-aware dashboard entry point. |
| `/learn` | Term selection and topic learning routes. |
| `/progress`, `/profile` | Personal progress and account settings. |
| `/assessments/{assessment}` | Term assessment access and submission. |
| `/results/evaluations/{attempt}`, `/results/assessments/{attempt}` | Authorized answer review. |
| `/teacher` | Assigned-class monitoring. |
| `/admin` | Content, student monitoring, and system administration. |

The application uses Laravel web routes and session authentication. Inspect the full inventory with `php artisan route:list --except-vendor`.

## Security and data integrity

- Scores, correctness, passing results, and topic completion are calculated on the server.
- Correct answers and choice correctness flags are excluded from student-facing question and game data before submission.
- Policies and capability gates enforce permissions independently of visible controls.
- Students can review their own attempts. Content and system administrators can review student work; teacher access is limited to assigned sections.
- Unpublished learning content is restricted from student access.
- Evaluation and assessment submissions use `client_token` keys to recognize repeated submissions and return the existing attempt.
- Attempt records and submitted answers are persisted within database transactions.
- Authentication and submission routes use throttling, and web forms use Laravel's CSRF protection.
- Pending and rejected accounts are denied sign-in and removed from authenticated sessions.
- School IDs are unique, and registration validates the grade-to-section relationship.
- Administrative changes are recorded through the audit logging action.

## Testing and validation

### Backend tests

```bash
php artisan test --compact
```

Coverage includes grading, submissions, completion rules, authorization, account approval, teacher and admin scope, content management, dynamic content, profile settings, password recovery, search, and pagination.

Tests use an in-memory SQLite database, array-backed cache, sessions, and mail, and synchronous queues as configured in [phpunit.xml](phpunit.xml). Enable the SQLite PDO extension before running the suite.

Run an affected test file during development:

```bash
php artisan test --compact tests/Feature/AccountApprovalTest.php
```

### Frontend checks

```bash
npx tsc --noEmit
npm run build
```

TypeScript checks use [tsconfig.json](tsconfig.json). The build generates Vite assets and the manifest under `public/build`.

### Browser validation

Start the application and either Vite or a compiled asset build first.

```bash
node scripts/dashboard-ux.mjs http://localhost:8000
```

The dashboard script uses demo accounts to check student, teacher, and administrator flows, including mobile overflow, long content, setup states, search, and keyboard interaction with account review dialogs. Fixtures replace browser responses rather than submitting curriculum or account changes. It supports `CHROME_PATH`; otherwise, it uses the standard Windows Chrome installation path.

```bash
node scripts/browser-smoke.mjs http://localhost:8000
```

The broader smoke script exercises authentication, learning, evaluations, activities, assessments, profiles, recovery, and administration, and records console errors, page errors, and failed HTTP responses. It uses a fixed Windows Chrome path and invokes the demo reset utility through `php.bat`.

Run the broader smoke script only against a disposable seeded development database. Its reset utility deletes selected learning records and all password reset tokens, restores demo account details, and removes previous smoke-test records. The script also submits changes through the application.

## Troubleshooting

| Symptom | Checks or action |
| --- | --- |
| Database connection fails | Confirm MySQL is running, the database exists, and credentials and the MySQL PDO driver are correct. |
| Session or cache tables are missing | Run `php artisan migrate --no-interaction` against the intended development database. |
| Vite manifest is missing or assets are unavailable | Run `npm run build`, or keep `npm run dev` running. |
| Environment changes have no effect | Run `php artisan config:clear --no-interaction` and restart relevant development processes. |
| A registered student cannot sign in | Review the pending registration using the system administrator account. |
| A teacher dashboard has no students | Assign sections to the teacher and confirm student section membership. |
| A topic remains unfinished after an evaluation | Check lesson and activity requirements and whether a passing evaluation is required. |
| Password reset email does not arrive | With `MAIL_MAILER=log`, inspect `storage/logs/laravel.log`; for delivery, configure the mailer and recovery email. |
| Video discovery returns no result | Check discovery settings and network access, or attach a video manually. |
| Activities use rule-based rounds | This fallback applies when AI is disabled, unconfigured, unavailable, or returns unusable content. |
| Tests cannot open SQLite | Enable the SQLite PDO extension in the PHP CLI environment. |
| Browser scripts cannot launch Chrome | Check executable paths and the Windows-specific requirements above. |

## Current limitations

- Seeded curriculum and public contact addresses are demonstration content.
- Contact enquiries are logged; contact email delivery is not implemented.
- The teacher submissions list supports answer review but does not persist a separate checked/unchecked status.
- YouTube discovery depends on network access and parsing search responses. Video suitability requires curriculum review.
- Generated activities require educational review and may contain fewer rounds than requested when source content is limited.
- Browser scripts include Windows-specific executable assumptions and require suitable demo data.

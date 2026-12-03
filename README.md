# Stall Alerter

Stall Alerter is a deterministic Laravel 12 CLI tool for a small recruitment team. It reads a
hiring-board CSV, finds active candidates who have not moved for a configurable number of days,
assigns a follow-up priority, suggests a next action, and writes a draft report for recruiter review.

It never sends messages, updates candidate statuses, or makes hiring decisions.

## Requirements

- PHP 8.3+ (verified locally with PHP 8.5.4)
- Composer 2+
- Laravel 12 dependencies in `composer.json`
- MySQL 8+ only if you want the Laravel skeleton's framework database features; Stall Alerter itself
  does not query a database

Node.js, a frontend framework, an external AI API, and a messaging service are not required.

## Installation

```bash
cd /home/aravindhan/projects/stall-alerter
composer install
cp .env.example .env
php artisan key:generate
```

Default MySQL settings in `.env`/`.env.example`:

```ini
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=root
DB_PASSWORD=
```

Create the `laravel` database in MySQL and run `php artisan migrate --force` if you need the
skeleton tables. Tests use `laravel_test` as configured in `phpunit.xml`. Stall Alerter does not
need either database to detect stalls.

Sessions and cache use file storage and the queue uses `sync`, so the CLI and local web route do not
depend on database-backed sessions. Run `php artisan optimize:clear` after changing these values if
config is cached.

## Run the tool

From the project root:

```bash
php artisan candidates:check-stalls
```

With options:

```bash
php artisan candidates:check-stalls --days=7
php artisan candidates:check-stalls --days=4 --input=data/hiring_board.csv --output=output/follow_up_report.csv
```

- `--days` — minimum inactivity days before a follow-up is flagged; default `7`.
- `--input` — CSV path relative to the project root, or an absolute path.
- `--output` — report CSV path relative to the project root, or an absolute path.

## Reference date and rules

The reference date is fixed at `2026-12-01` so results are reproducible and do not depend on the
system clock. Inactivity is the number of full calendar days between `last_activity_date` and that
reference date.

| Inactivity | Priority | Suggested action |
|---|---|---|
| 10+ days | High | Contact candidate and investigate the delay |
| 7–9 days | Medium | Ask recruiter to review candidate progress |
| Below 7 days | Not flagged at the default threshold | Continue normal monitoring |
| Below 7 days, only when `--days` is explicitly lower | Low | Continue normal monitoring |

A candidate is flagged only when `inactivity_days >= --days`. Candidates with status `closed`,
`rejected`, `withdrawn`, `hired`, `inactive`, or `on hold` are excluded. Invalid or future dates are
skipped with a warning.

## Input CSV

Default input: `data/hiring_board.csv`

Required header:

```csv
candidate_id,candidate_name,job_role,current_stage,last_activity_date,recruiter,status
```

Dates must use `Y-m-d`. The sample contains exactly 20 fictional candidates. The five planted
records A–E have 12, 10, 8, 6, and 4 inactive days; expected answers are stored separately in
`data/expected_results.json`, never in the input CSV.

## Output CSV

Default output: `output/follow_up_report.csv`

The report contains one row per follow-up, sorted by inactivity descending. Headers:

```csv
candidate_id,candidate_name,job_role,current_stage,last_activity_date,inactivity_days,recruiter,status,priority,suggested_next_action,human_review_required,threshold_days,reference_date
```

`human_review_required` is `true` for every row. The terminal report also prints a summary and a
draft-only reminder. At the default threshold, the sample produces three rows (A, B, C). With
`--days=4`, it produces five rows (A–E).

## Human in the loop

Every recommendation is a draft. The command only reads the input CSV and writes the output CSV.
It does not send email, WhatsApp, or any other message; does not change statuses; and does not make
hiring or rejection decisions.

## Tests and code quality

```bash
php artisan test
vendor/bin/phpunit --testdox tests/Feature/StallDetectionTest.php
vendor/bin/pint --test
```

Latest full suite result: `Tests: 16 passed (79 assertions)`.
Latest feature-suite result: `OK (14 tests, 77 assertions)`.
`phpunit.xml` points database tests at MySQL database `laravel_test`; the current tests do not open
a database connection, so they run even if MySQL is not available.

## Project files

- `app/Console/Commands/DetectStalledCandidates.php` — input, output, validation display, and report presentation
- `app/Services/StallDetectionService.php` — CSV parsing, date math, rules, priorities, and actions
- `tests/Feature/StallDetectionTest.php` — acceptance and edge-case tests
- `data/hiring_board.csv` — synthetic 20-candidate input
- `data/expected_results.json` — planted answers and threshold expectations
- `output/follow_up_report.csv` — generated draft report
- `.env.example`, `config/database.php`, `config/queue.php`, `phpunit.xml`, `composer.json` — MySQL configuration
- `intent.md`, `Final directive.md`, `evidence.md` — Quest documentation

## Specification conflict

The Quest asks for five detections at the default seven-day threshold, but the specified planted
periods (12/10/8/6/4 days) allow only three under the stated rule. The user chose “rules win”:
default-7 detection is 3, and the five-detection check uses `--days=4`. This is recorded as a failed
acceptance target in `evidence.md`.

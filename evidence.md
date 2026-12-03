# Evidence

## Acceptance targets and actual results

| Metric | Target | Actual | Status |
|---|---:|---:|---|
| Total candidates | 20 | 20 | Pass |
| Planted stalled candidates | 5 | 5 (C-001…C-005) | Pass |
| Correctly detected at default 7 days | 5 | 3 (C-001, C-002, C-003) | **Failed target** by user-approved rules-win decision |
| Missed candidates | 0 | 0 rule-eligible; 2 planted (C-004/C-005) are below 7 days | **Failed target** as written; not rule violations |
| False positives | 0 | 0 | Pass |
| Priority assignment | 100% | 100% of follow-up rows | Pass |
| Suggested action available | 100% | 100% of follow-up rows | Pass |
| Human approval | Required for every follow-up | `human_review_required=true` on every report row | Pass |
| Daily manual processing time | 20 minutes | Not measured in this environment | Target only |
| Target automated review time | 2 minutes | Not measured in this environment | Target only |
| Target time saved | 18 minutes | Not measured in this environment | Target only |

## True positives, false positives, false negatives

- Default `--days=7`: true positives 3 (A/B/C); false positives 0; false negatives 0 among
  rule-eligible candidates. D (6 days) and E (4 days) are intentionally below the default threshold.
- Custom `--days=4`: true positives 5 (A–E); false positives 0; false negatives 0.
- Inactive-status controls C-006 (Hired, 13 days), C-007 (Withdrawn, 11 days), C-008 (Closed, 7 days),
  and C-009 (Rejected, 9 days) were excluded in both runs.

## Test execution evidence

Commands actually run from the project root:

```text
php artisan test
Tests: 16 passed (79 assertions)
Duration: 0.41s (latest re-run; under 1s in all runs)

vendor/bin/phpunit --testdox tests/Feature/StallDetectionTest.php
PHPUnit 11.5.58 by Sebastian Bergmann and contributors.
Runtime: PHP 8.5.4
OK (14 tests, 77 assertions)
Time: 00:00.280, Memory: 34.00 MB

vendor/bin/pint --test
{"tool":"pint","result":"passed"}

php -l app/Services/StallDetectionService.php
php -l app/Console/Commands/DetectStalledCandidates.php
php -l tests/Feature/StallDetectionTest.php
No syntax errors detected in each file.

After changing session/cache/queue defaults to file/sync:
php artisan serve --host=127.0.0.1 --port=8765 + curl /
http_code=200 bytes=80650 query_exception=no server_log_query_exception=no

After changing the database default to MySQL:
php artisan tinker --execute="echo config('database.default')..."
default=mysql host=127.0.0.1 port=3306 db=laravel user=root queue_batch=mysql queue_failed=mysql
mysqladmin --host=127.0.0.1 --port=3306 --user=root ping
mysqld is alive
mysql ... CREATE DATABASE IF NOT EXISTS laravel / laravel_test
php artisan migrate --force for both databases
3 migrations ran in each database; migrate:status showed [1] Ran for all three
```

One test initially failed because the CSV helper counted the trailing newline as an extra row. The
helper was corrected to filter blank lines, and the full suite was re-run successfully.

## Command execution evidence

```text
php artisan candidates:check-stalls
Reference date: 2026-12-01 | Threshold: 7+ days | Evaluated: 16
C-001 Candidate A 12 days High    Contact candidate and investigate the delay
C-002 Candidate B 10 days High    Contact candidate and investigate the delay
C-003 Candidate C 8 days  Medium  Ask recruiter to review candidate progress
Summary: 3 follow-up(s) | 4 excluded inactive status | 0 skipped row(s)
Draft only: no messages sent, no statuses changed, human review required.
```

Comparison with `data/expected_results.json`:

```text
default expected=C-001,C-002,C-003 actual=C-001,C-002,C-003 match=yes
false positives=0 false negatives=0

days4 expected=C-001,C-002,C-003,C-004,C-005 actual=C-001,C-002,C-003,C-004,C-005 match=yes
rows=5 false positives=0 false negatives=0
```

Generated report: `output/follow_up_report.csv`. Its rows and `human_review_required=true` values
were inspected directly after execution.

## Manual versus automated time

- Manual baseline: 20 minutes per day (customer-supplied target; not measured here).
- Automated review target: 2 minutes per day (target; not measured here).
- Time-saved target: 18 minutes per day (target; not measured here).
- Automated command execution is under one second in the runs above, but that excludes human
  review. No measured time-saving claim is made.

## Reused tools and libraries

- Laravel 12 Artisan: automatic command discovery, `$signature` options, `$this->table`, and the
  `$this->artisan()` test helper.
- Native PHP CSV functions: `fgetcsv` and `fputcsv`; availability was checked locally with
  `function_exists`, together with `str_getcsv`.
- Laravel filesystem: `File::exists`, `File::get`, `File::ensureDirectoryExists`, `File::put`.
- Carbon 3: `CarbonImmutable::createFromFormat`, `diffInDays`, `greaterThan`, `toDateString`.
- PHPUnit 11 through Laravel: assertions, `expectException`, and feature tests.
- Current Laravel, Carbon, and PHPUnit documentation was queried through Context7 before coding.
- Laravel database configuration: MySQL connection via `pdo_mysql`; PDO drivers were checked locally.
- No extra packages were installed beyond the Laravel 12 skeleton's standard dependencies.

## AI contribution and human corrections

- AI assistance scaffolded the Laravel project, drafted the synthetic dataset, service, command,
  tests, and documentation.
- Planted date arithmetic was independently recomputed with PHP `DateTimeImmutable` before the CSV
  was written; all five periods matched.
- The user resolved the specification conflict with “rules win” before detection was implemented.
- Source and expected-answer files were inspected directly; the failing CSV-reader test was fixed;
  Laravel Pint fixes were applied and the full suite was re-run.
- No LLM decided whether a candidate was stalled: detection is deterministic rule evaluation.
- On user request, AI updated env, config, Composer scripts, PHPUnit config, and docs from SQLite to
  MySQL; local database creation and migration results were verified directly.

## Known limitations

- The reference date is fixed; there is no CLI option for a different reference date.
- CSV dates must be strict `Y-m-d`; malformed or future dates are skipped with warnings.
- The priority table has no native tier below seven days, so explicitly lowering `--days` below
  seven uses a documented `Low` priority extension.
- Stall Alerter itself has no database, UI, integrations, or automatic follow-up delivery by design;
  MySQL is configured only for Laravel skeleton framework features.
- MySQL credentials use local defaults (`root`, empty password); replace them in `.env` elsewhere.
- The “five detected at default seven days” acceptance target remains unmet because it conflicts
  with the supplied planted periods and the detection rule.
- Manual and automated review times were not measured, so the 18-minute saving is only a target.

## Old working habit dropped

The dropped habit was manually scanning a live board against the current date and relying on
memory to decide who needed follow-up. It was replaced by a fixed reference date, a deterministic
service with explicit rules, separately documented planted answers, automated tests, and a
draft-only CSV report that requires recruiter approval.

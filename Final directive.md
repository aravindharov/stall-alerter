# Final Directive

## Instructions given to AI development tools

- Use PHP 8.3+, Laravel 12, Composer, Artisan, native PHP CSV functions, Laravel filesystem,
  Carbon, and PHPUnit. Do not add Python, Node.js, a frontend, a database, or extra packages.
- Inspect the existing directory before creating anything; do not overwrite existing projects.
- Create a synthetic 20-candidate CSV with exactly five planted records using fictional names.
- Keep business rules in `StallDetectionService`; keep I/O and presentation in the Artisan command.
- Never send messages, update statuses, or make hiring decisions. Every recommendation is a draft.
- Write automated tests, actually run them, inspect the CSV input and output, and never fabricate
  measured results.
- Resolve the conflict between 12/10/8/6/4-day planted records and the “five detections at 7 days”
  target according to the user's decision: **rules win**.

## Development decisions

- A fresh Laravel 12 app was created at `stall-alerter` because no Stall Alerter project existed.
- Reference date is fixed at `2026-12-01`; all inactivity is full calendar days from that date.
- A candidate is flagged only when `inactivity_days >= --days`; the default is 7.
- Inactive statuses are excluded case-insensitively: `closed`, `rejected`, `withdrawn`, `hired`,
  `inactive`, `on hold`, `on-hold`.
- Invalid or future dates are skipped with a warning rather than guessed or flagged.
- For custom thresholds below 7, a flagged candidate with fewer than 7 inactive days receives
  `Low` priority and `Continue normal monitoring`, because the absolute priority table has no tier
  for that case. This is an explicit extension so the `--days=4` verification can still produce five
  draft follow-ups with 100% priority/action coverage.
- The CSV report contains one row per follow-up (stalled candidate), not every evaluated row, so
  every row is a draft requiring human review.
- No external packages were installed beyond the Laravel 12 skeleton's standard dependencies.
- On user request, the Laravel skeleton's default database connection was changed from SQLite to
  MySQL in `.env`, `.env.example`, `config/database.php`, `config/queue.php`, and `phpunit.xml`. The
  generated SQLite file and its Composer touch hook were removed. Credentials use local defaults
  and can be replaced with real values in `.env`.

## Where AI-generated output was checked

- Laravel 12 Artisan option syntax and filesystem usage were checked against current framework
  documentation through Context7 before implementation.
- Carbon `diffInDays` behaviour was checked against current Carbon documentation.
- PHPUnit data-provider/assertion patterns were checked against current PHPUnit documentation.
- Native CSV availability was checked locally with `function_exists` for `fgetcsv`, `fputcsv`, and
  `str_getcsv`.
- Planted date arithmetic was independently recomputed with PHP's `DateTimeImmutable` before the
  CSV was written.
- The generated CSV, expected-answer JSON, service, command, tests, and final report are verified
  by executing the test suite and the Artisan command; results are recorded in `evidence.md`.

## Corrections made during development

- The spec conflict was identified before implementation and resolved by the user as “rules win.”
  Consequently, the default-threshold expected count is 3 and the five-detection check uses
  `--days=4`.
- Initial recent-activity candidate dates were adjusted so that no additional active candidate has
  four or more inactive days; otherwise the `--days=4` verification would have produced more than
  five follow-ups.
- The first test run failed because the CSV-reading test helper treated the trailing newline as an
  extra row. Blank lines are now filtered before `str_getcsv`, and the suite was re-run successfully.
- Laravel Pint changed `!File::exists` to `! File::exists` and `new DateTimeImmutable` to
  `new DateTimeImmutable()`. The suite was re-run after those formatting fixes.
- A web request initially failed because the Laravel skeleton defaults sessions, cache, and queue
  to the database while this environment had no SQLite PDO driver. `.env` and `.env.example` were
  changed to `SESSION_DRIVER=file`, `CACHE_STORE=file`, and `QUEUE_CONNECTION=sync`; cached config
  was cleared; and an HTTP request to `/` returned 200 with no `QueryException`.
- After the user requested MySQL, SQLite references were removed from project configuration and
  docs. Local `laravel` and `laravel_test` databases were created and the skeleton migrations ran
  successfully against both, so connectivity is evidenced rather than assumed.

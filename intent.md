# Stall Alerter – Intent

## Customer problem

A three-person recruitment team manually scans a hiring board each day to spot candidates whose
progress has stopped. They want a deterministic CLI tool that reads the board, finds candidates
who have not moved for a set number of days, ranks the follow-ups, and suggests a next action.
The tool must never contact anyone or change hiring data by itself; a recruiter stays in control.

## Why Stall Alerter was selected

It is a narrow, testable workflow with a small data format and explicit rules. A CLI tool can
deliver the value without a UI, database, external AI service, or messaging integration, which
fits the four-hour time box and the human-in-the-loop requirement.

## Acceptance criteria (numbers)

Targets from the Quest and the decisions made before implementation:

| Metric | Target | Decision before implementation |
|---|---:|---|
| Total candidates | 20 | 20 synthetic rows |
| Planted stalled candidates | 5 | A–E with 12/10/8/6/4 inactive days |
| Correctly detected at default 7 days | 5 | **Conflict:** the stated rule only detects 3 (12/10/8). User chose “rules win”; D (6) and E (4) are negative controls at default. |
| Missed candidates | 0 | 0 among candidates eligible at the configured threshold |
| False positives | 0 | 0; inactive statuses and recent candidates are excluded |
| Priority assignment | 100% | High >=10, Medium 7–9, Low only when a custom threshold below 7 is explicitly used |
| Suggested action available | 100% | Every follow-up row has an action |
| Human approval | Required for every follow-up | `human_review_required=true` on every row; no sending or status updates |
| Daily manual processing time | 20 minutes | Baseline supplied by customer |
| Target automated review time | 2 minutes | Target recorded in evidence, not claimed as measured |
| Target time saved | 18 minutes | 20 − 2; target only |

The five planted records are retained exactly as specified. At `--days=4` all five are detected.
At the default `--days=7`, exactly three are detected. This mismatch with the Quest's
“five detected” target is recorded as a failed acceptance target, not hidden.

## Scope limitations and excluded features

Included: Laravel 12 Artisan CLI, native PHP CSV handling, Laravel filesystem facade, Carbon date
math, PHPUnit tests, synthetic data, expected-answer JSON, a CSV follow-up report, and MySQL
configuration for the Laravel skeleton's framework defaults.

Excluded: web UI, authentication, database use by Stall Alerter, email, WhatsApp, external AI APIs,
real candidate data, multi-tenancy, Docker, automatic status changes, and hiring/rejection decisions.

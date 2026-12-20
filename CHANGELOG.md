# Changelog

All notable changes to `doss/queue-pilot` are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and the project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added
- Package scaffold: service provider, `config/queue-pilot.php`, publishable
  migrations for `queue_pilot_jobs` and `queue_pilot_metrics`.
- `QueuePilot::auth()` / `QueuePilot::authManage()` and the
  `viewQueuePilot` / `manageQueuePilot` gates.
- Testbench workbench with demo jobs on the `high` and `default` queues.
- Driver-agnostic job tracking from queue events (`JobQueued`, `JobProcessing`,
  `JobProcessed`, `JobFailed`, `JobExceptionOccurred`,
  `JobReleasedAfterException`) into `queue_pilot_jobs`, matched by job UUID.
  Tracking is fail-safe, honours ignore lists, payload storage and size limits,
  and can write to a separate DB connection.
- Per-minute metrics aggregation into `queue_pilot_metrics`.
- `TrackedJob` model and factory; `JobRepository` + `JobFilters` with status,
  queue, connection, job class, search, tag, date range and runtime filters,
  sorting, pagination and retry-chain lookup.
- Dashboard routes (configurable path, domain and middleware) with their own
  Inertia middleware and root view (`queue-pilot::app`). The host app's own
  Inertia middleware is excluded from these routes and its shared props are
  dropped, so the two never interfere. Works with inertia-laravel 2.x and 3.x.
- Controllers for the dashboard, jobs list, job detail, failed jobs and queues,
  with deferred props for slow data.
- Asset versioning from the published Vite manifest, an "outdated assets"
  flag and a notice when assets were never published; Vite HMR support.
- Queue inspectors (database, Redis, generic size-only, null) behind a
  `QueueInspector` contract, extensible per driver.
- Dashboard stats, per-queue breakdown and failure groups.
- Import of failures from Laravel's native `failed_jobs` (via `queue.failer`).
- Payloads shown with sensitive keys masked and the serialized job command
  expanded safely (no `unserialize()`).
- React 19 + TypeScript dashboard (Inertia v3 client, Tailwind v4,
  Radix-based components), shipped pre-built in `dist/`:
  - Dashboard: overview tiles, throughput chart (1h / 24h / 7d) with a table
    view, per-queue breakdown, live refresh.
  - Jobs: filters kept in the URL (status, queue, connection, job class,
    tag, search, date range, minimum runtime), sorting, pagination.
  - Job detail: timeline, payload tree, exception with stack trace, retry
    history, tags, CLI commands.
  - Failed jobs: most common failures, filterable list.
  - Queues: live sizes per driver and a peek at the next pending jobs.
  - Light/dark/system theme, flash toasts, "assets out of date" banner.
- Typed route helper fed by the server's route map (no Ziggy).
- Job actions, each an action class (`RetryJob`, `RerunJob`, `DeleteJob`,
  `FlushFailedJobs`, `ClearQueue`, `PauseQueue`) behind a FormRequest that
  checks `manageQueuePilot`:
  - Retry a failed job, optionally onto another queue. The retry is pushed
    as a new tracked copy linked to the original (`retried_from_uuid`), with
    attempts reset and `retryUntil` refreshed; `JobRetryRequested` fires and
    the native `failed_jobs` record is forgotten, like `queue:retry`. Jobs
    in a batch keep their UUID so batch bookkeeping stays correct.
  - Run a completed job again (not for batched jobs or truncated payloads).
  - Delete finished jobs, flush failed jobs (optionally only those older
    than N hours), clear a queue, and pause/resume a queue (Laravel 12+).
  - Drivers that cannot queue a raw payload (`sync`, `null`, `deferred`,
    `background`) are refused with a clear message.
- Bulk retry/delete for selected jobs or every job matching the filters.
  Selections above `bulk.batch_threshold` run in the background as a
  `Bus::batch` of `bulk.chunk_size` chunks (plain queued chunks when the
  `job_batches` table is missing).
- Audit log of every action (who, what, which jobs) to the
  `queue-pilot.audit.channel` log channel.
- UI: action buttons with confirmation dialogs on the job page, row selection
  and a bulk bar on the job lists, "Retry all"/"Delete all" on the failed
  page, pause/resume/clear on the queues page, "Retried" marker on failed jobs
  that already have a newer copy. Actions are hidden from view-only users.
- `queue-pilot:install`: publishes the config, the migrations (only those the
  app does not have yet, so it can run again) and the assets, then prints the
  next steps.
- `queue-pilot:publish [--force]`: republishes the assets when they are
  outdated, removing the files of the previous build.
- `queue-pilot:prune [--hours=]`: deletes tracked jobs past their per-status
  retention, in chunks, keeping failures that are still in `failed_jobs`, and
  metric buckets past the new `queue-pilot.metrics.retention`.
- `queue-pilot:retry {uuid*|all} [--queue=]`: retries failed jobs from the
  command line (including failures recorded before installation), with the
  same rules and audit log as the dashboard.
- A QueuePilot section in `php artisan about` (assets status, path, DB
  connection).
- GitHub Actions: tests on PHP 8.2–8.4 × Laravel 11–13 × inertia-laravel 2/3
  (with Redis), on MySQL 8.4, MariaDB 11 and PostgreSQL 17, Larastan (level 6)
  and Pint, and a frontend job (typecheck, lint, format, Vitest, build, and a
  check that `dist/` matches the sources).
- Full README: installation, upgrading, authorization, driver capabilities,
  pruning, commands, configuration reference, FAQ and contributing guide.

### Fixed
- Apps that use immutable dates (`Date::use(CarbonImmutable::class)`, as
  Laravel's starter kits do): the dashboard no longer fails with a TypeError,
  and jobs are tracked again (every tracking write failed silently). Dates now
  come from the `Date` facade and are typed as `CarbonInterface`.
- PostgreSQL: searching the jobs list for text that isn't a UUID, and opening
  an unknown job, no longer fail on the `uuid` column (unknown jobs are a 404).
- PostgreSQL: a failed tracking write, retry push, bulk batch or queue
  inspection no longer aborts a transaction the job or the caller has open
  (they run in a savepoint).
- The legacy `database` failed-job provider is no longer queried by UUID.
- MySQL/MariaDB: flushing failed jobs no longer fails (error 1093, an update
  with a subquery on the same table); it now works in chunks.
- MySQL/MariaDB: live sizes of `database` queues work (an alias was the
  reserved word `delayed`).

### Changed
- Requires `laravel/framework` instead of individual `illuminate/*`
  components (form requests and queued jobs need the full framework).
- Date filters without a UTC offset are read in the dashboard's display
  timezone (`queue-pilot.timezone`, else `app.timezone`).

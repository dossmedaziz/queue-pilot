# Changelog

All notable changes to `acme/queue-pilot` are documented in this file.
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

### Changed
- Date filters without a UTC offset are read in the dashboard's display
  timezone (`queue-pilot.timezone`, else `app.timezone`).

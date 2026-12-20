# QueuePilot

[![Tests](https://github.com/dossmedaziz/queue-pilot/actions/workflows/tests.yml/badge.svg)](https://github.com/dossmedaziz/queue-pilot/actions/workflows/tests.yml)
[![Frontend](https://github.com/dossmedaziz/queue-pilot/actions/workflows/frontend.yml/badge.svg)](https://github.com/dossmedaziz/queue-pilot/actions/workflows/frontend.yml)
[![Latest version](https://img.shields.io/packagist/v/doss/queue-pilot.svg)](https://packagist.org/packages/doss/queue-pilot)
[![License](https://img.shields.io/packagist/l/doss/queue-pilot.svg)](LICENSE.md)

A dashboard to monitor and manage your Laravel queues: every job's history,
failures grouped by exception, live queue sizes, and retry, re-run, delete,
pause and clear actions.

It works with any queue driver, on Laravel 11, 12 and 13. The dashboard is a
React + Inertia app shipped pre-built, so your application does **not** need
Node, React, Inertia or Vite, and it never touches your own frontend.

<!-- Screenshots: add images to docs/screenshots/ and reference them here. -->
| Dashboard | Jobs | Job detail |
|---|---|---|
| _screenshot coming soon_ | _screenshot coming soon_ | _screenshot coming soon_ |

- [Requirements](#requirements)
- [Installation](#installation)
- [Upgrading](#upgrading)
- [Authorization](#authorization)
- [Supported queue drivers](#supported-queue-drivers)
- [Pruning](#pruning)
- [Artisan commands](#artisan-commands)
- [Configuration](#configuration)
- [FAQ](#faq)
- [Contributing](#contributing)

## Features

- **Job history for every driver.** QueuePilot records each job's lifecycle
  (queued, delayed, processing, completed, failed, released) from Laravel's
  queue events, with timings, attempts, worker, exception and payload.
- **Dashboard:** throughput and failures over 1 hour, 24 hours or 7 days,
  runtime and failure rate, a per-queue breakdown and the most common
  failures. Pages refresh themselves, with a pause toggle.
- **Jobs list** with filters for status, queue, connection, job class, text,
  tag, date range and runtime, all kept in the URL so you can share a view.
- **Job detail:** timeline, payload (with secrets masked), stack trace with
  your app's frames highlighted, retry history and tags.
- **Failed jobs**, including failures recorded in `failed_jobs` before
  QueuePilot was installed, grouped by exception message.
- **Actions:** retry (also onto another queue), re-run a completed job,
  delete, bulk retry/delete (queued as a batch when large), flush failed
  jobs, clear a queue, pause/resume a queue (Laravel 12+). Every action is
  written to an audit log.
- **Separate view and manage permissions**, light and dark mode, and a
  responsive, keyboard-accessible UI.

## Requirements

| | |
|---|---|
| PHP | 8.2+ (8.3+ for Laravel 13) |
| Laravel | 11.x, 12.x, 13.x |
| inertia-laravel | 2.x or 3.x (installed for you if your app doesn't use Inertia) |
| Database | MySQL / MariaDB, PostgreSQL or SQLite, for QueuePilot's own tables |

## Installation

```bash
composer require doss/queue-pilot
php artisan queue-pilot:install
php artisan migrate
```

`queue-pilot:install` publishes the config file (`config/queue-pilot.php`), the
migrations and the frontend assets (to `public/vendor/queue-pilot`). Running it
again is safe: an existing config file is kept and migrations that were already
published are not copied again.

Open `/queue-pilot`. In the `local` environment it is open to everyone; see
[Authorization](#authorization) for other environments.

Jobs are tracked from the moment the package is installed. Failures that are
already in Laravel's `failed_jobs` table are imported, so they show up too.

> QueuePilot has its own Inertia middleware and Blade root view, applied only
> to its own routes. If your app also uses Inertia, its middleware and shared
> props are kept out of the dashboard, and the dashboard never affects your
> pages.

## Upgrading

After updating the package, republish its assets (the dashboard shows a notice
when they are outdated):

```bash
php artisan queue-pilot:publish
```

Laravel's default `composer.json` already runs
`php artisan vendor:publish --tag=laravel-assets --force` after
`composer update`, which includes QueuePilot's assets. Check the
[CHANGELOG](CHANGELOG.md) for new migrations or config options.

## Authorization

Viewing the dashboard is allowed in the `local` environment only, unless you
define a `viewQueuePilot` gate. Actions (retry, re-run, delete, flush, clear,
pause) also go through a `manageQueuePilot` gate; without one, anyone who can
view the dashboard can also manage it.

```php
// App\Providers\AppServiceProvider::boot()
use App\Models\User;
use Illuminate\Support\Facades\Gate;

Gate::define('viewQueuePilot', fn (User $user) => $user->isAdmin() || $user->isSupport());
Gate::define('manageQueuePilot', fn (User $user) => $user->isAdmin());
```

The gates need a logged-in user. For anything else (an IP allow-list, a
header set by your proxy...), use callbacks instead. They replace the gates,
including the `local` exception:

```php
use Dossmedaziz\QueuePilot\QueuePilot;
use Illuminate\Http\Request;

QueuePilot::auth(fn (Request $request) => in_array($request->ip(), ['10.0.0.5'], true));
QueuePilot::authManage(fn (Request $request) => $request->user()?->isAdmin() ?? false);
```

The dashboard's routes use the `web` middleware group by default; add `auth`
(or anything else) in `queue-pilot.middleware`. Users who may view but not
manage see the dashboard without any action buttons.

Every action is written to the log channel named in `queue-pilot.audit.channel`
(`QUEUE_PILOT_LOG_CHANNEL`, default: the app's default channel), with the
user, their IP (or `console` for Artisan) and the jobs involved.

## Supported queue drivers

Job history, failures and actions work with every driver, because they come
from queue events. What differs is the live view of a queue:

| Driver | Job history | Live queue size | Pending / delayed / reserved | Pending jobs list | Retry & re-run |
|---|:-:|:-:|:-:|:-:|:-:|
| `database` | ✓ | ✓ | ✓ | ✓ | ✓ |
| `redis` | ✓ | ✓ | ✓ | ✓ | ✓ |
| `sqs` | ✓ | ✓ | pending only | – | ✓ |
| `beanstalkd` | ✓ | ✓ | pending only | – | ✓ |
| `sync` | ✓ | – | – | – | – |
| other drivers | ✓ | – | – | – | ✓ |

Where live data isn't available, queue sizes are counted from QueuePilot's own
records. Pausing queues needs Laravel 12+; clearing a queue needs a driver that
supports `queue:clear`.

You can add live inspection for another driver by implementing
`Dossmedaziz\QueuePilot\Inspectors\QueueInspector` and registering it:

```php
use Dossmedaziz\QueuePilot\Inspectors\InspectorManager;

$this->app->make(InspectorManager::class)->extend('rabbitmq', fn ($app, string $connection, array $config) => new RabbitInspector(...));
```

## Pruning

QueuePilot keeps a row per job. Schedule the prune command to delete old ones:

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('queue-pilot:prune')->hourly();
```

How long jobs are kept is set per status in `queue-pilot.retention` (hours,
counted from when the job finished): completed jobs 24 hours, everything else 7
days by default. `--hours=N` applies one age to every status. Failed jobs still
in Laravel's `failed_jobs` table are kept, because the dashboard would import
them again; prune those with `php artisan queue:prune-failed`. Metrics are kept
for `queue-pilot.metrics.retention` hours.

## Artisan commands

| Command | What it does |
|---|---|
| `queue-pilot:install` | Publish the config, migrations and assets, and print the next steps |
| `queue-pilot:publish [--force]` | Republish the assets when they are outdated (`--force`: always) |
| `queue-pilot:prune [--hours=]` | Delete tracked jobs and metrics past their retention |
| `queue-pilot:retry {uuid* \| all} [--queue=]` | Retry failed jobs, like the dashboard's Retry button |

`queue-pilot:retry all` retries every failed job that has not been retried yet.
Unlike `queue:retry`, `--queue` is the queue to push the jobs onto (as with
"Retry on another queue" in the dashboard), not a filter. `php artisan about`
shows QueuePilot's status, including whether the assets are up to date.

## Configuration

Publish the config file with `php artisan queue-pilot:install` (or
`php artisan vendor:publish --tag=queue-pilot-config`). Every option:

| Key | Default | Description |
|---|---|---|
| `enabled` | `true` (`QUEUE_PILOT_ENABLED`) | Master switch: tracking and dashboard routes. |
| `path` | `queue-pilot` (`QUEUE_PILOT_PATH`) | URL path of the dashboard. |
| `domain` | `null` (`QUEUE_PILOT_DOMAIN`) | Serve the dashboard on this (sub)domain only. |
| `middleware` | `['web']` | Middleware for the dashboard routes. Authorization is always added. |
| `database.connection` | `null` (`QUEUE_PILOT_DB_CONNECTION`) | Connection for QueuePilot's tables (null: the default). See the [FAQ](#faq). |
| `store_payload` | `true` (`QUEUE_PILOT_STORE_PAYLOAD`) | Store job payloads (needed to show them and to re-run completed jobs). |
| `max_payload_size` | `65536` | Bytes of payload stored; larger payloads are truncated. |
| `max_trace_size` | `65536` | Bytes of stack trace stored. |
| `masked_keys` | `password`, `token`, `secret`, `api_key`... | Payload keys shown as `********`, at any depth, case-insensitive. |
| `ignore.jobs` | `[]` | Job classes never tracked (wildcards allowed, e.g. `App\Jobs\Heartbeat*`). |
| `ignore.queues` | `[]` | Queues never tracked. |
| `retention.completed` | `24` | Hours to keep completed jobs (null: forever). |
| `retention.failed` | `168` | Hours to keep failed jobs. |
| `retention.default` | `168` | Hours to keep jobs in any other status. Any status can have its own key. |
| `metrics.enabled` | `true` (`QUEUE_PILOT_METRICS`) | Aggregate per-minute metrics for the dashboard charts. |
| `metrics.retention` | `168` | Hours of metrics to keep (the 7-day chart needs 168). |
| `poll_interval` | `5000` | Auto-refresh interval of live pages, in milliseconds. |
| `per_page` | `25` | Default page size (25, 50 or 100). |
| `date_format` | `Y-m-d H:i:s` | Format of exact dates. |
| `timezone` | `null` | Display timezone (null: `app.timezone`). |
| `bulk.batch_threshold` | `100` | Bulk actions on more jobs than this run in the background. |
| `bulk.chunk_size` | `100` | Jobs per background chunk. |
| `bulk.connection` / `bulk.queue` | `null` | Where the background bulk jobs are queued. |
| `audit.channel` | `null` (`QUEUE_PILOT_LOG_CHANNEL`) | Log channel for the audit log. |

## FAQ

**Why don't I see jobs that were dispatched before I installed QueuePilot?**
Laravel keeps no history of queued or completed jobs, so QueuePilot records
them as they happen. Failures are the exception: those already in Laravel's
`failed_jobs` table are imported.

**Why do some jobs disappear when the transaction that dispatched them is
rolled back?** QueuePilot's rows are written on your default database
connection, so they are part of any transaction that is open at the time. Set
`QUEUE_PILOT_DB_CONNECTION` to a separate connection (it can point at the same
database) to keep them independent. Tracking errors never make a job fail.

**Does it slow my jobs down?** Each job causes a few small writes (queued,
started, finished). They never throw: errors are logged and the job carries
on. Turn off `store_payload` or `metrics.enabled` to write less.

**Why is "Run again" disabled for a job?** Its payload wasn't stored
(`store_payload` is off) or was truncated because it was larger than
`max_payload_size`.

**The dashboard says its assets are outdated.** Run
`php artisan queue-pilot:publish` after each upgrade (see [Upgrading](#upgrading)).

**I get a 403 in production.** Define the `viewQueuePilot` gate or a
`QueuePilot::auth()` callback (see [Authorization](#authorization)).

**Does it work with Horizon?** Yes. Horizon runs Redis queues with the same
queue events, so QueuePilot records them, and the two dashboards can be used
side by side.

**Why can't I pause a queue?** Pausing needs Laravel 12 or newer; the controls
are hidden on Laravel 11.

## Contributing

Pull requests are welcome. Please add tests for your change and run the
checks below.

```bash
composer install
composer build      # create the workbench SQLite DB, migrate, publish assets
composer serve      # http://127.0.0.1:8000/queue-pilot
composer worker     # in another terminal: process jobs
vendor/bin/testbench demo:dispatch --count=5   # dispatch demo jobs on two queues

composer test       # Pest
composer analyse    # Larastan
composer format     # Pint
```

The workbench is a Testbench app (`workbench/`) with demo jobs that succeed,
fail, run slowly and are delayed. To run the tests against MySQL, MariaDB or
PostgreSQL instead of in-memory SQLite, set `DB_CONNECTION` and the usual
`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.

### Frontend

The dashboard is a React 19 + TypeScript app in `resources/js`, built with Vite
into `dist/`.

```bash
npm install
npm run dev         # Vite with HMR: the workbench loads assets from it while it runs
npm run typecheck
npm run lint
npm run test        # Vitest
npm run format
npm run build       # production build into dist/
```

With `npm run dev` running, open the workbench (`composer serve`): changes to
`resources/js` show up immediately. When you're done, run `npm run build`,
publish the build to the workbench with `vendor/bin/testbench queue-pilot:publish`,
and commit `dist/` with your change: it is what users install (CI fails if it
doesn't match the sources).

When you add or rename a route, regenerate the typed route list (a test fails
until you do):

```bash
vendor/bin/testbench queue-pilot:routes-ts
```

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

MIT. See [LICENSE.md](LICENSE.md).

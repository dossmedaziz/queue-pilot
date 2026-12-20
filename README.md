# QueuePilot

A queue monitoring and management dashboard for Laravel 11, 12 and 13, built
with React + Inertia and shipped as pre-compiled assets: your application does
**not** need Node, React, Inertia or Vite.

> 🚧 Work in progress. Full documentation lands with the first release.

## Installation

```bash
composer require doss/queue-pilot
php artisan queue-pilot:install
php artisan migrate
```

`queue-pilot:install` publishes the config file (`config/queue-pilot.php`), the
migrations and the frontend assets (to `public/vendor/queue-pilot`). Running it
again is safe: an existing config file is kept and migrations that were already
published are not copied again. The dashboard is then at `/queue-pilot`.

Jobs are tracked from the moment the package is installed. Failures that are
already in Laravel's `failed_jobs` table are imported, so they show up too.

## Upgrading

After updating the package, republish its assets (the dashboard shows a notice
when they are outdated):

```bash
php artisan queue-pilot:publish
```

Laravel's default `composer.json` already runs
`php artisan vendor:publish --tag=laravel-assets --force` after
`composer update`, which includes QueuePilot's assets.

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

## Authorization

Viewing the dashboard is allowed in the `local` environment only, unless you
define a `viewQueuePilot` gate or call `QueuePilot::auth()`. Actions (retry,
re-run, delete, flush, clear, pause) additionally go through a
`manageQueuePilot` gate; without one, anyone who can view can also manage.

```php
// AppServiceProvider::boot()
Gate::define('viewQueuePilot', fn (User $user) => $user->isAdmin() || $user->isSupport());
Gate::define('manageQueuePilot', fn (User $user) => $user->isAdmin());
```

Every action is written to the log channel named in `queue-pilot.audit.channel`
(`QUEUE_PILOT_LOG_CHANNEL`, default: the app's default channel).

## Local development

```bash
composer install
composer build      # create the workbench SQLite DB, migrate, seed demo jobs
composer serve      # http://127.0.0.1:8000/queue-pilot
composer worker     # in another terminal: process the demo jobs
composer test
```

### Frontend

The dashboard is a React 19 + TypeScript app in `resources/js`, built with Vite
into `dist/`. Commit the rebuilt `dist/` with any frontend change: it is what
users install.

```bash
npm install
npm run dev         # Vite with HMR; the workbench loads assets from it while it runs
npm run build       # production build into dist/
npm run typecheck
npm run lint
npm run test        # Vitest
npm run format
```

After a production build, publish it to the workbench with
`vendor/bin/testbench queue-pilot:publish`.

When you add or rename a route, regenerate the typed route list (a test fails
until you do):

```bash
vendor/bin/testbench queue-pilot:routes-ts
```

## License

MIT. See [LICENSE.md](LICENSE.md).

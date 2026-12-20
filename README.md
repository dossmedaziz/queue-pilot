# QueuePilot

A queue monitoring and management dashboard for Laravel 11, 12 and 13, built
with React + Inertia and shipped as pre-compiled assets: your application does
**not** need Node, React, Inertia or Vite.

> 🚧 Work in progress. Full documentation lands with the first release.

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
`vendor/bin/testbench vendor:publish --tag=queue-pilot-assets --force`.

When you add or rename a route, regenerate the typed route list (a test fails
until you do):

```bash
vendor/bin/testbench queue-pilot:routes-ts
```

## License

MIT. See [LICENSE.md](LICENSE.md).

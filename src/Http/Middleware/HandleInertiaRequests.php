<?php

namespace Dossmedaziz\QueuePilot\Http\Middleware;

use Closure;
use Dossmedaziz\QueuePilot\QueuePilot;
use Dossmedaziz\QueuePilot\Support\Assets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

/**
 * QueuePilot's own Inertia middleware. It only runs on the package's routes
 * and isolates them from any Inertia setup the host application has.
 */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'queue-pilot::app';

    public function __construct(protected Assets $assets) {}

    public function handle(Request $request, Closure $next): Response
    {
        // A host app's own Inertia middleware may already have run on this
        // request (e.g. when it is appended to the "web" group): drop
        // whatever it shared so none of it leaks into QueuePilot's pages.
        Inertia::flushShared();

        // Our pages live in the pre-built bundle, not the host's resources/js.
        config([
            'inertia.ensure_pages_exist' => false,
            'inertia.pages.ensure_pages_exist' => false,
        ]);

        return parent::handle($request, $next);
    }

    public function version(Request $request): ?string
    {
        return $this->assets->version();
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'queuePilot' => fn () => [
                'appName' => (string) config('app.name', 'Laravel'),
                'environment' => app()->environment(),
                'basePath' => QueuePilot::path(),
                'routes' => QueuePilot::routeMap(),
                'pollInterval' => max(1000, (int) config('queue-pilot.poll_interval', 5000)),
                'canManage' => QueuePilot::canManage($request),
                'storePayload' => (bool) config('queue-pilot.store_payload', true),
                'dateFormat' => (string) config('queue-pilot.date_format', 'Y-m-d H:i:s'),
                'timezone' => QueuePilot::timezone(),
                'assets' => [
                    'published' => $this->assets->isPublished() || $this->assets->hotUrl() !== null,
                    'current' => $this->assets->isCurrent(),
                ],
            ],
            'flash' => fn () => $request->hasSession()
                ? $request->session()->get(QueuePilot::FLASH_KEY)
                : null,
        ]);
    }
}

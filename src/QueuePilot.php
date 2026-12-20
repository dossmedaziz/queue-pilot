<?php

namespace Dossmedaziz\QueuePilot;

use Closure;
use Dossmedaziz\QueuePilot\Http\Middleware\Authorize;
use Dossmedaziz\QueuePilot\Http\Middleware\HandleInertiaRequests;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Routing\MiddlewareNameResolver;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route as RouteFacade;
use Inertia\Middleware as InertiaMiddleware;
use Throwable;

class QueuePilot
{
    /**
     * Session key holding the flash message shown as a toast.
     */
    public const FLASH_KEY = 'queue-pilot.flash';

    /**
     * Route name prefix for every dashboard route.
     */
    public const ROUTE_PREFIX = 'queue-pilot.';

    /**
     * Callback deciding who may view the dashboard.
     *
     * @var (Closure(Request): bool)|null
     */
    protected static ?Closure $authUsing = null;

    /**
     * Callback deciding who may run mutating actions (retry, delete, flush...).
     *
     * @var (Closure(Request): bool)|null
     */
    protected static ?Closure $manageUsing = null;

    /**
     * Set the callback that determines who can view the dashboard.
     *
     * @param  Closure(Request): bool  $callback
     */
    public static function auth(Closure $callback): static
    {
        static::$authUsing = $callback;

        return new static;
    }

    /**
     * Set the callback that determines who can run mutating actions.
     *
     * @param  Closure(Request): bool  $callback
     */
    public static function authManage(Closure $callback): static
    {
        static::$manageUsing = $callback;

        return new static;
    }

    /**
     * Determine if the given request may view the dashboard.
     *
     * Order of precedence: a QueuePilot::auth() callback, then the
     * "viewQueuePilot" gate; the local environment is always allowed
     * unless an auth() callback says otherwise.
     */
    public static function check(Request $request): bool
    {
        if (static::$authUsing !== null) {
            return (bool) (static::$authUsing)($request);
        }

        return app()->environment('local')
            || Gate::forUser($request->user())->check('viewQueuePilot');
    }

    /**
     * Determine if the given request may run mutating actions.
     *
     * Order of precedence: a QueuePilot::authManage() callback, then the
     * "manageQueuePilot" gate if the application defines one. When neither
     * is configured, anyone who can view the dashboard can manage it.
     */
    public static function canManage(Request $request): bool
    {
        if (! static::check($request)) {
            return false;
        }

        if (static::$manageUsing !== null) {
            return (bool) (static::$manageUsing)($request);
        }

        if (Gate::has('manageQueuePilot')) {
            return Gate::forUser($request->user())->check('manageQueuePilot');
        }

        return true;
    }

    /**
     * The database connection used for QueuePilot's own tables.
     */
    public static function connection(): ?string
    {
        $connection = config('queue-pilot.database.connection');

        return is_string($connection) && $connection !== '' ? $connection : null;
    }

    /**
     * The URI path the dashboard is served from.
     */
    public static function path(): string
    {
        return '/'.trim((string) config('queue-pilot.path', 'queue-pilot'), '/');
    }

    /**
     * The full middleware stack of the dashboard routes.
     *
     * @return list<string>
     */
    public static function middleware(): array
    {
        $configured = array_values(array_filter(
            (array) config('queue-pilot.middleware', ['web']),
            fn ($middleware) => is_string($middleware) && $middleware !== '',
        ));

        return array_values(array_unique([...$configured, Authorize::class, HandleInertiaRequests::class]));
    }

    /**
     * Register the dashboard routes (called by the service provider).
     */
    public static function routes(): void
    {
        RouteFacade::group([
            'domain' => config('queue-pilot.domain'),
            'prefix' => trim((string) config('queue-pilot.path', 'queue-pilot'), '/'),
            'as' => self::ROUTE_PREFIX,
            'middleware' => static::middleware(),
            'excluded_middleware' => static::hostInertiaMiddleware(),
        ], function () {
            require __DIR__.'/../routes/web.php';
        });
    }

    /**
     * The host application's own Inertia middleware found in the configured
     * middleware groups. They are excluded from QueuePilot's routes so the
     * host's shared props, root view and asset version never apply there.
     *
     * (Excluding Inertia\Middleware itself is not possible: Laravel also
     * excludes subclasses, which would remove QueuePilot's middleware too.)
     *
     * @return list<string>
     */
    public static function hostInertiaMiddleware(): array
    {
        try {
            $app = app();

            // Make sure the HTTP kernel has synced its middleware groups to the
            // router (it has not, for example, in `artisan route:cache`).
            if (! $app->resolved(HttpKernel::class) && $app->bound(HttpKernel::class)) {
                $app->make(HttpKernel::class);
            }

            /** @var Router $router */
            $router = $app->make('router');
            $excluded = [];

            foreach ((array) config('queue-pilot.middleware', ['web']) as $name) {
                if (! is_string($name)) {
                    continue;
                }

                foreach ((array) MiddlewareNameResolver::resolve($name, $router->getMiddleware(), $router->getMiddlewareGroups()) as $middleware) {
                    $class = is_string($middleware) ? explode(':', $middleware, 2)[0] : null;

                    if ($class !== null && class_exists($class)
                        && is_subclass_of($class, InertiaMiddleware::class)
                        && ! is_a($class, HandleInertiaRequests::class, true)) {
                        $excluded[] = $class;
                    }
                }
            }

            return array_values(array_unique($excluded));
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * URI templates of the dashboard routes, keyed by name without the
     * "queue-pilot." prefix, e.g. ['jobs.show' => '/queue-pilot/jobs/{uuid}'].
     * Shared with the frontend so it never needs Ziggy.
     *
     * @return array<string, string>
     */
    public static function routeMap(): array
    {
        $routes = [];

        /** @var Route $route */
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            $name = $route->getName();

            if ($name === null || ! str_starts_with($name, self::ROUTE_PREFIX)) {
                continue;
            }

            // Keep the base URL so apps served from a sub-directory work.
            $uri = rtrim(request()->getBaseUrl(), '/').'/'.ltrim($route->uri(), '/');

            if ($route->getDomain() !== null) {
                $uri = request()->getScheme().'://'.$route->getDomain().$uri;
            }

            $routes[substr($name, strlen(self::ROUTE_PREFIX))] = $uri;
        }

        ksort($routes);

        return $routes;
    }

    /**
     * Flash a toast message for the next dashboard page.
     *
     * @param  'success'|'error'|'info'  $type
     */
    /**
     * The timezone dates are displayed (and date filters are read) in.
     */
    public static function timezone(): string
    {
        return (string) (config('queue-pilot.timezone') ?: config('app.timezone', 'UTC') ?: 'UTC');
    }

    public static function flash(string $message, string $type = 'success'): void
    {
        if (request()->hasSession()) {
            request()->session()->flash(self::FLASH_KEY, ['type' => $type, 'message' => $message]);
        }
    }

    /**
     * Reset static state (used by the test-suite).
     */
    public static function flushState(): void
    {
        static::$authUsing = null;
        static::$manageUsing = null;
    }
}

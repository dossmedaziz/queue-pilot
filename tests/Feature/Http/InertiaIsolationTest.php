<?php

use Dossmedaziz\QueuePilot\Http\Middleware\Authorize;
use Dossmedaziz\QueuePilot\Http\Middleware\HandleInertiaRequests;
use Dossmedaziz\QueuePilot\QueuePilot;
use Dossmedaziz\QueuePilot\Support\Assets;
use Dossmedaziz\QueuePilot\Tests\Fixtures\HostInertiaMiddleware;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\RouteCollection;
use Inertia\Testing\AssertableInertia as Page;

beforeEach(function () {
    QueuePilot::auth(fn () => true);
});

function reRegisterRoutes(): void
{
    app('router')->setRoutes(new RouteCollection);
    QueuePilot::routes();
    app('router')->getRoutes()->refreshNameLookups();
}

it('excludes a host Inertia middleware appended to the web group', function () {
    app('router')->pushMiddlewareToGroup('web', HostInertiaMiddleware::class);
    reRegisterRoutes();

    expect(QueuePilot::hostInertiaMiddleware())->toBe([HostInertiaMiddleware::class]);

    $route = app('router')->getRoutes()->getByName('queue-pilot.dashboard');
    $middleware = app('router')->gatherRouteMiddleware($route);

    expect($middleware)->not->toContain(HostInertiaMiddleware::class)
        ->and($middleware)->toContain(HandleInertiaRequests::class);

    $this->get('/queue-pilot')->assertOk()
        ->assertViewIs('queue-pilot::app')
        ->assertInertia(fn (Page $page) => $page->missing('hostSecret')->missing('auth'));
});

it('does not leak host shared props even when the host middleware runs', function () {
    // A global middleware cannot be excluded per route group.
    app(Kernel::class)->pushMiddleware(HostInertiaMiddleware::class);

    $this->get('/queue-pilot')->assertOk()
        ->assertViewIs('queue-pilot::app')
        ->assertInertia(fn (Page $page) => $page
            ->component('Dashboard')
            ->missing('hostSecret')
            ->missing('auth')
            ->has('queuePilot')
        );
});

it('does not force a reload over the host asset version', function () {
    app(Kernel::class)->pushMiddleware(HostInertiaMiddleware::class);
    $version = app(Assets::class)->version();

    $this->get('/queue-pilot', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version])
        ->assertOk()
        ->assertJsonPath('component', 'Dashboard')
        ->assertJsonMissingPath('props.hostSecret');
});

it('answers 409 when the client runs outdated QueuePilot assets', function () {
    $this->get('/queue-pilot', ['X-Inertia' => 'true', 'X-Inertia-Version' => 'stale'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location');
});

it('ignores the host ensure_pages_exist setting', function () {
    config()->set('inertia.ensure_pages_exist', true);
    config()->set('inertia.pages.ensure_pages_exist', true);

    $this->get('/queue-pilot')->assertOk();
});

it('renders the initial page in a script element for the bundled client', function () {
    $this->get('/queue-pilot')->assertOk()
        ->assertSee('<script data-page="app" type="application/json">', false)
        ->assertSee('<div id="app"></div>', false)
        ->assertDontSee('data-page="{', false);
});

it('leaves other routes untouched', function () {
    $route = Route::middleware('web')->get('/host-page', fn () => 'host');
    $middleware = app('router')->gatherRouteMiddleware($route);

    expect($middleware)
        ->not->toContain(HandleInertiaRequests::class)
        ->not->toContain(Authorize::class);

    $this->get('/host-page')->assertOk()->assertSee('host');
});

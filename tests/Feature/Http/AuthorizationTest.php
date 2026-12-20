<?php

use Dossmedaziz\QueuePilot\QueuePilot;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Gate;

dataset('pages', [
    'dashboard' => '/queue-pilot',
    'jobs' => '/queue-pilot/jobs',
    'failed' => '/queue-pilot/failed',
    'queues' => '/queue-pilot/queues',
    'job classes' => '/queue-pilot/api/job-classes',
]);

it('denies every page outside the local environment by default', function (string $url) {
    $this->get($url)->assertForbidden();
})->with('pages');

it('allows every page in the local environment', function (string $url) {
    app()['env'] = 'local';

    $this->get($url)->assertOk();
})->with('pages');

it('allows access through the viewQueuePilot gate', function () {
    Gate::define('viewQueuePilot', fn ($user = null) => true);

    $this->get('/queue-pilot')->assertOk();
});

it('allows access through QueuePilot::auth()', function () {
    QueuePilot::auth(fn ($request) => $request->header('X-Ops') === 'yes');

    $this->get('/queue-pilot')->assertForbidden();
    $this->get('/queue-pilot', ['X-Ops' => 'yes'])->assertOk();
});

it('tells the frontend whether the user can manage', function (bool $canManage) {
    QueuePilot::auth(fn () => true);
    QueuePilot::authManage(fn () => $canManage);

    $this->get('/queue-pilot')->assertInertia(fn ($page) => $page->where('queuePilot.canManage', $canManage));
})->with([true, false]);

it('serves the dashboard from a configurable path', function () {
    QueuePilot::auth(fn () => true);
    config()->set('queue-pilot.path', 'ops/queues');
    app('router')->setRoutes(new RouteCollection);
    QueuePilot::routes();
    app('router')->getRoutes()->refreshNameLookups();

    $this->get('/ops/queues/jobs')->assertOk()
        ->assertInertia(fn ($page) => $page->where('queuePilot.routes', fn ($routes) => $routes['jobs.index'] === '/ops/queues/jobs'));
});

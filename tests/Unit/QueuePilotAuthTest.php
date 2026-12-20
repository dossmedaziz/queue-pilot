<?php

use Dossmedaziz\QueuePilot\QueuePilot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

it('denies access outside the local environment by default', function () {
    expect(app()->environment())->toBe('testing')
        ->and(QueuePilot::check(Request::create('/')))->toBeFalse();
});

it('allows access in the local environment by default', function () {
    app()['env'] = 'local';

    expect(QueuePilot::check(Request::create('/')))->toBeTrue();
});

it('uses the viewQueuePilot gate when defined', function () {
    Gate::define('viewQueuePilot', fn ($user = null) => true);

    expect(QueuePilot::check(Request::create('/')))->toBeTrue();
});

it('lets an auth() callback override everything', function () {
    app()['env'] = 'local';
    QueuePilot::auth(fn () => false);

    expect(QueuePilot::check(Request::create('/')))->toBeFalse();
});

it('falls back to view access for manage when nothing else is configured', function () {
    QueuePilot::auth(fn () => true);

    expect(QueuePilot::canManage(Request::create('/')))->toBeTrue();
});

it('supports read-only users through authManage() or the manageQueuePilot gate', function () {
    QueuePilot::auth(fn () => true);
    Gate::define('manageQueuePilot', fn ($user = null) => false);

    expect(QueuePilot::canManage(Request::create('/')))->toBeFalse();

    QueuePilot::authManage(fn () => true);

    expect(QueuePilot::canManage(Request::create('/')))->toBeTrue();
});

it('never grants manage to users who cannot view', function () {
    QueuePilot::auth(fn () => false);
    QueuePilot::authManage(fn () => true);

    expect(QueuePilot::canManage(Request::create('/')))->toBeFalse();
});

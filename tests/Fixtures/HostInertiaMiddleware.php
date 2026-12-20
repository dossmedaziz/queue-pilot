<?php

namespace Dossmedaziz\QueuePilot\Tests\Fixtures;

use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Stands in for a host application's App\Http\Middleware\HandleInertiaRequests.
 */
class HostInertiaMiddleware extends Middleware
{
    protected $rootView = 'host-app';

    public function version(Request $request): ?string
    {
        return 'host-version';
    }

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'hostSecret' => 'leaked',
            'auth' => ['user' => 'host-user'],
        ]);
    }
}

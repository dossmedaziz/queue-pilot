<?php

namespace Acme\QueuePilot\Http\Middleware;

use Acme\QueuePilot\QueuePilot;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Denies access to the dashboard unless QueuePilot::check() passes
 * (the "viewQueuePilot" gate, or the local environment by default).
 */
class Authorize
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(QueuePilot::check($request), 403);

        return $next($request);
    }
}

<?php

namespace Dossmedaziz\QueuePilot\Http\Controllers;

use Dossmedaziz\QueuePilot\Failed\NativeFailedJobs;
use Dossmedaziz\QueuePilot\Repositories\StatsRepository;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    public function __invoke(Request $request, StatsRepository $stats, NativeFailedJobs $native): Response
    {
        $range = $request->query('range');
        $range = is_string($range) && array_key_exists($range, StatsRepository::RANGES) ? $range : '1h';

        $native->syncThrottled();

        return Inertia::render('Dashboard', [
            'range' => $range,
            'ranges' => array_keys(StatsRepository::RANGES),
            'stats' => fn () => $stats->overview(),
            'series' => fn () => $stats->series($range),
            // Live queue inspection can be slow (remote Redis/SQS): load it after the page.
            'queues' => Inertia::defer(fn () => $stats->queues()),
        ]);
    }
}

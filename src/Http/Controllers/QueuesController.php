<?php

namespace Dossmedaziz\QueuePilot\Http\Controllers;

use Dossmedaziz\QueuePilot\Actions\ClearQueue;
use Dossmedaziz\QueuePilot\Actions\PauseQueue;
use Dossmedaziz\QueuePilot\Inspectors\InspectorManager;
use Dossmedaziz\QueuePilot\QueuePilot;
use Dossmedaziz\QueuePilot\Repositories\StatsRepository;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class QueuesController
{
    public function __invoke(
        Request $request,
        StatsRepository $stats,
        InspectorManager $inspectors,
        PauseQueue $pause,
        ClearQueue $clear,
    ): Response {
        $supportsPause = PauseQueue::supported();
        $inspect = $this->inspectedQueue($request);

        return Inertia::render('Queues/Index', [
            'queues' => fn () => array_map(fn (array $queue) => $queue + [
                'paused' => $pause->isPaused($queue['connection'], $queue['queue']),
                'clearable' => $clear->supports($queue['connection']),
                'inspectable' => $inspectors->for($queue['connection'])->capabilities()['pending_jobs'],
            ], $stats->queues()),
            'capabilities' => [
                'pause' => $supportsPause,
                'manage' => QueuePilot::canManage($request),
            ],
            'inspected' => $inspect === null ? null : [
                'connection' => $inspect[0],
                'queue' => $inspect[1],
                'jobs' => $inspectors->for($inspect[0])->pendingJobs($inspect[1], 50),
            ],
        ]);
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    protected function inspectedQueue(Request $request): ?array
    {
        $connection = $request->query('connection');
        $queue = $request->query('inspect');

        if (! is_string($connection) || ! is_string($queue) || $connection === '' || $queue === '') {
            return null;
        }

        return config("queue.connections.{$connection}") !== null ? [$connection, $queue] : null;
    }
}

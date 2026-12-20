<?php

namespace Dossmedaziz\QueuePilot\Http\Controllers;

use Closure;
use Dossmedaziz\QueuePilot\Actions\ActionException;
use Dossmedaziz\QueuePilot\Actions\ClearQueue;
use Dossmedaziz\QueuePilot\Actions\PauseQueue;
use Dossmedaziz\QueuePilot\Http\Requests\QueueActionRequest;
use Dossmedaziz\QueuePilot\QueuePilot;
use Illuminate\Http\RedirectResponse;

class QueueActionsController
{
    public function pause(QueueActionRequest $request, PauseQueue $queues): RedirectResponse
    {
        return $this->run(fn () => $queues->pause($request->connectionName(), $request->queueName()), "Paused the [{$request->queueName()}] queue.");
    }

    public function resume(QueueActionRequest $request, PauseQueue $queues): RedirectResponse
    {
        return $this->run(fn () => $queues->resume($request->connectionName(), $request->queueName()), "Resumed the [{$request->queueName()}] queue.");
    }

    public function clear(QueueActionRequest $request, ClearQueue $clear): RedirectResponse
    {
        return $this->run(function () use ($request, $clear) {
            $cleared = $clear->handle($request->connectionName(), $request->queueName());

            return 'Deleted '.number_format($cleared).' '.($cleared === 1 ? 'job' : 'jobs')." from the [{$request->queueName()}] queue.";
        });
    }

    protected function run(Closure $action, ?string $message = null): RedirectResponse
    {
        try {
            $result = $action();
            QueuePilot::flash(is_string($result) ? $result : (string) $message);
        } catch (ActionException $e) {
            QueuePilot::flash($e->getMessage(), 'error');
        }

        return back();
    }
}

<?php

use Dossmedaziz\QueuePilot\Http\Controllers\DashboardController;
use Dossmedaziz\QueuePilot\Http\Controllers\FailedJobsController;
use Dossmedaziz\QueuePilot\Http\Controllers\FlushFailedJobsController;
use Dossmedaziz\QueuePilot\Http\Controllers\JobActionsController;
use Dossmedaziz\QueuePilot\Http\Controllers\JobClassesController;
use Dossmedaziz\QueuePilot\Http\Controllers\JobsController;
use Dossmedaziz\QueuePilot\Http\Controllers\QueueActionsController;
use Dossmedaziz\QueuePilot\Http\Controllers\QueuesController;
use Illuminate\Support\Facades\Route;

// Routes are registered inside a group with the "queue-pilot." name prefix,
// the configured path/domain, and the dashboard middleware stack.

Route::get('/', DashboardController::class)->name('dashboard');

Route::get('/jobs', [JobsController::class, 'index'])->name('jobs.index');
Route::get('/jobs/{uuid}', [JobsController::class, 'show'])
    ->where('uuid', '[A-Za-z0-9\-]+')
    ->name('jobs.show');

Route::get('/failed', FailedJobsController::class)->name('failed.index');

Route::get('/queues', QueuesController::class)->name('queues.index');

Route::get('/api/job-classes', JobClassesController::class)->name('job-classes');

// Mutating actions: each FormRequest checks QueuePilot::canManage().
$uuid = '[A-Za-z0-9\-]+';

Route::post('/jobs/bulk', [JobActionsController::class, 'bulk'])->name('jobs.bulk');
Route::post('/jobs/{uuid}/retry', [JobActionsController::class, 'retry'])->where('uuid', $uuid)->name('jobs.retry');
Route::post('/jobs/{uuid}/rerun', [JobActionsController::class, 'rerun'])->where('uuid', $uuid)->name('jobs.rerun');
Route::delete('/jobs/{uuid}', [JobActionsController::class, 'destroy'])->where('uuid', $uuid)->name('jobs.destroy');

Route::delete('/failed', FlushFailedJobsController::class)->name('failed.flush');

Route::post('/queues/pause', [QueueActionsController::class, 'pause'])->name('queues.pause');
Route::post('/queues/resume', [QueueActionsController::class, 'resume'])->name('queues.resume');
Route::post('/queues/clear', [QueueActionsController::class, 'clear'])->name('queues.clear');

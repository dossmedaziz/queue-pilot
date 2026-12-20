<?php

namespace Dossmedaziz\QueuePilot;

use Dossmedaziz\QueuePilot\Failed\NativeFailedJobs;
use Dossmedaziz\QueuePilot\Inspectors\InspectorManager;
use Dossmedaziz\QueuePilot\Listeners\RecordJobExceptionOccurred;
use Dossmedaziz\QueuePilot\Listeners\RecordJobFailed;
use Dossmedaziz\QueuePilot\Listeners\RecordJobProcessed;
use Dossmedaziz\QueuePilot\Listeners\RecordJobProcessing;
use Dossmedaziz\QueuePilot\Listeners\RecordJobQueued;
use Dossmedaziz\QueuePilot\Listeners\RecordJobReleasedAfterException;
use Dossmedaziz\QueuePilot\Repositories\JobRepository;
use Dossmedaziz\QueuePilot\Repositories\StatsRepository;
use Dossmedaziz\QueuePilot\Support\Assets;
use Dossmedaziz\QueuePilot\Support\PayloadMasker;
use Dossmedaziz\QueuePilot\Tracking\JobRecorder;
use Dossmedaziz\QueuePilot\Tracking\MetricsRecorder;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Queue\Events\JobReleasedAfterException;
use Illuminate\Support\ServiceProvider;

class QueuePilotServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/queue-pilot.php', 'queue-pilot');

        $this->app->singleton(MetricsRecorder::class);
        $this->app->singleton(JobRecorder::class);
        $this->app->singleton(JobRepository::class);
        $this->app->singleton(StatsRepository::class);
        $this->app->singleton(InspectorManager::class);
        $this->app->singleton(NativeFailedJobs::class);
        $this->app->singleton(Assets::class, fn () => Assets::make());
        $this->app->bind(PayloadMasker::class, fn () => PayloadMasker::fromConfig());
    }

    public function boot(): void
    {
        $this->registerEventListeners();
        $this->registerRoutes();

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'queue-pilot');

        if ($this->app->runningInConsole()) {
            $this->registerPublishing();
        }
    }

    /**
     * Queue events that drive job tracking, and their listeners.
     *
     * @var array<class-string, class-string>
     */
    public const LISTENERS = [
        JobQueued::class => RecordJobQueued::class,
        JobProcessing::class => RecordJobProcessing::class,
        JobProcessed::class => RecordJobProcessed::class,
        JobFailed::class => RecordJobFailed::class,
        JobExceptionOccurred::class => RecordJobExceptionOccurred::class,
        JobReleasedAfterException::class => RecordJobReleasedAfterException::class,
    ];

    protected function registerEventListeners(): void
    {
        if (! config('queue-pilot.enabled', true)) {
            return;
        }

        $events = $this->app->make(Dispatcher::class);

        foreach (self::LISTENERS as $event => $listener) {
            $events->listen($event, $listener);
        }
    }

    protected function registerRoutes(): void
    {
        if (! config('queue-pilot.enabled', true) || $this->app->routesAreCached()) {
            return;
        }

        QueuePilot::routes();
    }

    protected function registerPublishing(): void
    {
        $this->publishes([
            __DIR__.'/../config/queue-pilot.php' => config_path('queue-pilot.php'),
        ], ['queue-pilot', 'queue-pilot-config']);

        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], ['queue-pilot', 'queue-pilot-migrations']);

        $this->publishes([
            __DIR__.'/../dist' => public_path('vendor/queue-pilot'),
        ], ['queue-pilot', 'queue-pilot-assets', 'laravel-assets']);
    }
}

<?php

namespace Workbench\App\Providers;

use Illuminate\Support\ServiceProvider;

class WorkbenchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // The workbench runs with APP_ENV=local, so the default
        // viewQueuePilot gate already lets everyone in. To try the
        // read-only mode, uncomment:
        //
        // \Dossmedaziz\QueuePilot\QueuePilot::authManage(fn () => false);
    }
}

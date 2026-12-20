<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Enabled
    |--------------------------------------------------------------------------
    |
    | Master switch. When disabled, QueuePilot neither tracks jobs nor
    | registers its dashboard routes.
    |
    */

    'enabled' => env('QUEUE_PILOT_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Dashboard routing
    |--------------------------------------------------------------------------
    |
    | The URI path and (optional) subdomain the dashboard is served from, and
    | the middleware stack applied to the route group. The package's own
    | Inertia middleware and authorization middleware are always appended.
    |
    */

    'path' => env('QUEUE_PILOT_PATH', 'queue-pilot'),

    'domain' => env('QUEUE_PILOT_DOMAIN'),

    'middleware' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    |
    | The database connection used for the queue_pilot_* tables. Use a
    | separate connection to keep tracking writes outside the transactions
    | your jobs open. Null means the application's default connection.
    |
    */

    'database' => [
        'connection' => env('QUEUE_PILOT_DB_CONNECTION'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Payloads & traces
    |--------------------------------------------------------------------------
    |
    | Whether to store raw job payloads (needed to "rerun" completed jobs and
    | to inspect payloads in the UI), and the maximum stored size in bytes
    | for payloads and exception traces. Larger values are truncated.
    |
    */

    'store_payload' => env('QUEUE_PILOT_STORE_PAYLOAD', true),

    'max_payload_size' => 64 * 1024,

    'max_trace_size' => 64 * 1024,

    /*
    |--------------------------------------------------------------------------
    | Masked payload keys
    |--------------------------------------------------------------------------
    |
    | Keys whose values are replaced with "********" when payloads are shown
    | in the dashboard. Matching is case-insensitive and applies at any depth.
    |
    */

    'masked_keys' => [
        'password',
        'password_confirmation',
        'token',
        'secret',
        'api_key',
        'apikey',
        'access_token',
        'refresh_token',
        'authorization',
        'credit_card',
        'card_number',
        'cvv',
    ],

    /*
    |--------------------------------------------------------------------------
    | Ignored jobs and queues
    |--------------------------------------------------------------------------
    |
    | Job classes (fully-qualified, wildcards allowed) and queue names that
    | should never be tracked.
    |
    */

    'ignore' => [
        'jobs' => [
            // App\Jobs\Heartbeat::class,
        ],
        'queues' => [
            // 'telemetry',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | How long (in hours) tracked jobs are kept, per status, before
    | `queue-pilot:prune` removes them, counted from when the job finished
    | (or was recorded, if it never finished). "default" applies to any
    | status not listed. Null keeps records forever.
    |
    */

    'retention' => [
        'completed' => 24,
        'failed' => 24 * 7,
        'default' => 24 * 7,
    ],

    /*
    |--------------------------------------------------------------------------
    | Metrics
    |--------------------------------------------------------------------------
    |
    | Aggregate per-minute throughput/runtime metrics into the
    | queue_pilot_metrics table. They power the dashboard charts for long
    | ranges without scanning the jobs table. `queue-pilot:prune` removes
    | buckets older than "retention" hours (the 7-day chart needs 168).
    |
    */

    'metrics' => [
        'enabled' => env('QUEUE_PILOT_METRICS', true),
        'retention' => 24 * 7,
    ],

    /*
    |--------------------------------------------------------------------------
    | Dashboard behaviour
    |--------------------------------------------------------------------------
    */

    // Auto-refresh interval for live pages, in milliseconds.
    'poll_interval' => 5000,

    // Default page size (25, 50 or 100).
    'per_page' => 25,

    // Display format and timezone for dates (null = app timezone).
    'date_format' => 'Y-m-d H:i:s',

    'timezone' => null,

    /*
    |--------------------------------------------------------------------------
    | Bulk actions
    |--------------------------------------------------------------------------
    |
    | Bulk retries/deletes above "batch_threshold" items are processed in a
    | queued Bus::batch, in chunks of "chunk_size". The batch is dispatched
    | to the given connection/queue (null = defaults).
    |
    */

    'bulk' => [
        'batch_threshold' => 100,
        'chunk_size' => 100,
        'connection' => null,
        'queue' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit log
    |--------------------------------------------------------------------------
    |
    | Every mutating dashboard action (retry, delete, flush, clear...) is
    | written to this log channel. Null uses the default channel.
    |
    */

    'audit' => [
        'channel' => env('QUEUE_PILOT_LOG_CHANNEL'),
    ],

];

<?php

namespace Dossmedaziz\QueuePilot\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes every mutating QueuePilot action to the configured log channel
 * (queue-pilot.audit.channel; null = the default channel), with who did it.
 */
class AuditLog
{
    public function __construct(
        protected Container $app,
        protected Config $config,
    ) {}

    /**
     * @param  array<string, mixed>  $context
     */
    public function record(string $action, array $context = []): void
    {
        try {
            $this->logger()->info("[QueuePilot] {$action}", ['action' => $action] + $context + ['actor' => $this->actor()]);
        } catch (Throwable $e) {
            // A broken log channel must not undo an action that already ran.
            report($e);
        }
    }

    /**
     * Who is acting: the authenticated user and IP for web requests,
     * "console" for Artisan commands, "queue" for queued bulk work.
     *
     * @return array<string, mixed>
     */
    public function actor(): array
    {
        $request = $this->app->bound('request') ? $this->app->make('request') : null;

        // Artisan and queue workers have a placeholder request that was never routed.
        if (! $request instanceof Request || $request->route() === null) {
            return ['type' => $this->app->runningInConsole() ? 'console' : 'unknown'];
        }

        $user = $request->user();

        return array_filter([
            'type' => 'web',
            'user_id' => $user instanceof Authenticatable ? $user->getAuthIdentifier() : null,
            'user_type' => $user !== null ? get_class($user) : null,
            'ip' => $request->ip(),
        ], fn ($value) => $value !== null);
    }

    protected function logger(): LoggerInterface
    {
        $channel = $this->config->get('queue-pilot.audit.channel');
        $log = $this->app->make('log');

        return is_string($channel) && $channel !== '' ? $log->channel($channel) : $log;
    }
}

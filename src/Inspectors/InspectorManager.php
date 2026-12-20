<?php

namespace Dossmedaziz\QueuePilot\Inspectors;

use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Queue\RedisQueue;
use Throwable;

/**
 * Resolves the right QueueInspector for a queue connection.
 */
class InspectorManager
{
    /** @var array<string, QueueInspector> */
    protected array $resolved = [];

    /** @var array<string, Closure(Container, string, array<string, mixed>): QueueInspector> */
    protected array $customDrivers = [];

    public function __construct(protected Container $app) {}

    /**
     * Register an inspector for a custom queue driver.
     *
     * @param  Closure(Container, string, array<string, mixed>): QueueInspector  $factory
     */
    public function extend(string $driver, Closure $factory): static
    {
        $this->customDrivers[$driver] = $factory;
        $this->resolved = [];

        return $this;
    }

    public function for(string $connection): QueueInspector
    {
        return $this->resolved[$connection] ??= $this->resolve($connection);
    }

    public function driver(string $connection): ?string
    {
        $driver = $this->app['config']->get("queue.connections.{$connection}.driver");

        return is_string($driver) ? $driver : null;
    }

    protected function resolve(string $connection): QueueInspector
    {
        /** @var array<string, mixed> $config */
        $config = (array) $this->app['config']->get("queue.connections.{$connection}", []);
        $driver = $this->driver($connection);

        if ($driver === null) {
            return new NullInspector;
        }

        try {
            if (isset($this->customDrivers[$driver])) {
                return ($this->customDrivers[$driver])($this->app, $connection, $config);
            }

            return match ($driver) {
                'database' => new DatabaseInspector(
                    $this->app['db']->connection($config['connection'] ?? null),
                    (string) ($config['table'] ?? 'jobs'),
                ),
                'redis' => $this->redis($connection),
                'sqs', 'beanstalkd' => new GenericInspector($this->app['queue']->connection($connection)),
                default => new NullInspector,
            };
        } catch (Throwable) {
            return new NullInspector;
        }
    }

    protected function redis(string $connection): QueueInspector
    {
        $queue = $this->app['queue']->connection($connection);

        return $queue instanceof RedisQueue ? new RedisInspector($queue) : new NullInspector;
    }
}

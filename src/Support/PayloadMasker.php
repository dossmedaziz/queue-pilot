<?php

namespace Dossmedaziz\QueuePilot\Support;

/**
 * Replaces the values of sensitive keys in a decoded payload.
 */
class PayloadMasker
{
    public const MASK = '********';

    /** @var array<string, true> */
    protected array $keys;

    /**
     * @param  list<string>  $keys
     */
    public function __construct(array $keys)
    {
        $this->keys = array_fill_keys(array_map(fn (string $key) => strtolower($key), $keys), true);
    }

    public static function fromConfig(): self
    {
        /** @var list<string> $keys */
        $keys = (array) config('queue-pilot.masked_keys', []);

        return new self($keys);
    }

    public function mask(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            if (is_string($key) && $this->isSensitive($key)) {
                $value[$key] = $item === null || $item === '' ? $item : self::MASK;

                continue;
            }

            $value[$key] = $this->mask($item);
        }

        return $value;
    }

    /**
     * Mask sensitive keys in serialized PHP objects (the "command" of a job),
     * whose property names may carry visibility prefixes (\0*\0name).
     */
    public function maskSerialized(string $serialized): string
    {
        if ($this->keys === []) {
            return $serialized;
        }

        $names = implode('|', array_map(fn (string $key) => preg_quote($key, '/'), array_keys($this->keys)));

        // s:LEN:"[\0*\0|\0Class\0]key";<value> — mask string and scalar values.
        $result = preg_replace_callback(
            '/(s:\d+:"(?:\x00[^\x00]*\x00)?(?:'.$names.')";)(s:\d+:"[^"]*";|i:-?\d+;|d:[^;]+;)/i',
            fn (array $m) => $m[1].'s:'.strlen(self::MASK).':"'.self::MASK.'";',
            $serialized,
        );

        return $result ?? $serialized;
    }

    public function isSensitive(string $key): bool
    {
        return isset($this->keys[strtolower($key)]);
    }
}

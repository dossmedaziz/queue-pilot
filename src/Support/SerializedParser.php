<?php

namespace Dossmedaziz\QueuePilot\Support;

/**
 * Turns a PHP serialize() string into plain arrays WITHOUT instantiating any
 * class, so job commands can be displayed safely (no object injection).
 *
 * Objects become ['__class' => 'App\Jobs\Foo', 'property' => value, ...];
 * private/protected property name prefixes are stripped.
 */
final class SerializedParser
{
    private int $pos = 0;

    private int $depth = 0;

    private function __construct(
        private readonly string $input,
        private readonly int $maxDepth,
    ) {}

    /**
     * @return mixed the parsed value, or null when the input cannot be parsed
     */
    public static function parse(string $serialized, int $maxDepth = 32): mixed
    {
        $parser = new self($serialized, $maxDepth);

        try {
            $value = $parser->value();
        } catch (\UnexpectedValueException) {
            return null;
        }

        return $value;
    }

    public static function canParse(string $serialized): bool
    {
        $parser = new self($serialized, 32);

        try {
            $parser->value();
        } catch (\UnexpectedValueException) {
            return false;
        }

        return true;
    }

    private function value(): mixed
    {
        $type = $this->input[$this->pos] ?? '';

        return match ($type) {
            'N' => $this->expect('N;'), // returns null
            'b' => (bool) $this->scalar('b'),
            'i' => (int) $this->scalar('i'),
            'd' => (float) $this->scalar('d'),
            's' => $this->string(),
            'a' => $this->array(),
            'O' => $this->object(),
            'C' => $this->custom(),
            'E' => $this->enum(),
            'r', 'R' => $this->reference($type),
            default => throw new \UnexpectedValueException("Unexpected token at {$this->pos}"),
        };
    }

    private function scalar(string $type): string
    {
        $this->expect($type.':');
        $end = strpos($this->input, ';', $this->pos);

        if ($end === false) {
            throw new \UnexpectedValueException('Unterminated scalar');
        }

        $value = substr($this->input, $this->pos, $end - $this->pos);
        $this->pos = $end + 1;

        return $value;
    }

    private function string(): string
    {
        $this->expect('s:');
        $length = $this->length();
        $this->expect(':"');
        $value = substr($this->input, $this->pos, $length);

        if (strlen($value) !== $length) {
            throw new \UnexpectedValueException('Truncated string');
        }

        $this->pos += $length;
        $this->expect('";');

        return $value;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function array(): array
    {
        $this->expect('a:');
        $count = $this->length();
        $this->expect(':{');
        $items = $this->members($count, stripVisibility: false);
        $this->expect('}');

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function object(): array
    {
        $this->expect('O:');
        $class = $this->className();
        $this->expect(':');
        $count = $this->length();
        $this->expect(':{');
        $members = $this->members($count, stripVisibility: true);
        $this->expect('}');

        return ['__class' => $class] + $members;
    }

    /**
     * Classes with custom serialization (Serializable): opaque payload.
     *
     * @return array<string, string>
     */
    private function custom(): array
    {
        $this->expect('C:');
        $class = $this->className();
        $this->expect(':');
        $length = $this->length();
        $this->expect(':{');
        $data = substr($this->input, $this->pos, $length);
        $this->pos += $length;
        $this->expect('}');

        return ['__class' => $class, '__serialized' => $data];
    }

    private function enum(): string
    {
        $this->expect('E:');
        $length = $this->length();
        $this->expect(':"');
        $value = substr($this->input, $this->pos, $length);
        $this->pos += $length;
        $this->expect('";');

        return $value;
    }

    private function reference(string $type): string
    {
        return '[reference #'.$this->scalar($type).']';
    }

    /**
     * @return array<array-key, mixed>
     */
    private function members(int $count, bool $stripVisibility): array
    {
        if (++$this->depth > $this->maxDepth) {
            throw new \UnexpectedValueException('Too deep');
        }

        $items = [];

        for ($i = 0; $i < $count; $i++) {
            $key = $this->value();

            if (! is_int($key) && ! is_string($key)) {
                throw new \UnexpectedValueException('Invalid key');
            }

            if ($stripVisibility && is_string($key) && str_starts_with($key, "\0")) {
                $key = substr($key, (int) strpos($key, "\0", 1) + 1);
            }

            $items[$key] = $this->value();
        }

        $this->depth--;

        return $items;
    }

    private function className(): string
    {
        $length = $this->length();
        $this->expect(':"');
        $class = substr($this->input, $this->pos, $length);
        $this->pos += $length;
        $this->expect('"');

        return $class;
    }

    private function length(): int
    {
        if (preg_match('/\G(\d+)/', $this->input, $m, 0, $this->pos) !== 1) {
            throw new \UnexpectedValueException("Expected length at {$this->pos}");
        }

        $this->pos += strlen($m[1]);

        return (int) $m[1];
    }

    private function expect(string $token): null
    {
        if (substr($this->input, $this->pos, strlen($token)) !== $token) {
            throw new \UnexpectedValueException("Expected '{$token}' at {$this->pos}");
        }

        $this->pos += strlen($token);

        return null;
    }
}

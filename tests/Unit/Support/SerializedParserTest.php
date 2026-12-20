<?php

use Dossmedaziz\QueuePilot\Support\SerializedParser;

enum ParserTestStatus: string
{
    case Active = 'active';
}

class ParserTestJob
{
    private string $secret = 'hidden';

    protected array $items = [1, 'two' => 2.5, 'nested' => ['ok' => true]];

    public ?ParserTestJob $child = null;

    public ?string $nothing = null;

    public ParserTestStatus $status = ParserTestStatus::Active;
}

it('parses objects into arrays without instantiating them', function () {
    $job = new ParserTestJob;
    $job->child = new ParserTestJob;

    $parsed = SerializedParser::parse(serialize($job));

    expect($parsed['__class'])->toBe(ParserTestJob::class)
        ->and($parsed['secret'])->toBe('hidden')
        ->and($parsed['items'])->toBe([1, 'two' => 2.5, 'nested' => ['ok' => true]])
        ->and($parsed['child']['__class'])->toBe(ParserTestJob::class)
        ->and($parsed['nothing'])->toBeNull()
        // The child's enum comes first; PHP serializes the second use as a reference.
        ->and($parsed['child']['status'])->toBe('ParserTestStatus:Active')
        ->and($parsed['status'])->toStartWith('[reference #');
});

it('parses scalars and arrays', function (mixed $value) {
    expect(SerializedParser::parse(serialize($value)))->toBe($value);
})->with([
    'int' => 42,
    'negative' => -7,
    'float' => 3.25,
    'true' => true,
    'false' => false,
    'null' => null,
    'string' => 'héllo "quoted"; {braces}',
    'list' => [[1, 2, [3]]],
    'map' => [['a' => 'b', 5 => 'c']],
]);

it('represents references instead of following them', function () {
    $a = new stdClass;
    $a->self = $a;

    expect(SerializedParser::parse(serialize($a))['self'])->toStartWith('[reference #');
});

it('never instantiates classes (no object injection)', function () {
    $payload = 'O:27:"QueuePilotEvilDestructClass":0:{}';

    expect(SerializedParser::parse($payload))->toBe(['__class' => 'QueuePilotEvilDestructClass'])
        ->and(class_exists('QueuePilotEvilDestructClass', false))->toBeFalse();
});

it('returns null for malformed input', function (string $input) {
    expect(SerializedParser::parse($input))->toBeNull()
        ->and(SerializedParser::canParse($input))->toBeFalse();
})->with([
    'empty' => '',
    'garbage' => 'not serialized',
    'truncated string' => 's:10:"abc";',
    'truncated object' => 'O:8:"stdClass":2:{s:1:"a";i:1;',
]);

it('limits nesting depth', function () {
    $value = [];
    $cursor = &$value;

    for ($i = 0; $i < 50; $i++) {
        $cursor['x'] = [];
        $cursor = &$cursor['x'];
    }

    expect(SerializedParser::parse(serialize($value), maxDepth: 10))->toBeNull()
        ->and(SerializedParser::parse(serialize($value), maxDepth: 64))->not->toBeNull();
});

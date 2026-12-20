<?php

use Dossmedaziz\QueuePilot\Support\PayloadMasker;

it('masks sensitive keys at any depth, case-insensitively', function () {
    $masker = new PayloadMasker(['password', 'api_key']);

    expect($masker->mask([
        'user' => 'jane',
        'Password' => 'hunter2',
        'nested' => ['config' => ['API_KEY' => 'sk_live', 'region' => 'eu']],
        'list' => [['password' => 'x'], ['password' => null]],
    ]))->toBe([
        'user' => 'jane',
        'Password' => '********',
        'nested' => ['config' => ['API_KEY' => '********', 'region' => 'eu']],
        'list' => [['password' => '********'], ['password' => null]],
    ]);
});

it('masks whole structures under a sensitive key', function () {
    expect((new PayloadMasker(['secret']))->mask(['secret' => ['a' => 1]]))->toBe(['secret' => '********']);
});

it('uses the configured keys', function () {
    config()->set('queue-pilot.masked_keys', ['pin']);

    expect(PayloadMasker::fromConfig()->mask(['pin' => '1234', 'password' => 'kept']))
        ->toBe(['pin' => '********', 'password' => 'kept']);
});

class MaskerTestCommand
{
    public string $token = 'abc123';

    protected string $password = 'hunter2';

    private int $secret = 42;

    public string $name = 'visible';
}

it('masks properties inside serialized strings', function () {
    $object = new MaskerTestCommand;

    $masked = (new PayloadMasker(['token', 'password', 'secret']))->maskSerialized(serialize($object));

    expect($masked)->not->toContain('abc123')
        ->not->toContain('hunter2')
        ->not->toContain('i:42;')
        ->toContain('visible')
        ->toContain('********');
});

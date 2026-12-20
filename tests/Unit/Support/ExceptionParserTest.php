<?php

use Dossmedaziz\QueuePilot\Support\ExceptionParser;
use Illuminate\Database\RecordsNotFoundException;

it('parses class and message from a stringified exception', function () {
    $exception = (string) new RuntimeException('Payment failed: card declined');

    expect(ExceptionParser::parse($exception))->toBe([
        'class' => RuntimeException::class,
        'message' => 'Payment failed: card declined',
    ]);
});

it('handles namespaced classes, empty and multi-line messages', function () {
    expect(ExceptionParser::parse((string) new RecordsNotFoundException))
        ->toBe(['class' => RecordsNotFoundException::class, 'message' => null])
        ->and(ExceptionParser::parse((string) new LogicException("line one\nline two")))
        ->toBe(['class' => LogicException::class, 'message' => "line one\nline two"]);
});

it('falls back to the first line for unknown formats', function () {
    expect(ExceptionParser::parse("Something odd happened\nmore"))->toBe(['class' => null, 'message' => 'Something odd happened'])
        ->and(ExceptionParser::parse(null))->toBe(['class' => null, 'message' => null]);
});

<?php

use Dossmedaziz\QueuePilot\QueuePilot;

it('keeps the typed route list in sync with the registered routes', function () {
    $generated = file_get_contents(dirname(__DIR__, 2).'/resources/js/lib/routes.generated.ts');

    preg_match_all("/^\\s+'?([\\w.-]+)'?: \\[([^\\]]*)\\],?$/m", (string) $generated, $matches, PREG_SET_ORDER);

    $typed = collect($matches)->mapWithKeys(fn (array $match) => [
        $match[1] => array_values(array_filter(array_map(fn (string $param) => trim($param, " '"), explode(',', $match[2])))),
    ])->sortKeys()->all();

    $registered = collect(QueuePilot::routeMap())->map(function (string $uri) {
        preg_match_all('/\{(\w+)\??\}/', $uri, $params);

        return $params[1];
    })->sortKeys()->all();

    expect($typed)->toBe($registered, 'Run `vendor/bin/testbench queue-pilot:routes-ts` to regenerate resources/js/lib/routes.generated.ts.');
});

it('has a page component for every Inertia page the controllers render', function () {
    $components = collect(glob(dirname(__DIR__, 2).'/src/Http/Controllers/*.php'))
        ->flatMap(function (string $file) {
            preg_match_all("/Inertia::render\\('([^']+)'/", (string) file_get_contents($file), $matches);

            return $matches[1];
        })
        ->unique()
        ->values();

    expect($components)->not->toBeEmpty();

    foreach ($components as $component) {
        expect(dirname(__DIR__, 2)."/resources/js/Pages/{$component}.tsx")->toBeFile();
    }
});

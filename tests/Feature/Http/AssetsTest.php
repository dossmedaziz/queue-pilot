<?php

use Dossmedaziz\QueuePilot\QueuePilot;
use Dossmedaziz\QueuePilot\Support\Assets;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Page;

beforeEach(function () {
    $this->root = sys_get_temp_dir().'/queue-pilot-assets-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($this->root.'/dist');
    File::ensureDirectoryExists($this->root.'/public');

    $this->manifest = json_encode([
        'resources/js/app.tsx' => [
            'file' => 'assets/app-abc123.js',
            'isEntry' => true,
            'css' => ['assets/app-def456.css'],
            'imports' => ['_vendor-789.js'],
        ],
        '_vendor-789.js' => ['file' => 'assets/vendor-789.js', 'css' => ['assets/vendor-111.css']],
    ]);

    $this->assets = new Assets($this->root.'/dist', $this->root.'/public');
    app()->instance(Assets::class, $this->assets);
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

it('reports unpublished assets', function () {
    File::put($this->root.'/dist/manifest.json', $this->manifest);

    expect($this->assets->isPublished())->toBeFalse()
        ->and($this->assets->isCurrent())->toBeFalse()
        ->and((string) $this->assets->tags())->toBe('');
});

it('is current when the published manifest matches the package', function () {
    File::put($this->root.'/dist/manifest.json', $this->manifest);
    File::put($this->root.'/public/manifest.json', $this->manifest);

    expect($this->assets->isPublished())->toBeTrue()
        ->and($this->assets->isCurrent())->toBeTrue()
        ->and($this->assets->version())->toBe(md5($this->manifest));
});

it('is outdated when the package ships newer assets', function () {
    File::put($this->root.'/dist/manifest.json', $this->manifest);
    File::put($this->root.'/public/manifest.json', '{"old": true}');

    expect($this->assets->isCurrent())->toBeFalse()
        ->and($this->assets->version())->toBe(md5('{"old": true}'));
});

it('renders tags for the entry, its css and preloaded imports', function () {
    File::put($this->root.'/public/manifest.json', $this->manifest);

    $tags = (string) $this->assets->tags();

    expect($tags)
        ->toContain('<link rel="stylesheet" href="'.asset('vendor/queue-pilot/assets/app-def456.css').'">')
        ->toContain('<link rel="stylesheet" href="'.asset('vendor/queue-pilot/assets/vendor-111.css').'">')
        ->toContain('<link rel="modulepreload" href="'.asset('vendor/queue-pilot/assets/vendor-789.js').'">')
        ->toContain('<script type="module" src="'.asset('vendor/queue-pilot/assets/app-abc123.js').'"></script>');
});

it('uses the Vite dev server when a hot file exists', function () {
    File::put($this->root.'/dist/hot', "http://localhost:5173\n");

    expect($this->assets->isCurrent())->toBeTrue()
        ->and($this->assets->version())->toBe('hot')
        ->and((string) $this->assets->tags())
        ->toContain('http://localhost:5173/@vite/client')
        ->toContain('http://localhost:5173/resources/js/app.tsx')
        ->toContain('@react-refresh');
});

it('tells the dashboard about stale assets and versions Inertia with them', function () {
    QueuePilot::auth(fn () => true);
    File::put($this->root.'/dist/manifest.json', $this->manifest);
    File::put($this->root.'/public/manifest.json', '{"old": true}');

    $this->get('/queue-pilot')->assertOk()
        ->assertInertia(fn (Page $page) => $page
            ->where('queuePilot.assets.published', true)
            ->where('queuePilot.assets.current', false)
            ->version(md5('{"old": true}'))
        );
});

it('shows a plain-HTML notice when assets were never published', function () {
    QueuePilot::auth(fn () => true);

    $this->get('/queue-pilot')->assertOk()
        ->assertSee('assets have not been published', false)
        ->assertSee('php artisan queue-pilot:publish', false);
});

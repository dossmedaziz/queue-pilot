<?php

namespace Dossmedaziz\QueuePilot\Support;

use Illuminate\Support\HtmlString;

/**
 * Locates QueuePilot's pre-compiled frontend (Vite manifest) and tells
 * whether the copy published to public/vendor/queue-pilot is up to date.
 */
class Assets
{
    public const ENTRY = 'resources/js/app.tsx';

    public function __construct(
        protected string $distPath,
        protected string $publicPath,
        protected string $publicUrlPath = 'vendor/queue-pilot',
    ) {}

    public static function make(): self
    {
        return new self(
            dirname(__DIR__, 2).'/dist',
            public_path('vendor/queue-pilot'),
        );
    }

    public function packageManifestPath(): string
    {
        return $this->distPath.'/manifest.json';
    }

    public function publishedManifestPath(): string
    {
        return $this->publicPath.'/manifest.json';
    }

    /**
     * The Vite dev server URL when running the frontend with HMR.
     */
    public function hotUrl(): ?string
    {
        $hot = $this->distPath.'/hot';

        return is_file($hot) ? rtrim(trim((string) file_get_contents($hot)), '/') : null;
    }

    public function isPublished(): bool
    {
        return is_file($this->publishedManifestPath());
    }

    /**
     * Whether the published assets match the ones shipped with the installed
     * package version (false means `php artisan queue-pilot:publish` is due).
     */
    public function isCurrent(): bool
    {
        if ($this->hotUrl() !== null) {
            return true;
        }

        $package = $this->hash($this->packageManifestPath());
        $published = $this->hash($this->publishedManifestPath());

        return $published !== null && ($package === null || $package === $published);
    }

    /**
     * One word for the state of the published copy: "hot" (Vite dev server),
     * "missing", "outdated" or "current".
     */
    public function status(): string
    {
        return match (true) {
            $this->hotUrl() !== null => 'hot',
            ! $this->isPublished() => 'missing',
            $this->isCurrent() => 'current',
            default => 'outdated',
        };
    }

    public function publishedPath(): string
    {
        return $this->publicPath;
    }

    /**
     * Asset version for Inertia: changes whenever the served assets change.
     */
    public function version(): string
    {
        if ($this->hotUrl() !== null) {
            return 'hot';
        }

        return $this->hash($this->publishedManifestPath()) ?? $this->hash($this->packageManifestPath()) ?? '';
    }

    /**
     * <link>/<script> tags for the entry point.
     */
    public function tags(): HtmlString
    {
        if (($hot = $this->hotUrl()) !== null) {
            return new HtmlString(implode("\n", [
                $this->reactRefresh($hot),
                '<script type="module" src="'.e($hot.'/@vite/client').'"></script>',
                '<script type="module" src="'.e($hot.'/'.self::ENTRY).'"></script>',
            ]));
        }

        $manifest = $this->manifest();
        $entry = $manifest[self::ENTRY] ?? null;

        if (! is_array($entry) || ! isset($entry['file'])) {
            return new HtmlString('');
        }

        $tags = [];

        foreach ($this->cssFor($manifest, self::ENTRY) as $css) {
            $tags[] = '<link rel="stylesheet" href="'.e($this->url($css)).'">';
        }

        foreach ($this->importsFor($manifest, self::ENTRY) as $import) {
            $tags[] = '<link rel="modulepreload" href="'.e($this->url($import)).'">';
        }

        $tags[] = '<script type="module" src="'.e($this->url($entry['file'])).'"></script>';

        return new HtmlString(implode("\n", array_unique($tags)));
    }

    public function url(string $file): string
    {
        return asset($this->publicUrlPath.'/'.ltrim($file, '/'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function manifest(): array
    {
        $path = $this->isPublished() ? $this->publishedManifestPath() : null;

        if ($path === null) {
            return [];
        }

        $manifest = json_decode((string) file_get_contents($path), true);

        return is_array($manifest) ? $manifest : [];
    }

    /**
     * CSS files of a chunk and of the chunks it imports.
     *
     * @param  array<string, mixed>  $manifest
     * @param  array<array-key, true>  $seen
     * @return list<string>
     */
    protected function cssFor(array $manifest, string $key, array &$seen = []): array
    {
        if (isset($seen[$key]) || ! isset($manifest[$key])) {
            return [];
        }

        $seen[$key] = true;
        $css = $manifest[$key]['css'] ?? [];

        foreach ($manifest[$key]['imports'] ?? [] as $import) {
            $css = array_merge($css, $this->cssFor($manifest, $import, $seen));
        }

        return array_values(array_unique($css));
    }

    /**
     * Files of the chunks statically imported by a chunk (for modulepreload).
     *
     * @param  array<string, mixed>  $manifest
     * @param  array<array-key, true>  $seen
     * @return list<string>
     */
    protected function importsFor(array $manifest, string $key, array &$seen = []): array
    {
        $files = [];

        foreach ($manifest[$key]['imports'] ?? [] as $import) {
            if (isset($seen[$import]) || ! isset($manifest[$import]['file'])) {
                continue;
            }

            $seen[$import] = true;
            $files[] = $manifest[$import]['file'];
            $files = array_merge($files, $this->importsFor($manifest, $import, $seen));
        }

        return $files;
    }

    protected function reactRefresh(string $hot): string
    {
        return sprintf(<<<'HTML'
            <script type="module">
                import RefreshRuntime from '%s/@react-refresh'
                RefreshRuntime.injectIntoGlobalHook(window)
                window.$RefreshReg$ = () => {}
                window.$RefreshSig$ = () => (type) => type
                window.__vite_plugin_react_preamble_installed__ = true
            </script>
            HTML, e($hot));
    }

    protected function hash(string $path): ?string
    {
        return is_file($path) ? (md5_file($path) ?: null) : null;
    }
}

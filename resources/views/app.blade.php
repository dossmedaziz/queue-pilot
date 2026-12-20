@php
    /** @var \Dossmedaziz\QueuePilot\Support\Assets $assets */
    $assets = app(\Dossmedaziz\QueuePilot\Support\Assets::class);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>QueuePilot · {{ config('app.name', 'Laravel') }}</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%236366f1' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M2 12h4l3-9 6 18 3-9h4'/%3E%3C/svg%3E">
    <script>
        // Apply the theme before first paint (no flash of the wrong theme).
        (function () {
            try {
                var stored = localStorage.getItem('queue-pilot:theme');
                var dark = stored === 'dark' || ((!stored || stored === 'system') && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', dark);
            } catch (e) {}
        })();
    </script>
    {{ $assets->tags() }}
</head>
<body>
    @unless ($assets->isPublished() || $assets->hotUrl())
        <div style="font-family: ui-sans-serif, system-ui, sans-serif; max-width: 40rem; margin: 4rem auto; padding: 1.5rem; border: 1px solid #fca5a5; background: #fef2f2; color: #7f1d1d; border-radius: .5rem;">
            <strong>QueuePilot's assets have not been published.</strong>
            <p style="margin: .5rem 0 0;">Run <code>php artisan queue-pilot:publish</code> (or <code>php artisan vendor:publish --tag=queue-pilot-assets</code>) and reload this page.</p>
        </div>
    @endunless
    <script data-page="app" type="application/json">{!! json_encode($page, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    <div id="app"></div>
</body>
</html>

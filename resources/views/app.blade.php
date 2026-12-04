<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Replaced by each page's title (app.jsx) once the page loads. --}}
        <title inertia>{{ app(\App\Services\StoreSettings::class)->name() }}</title>

        @php($favicon = app(\App\Services\StoreSettings::class)->imageUrl('favicon'))
        @if ($favicon)
            <link rel="icon" href="{{ $favicon }}">
        @endif

        {{-- Installable on a phone (PWA); see public/sw.js. --}}
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="theme-color" content="#0E4D43">
        @php($logoVersion = ($logoPath = app(\App\Services\StoreSettings::class)->imagePath('web_logo')) ? basename($logoPath) : null)
        <link rel="apple-touch-icon" href="{{ route('app-icon', ['size' => 180, 'v' => $logoVersion], false) }}">
        <meta name="apple-mobile-web-app-capable" content="yes">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @routes
        @viteReactRefresh
        @vite(['resources/js/app.jsx', "resources/js/Pages/{$page['component']}.jsx"])
        @inertiaHead
    </head>
    <body class="font-sans text-zinc-950 antialiased dark:text-white">
        @inertia
    </body>
</html>

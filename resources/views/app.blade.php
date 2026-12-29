<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        <x-inertia::head>
            @foreach ($page['props']['head'] ?? [] as $headTag)
                {!! $headTag !!}
            @endforeach
        </x-inertia::head>

        <link rel="icon" href="/favicon.ico?v=doren" sizes="any">
        <link rel="icon" href="/favicon.svg?v=doren" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png?v=doren" sizes="180x180">
        <link rel="manifest" href="/site.webmanifest">

        <script async src="https://www.googletagmanager.com/gtag/js?id=G-HG3B9LV5RB"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());

            gtag('config', 'G-HG3B9LV5RB');
        </script>


        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
    </head>
    <body class="font-sans antialiased">
        @php
            $prerenderView = 'prerender.'.str_replace('/', '.', $page['component']);
            $isPrerendered = app(\Inertia\Ssr\SsrState::class)->dispatch() === null && view()->exists($prerenderView);
        @endphp
        @if ($isPrerendered)
            <script data-page="app" type="application/json">{!! json_encode($page) !!}</script>
            <div id="app">@include($prerenderView, [
                'props' => json_decode(json_encode($page['props']), true),
                'price' => fn (int $cents, ?string $currency): string => (($currency ?: 'EUR') === 'EUR' ? '€' : $currency.' ').number_format($cents / 100, 2),
            ])</div>
        @else
            <x-inertia::app />
        @endif
    </body>
</html>

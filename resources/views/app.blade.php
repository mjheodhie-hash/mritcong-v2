<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <meta name="color-scheme" content="light">
        <style>html { color-scheme: light; background-color: #F8FAF6; }</style>

        <link rel="icon" href="/brand/mritc-icon.png?v=2" type="image/png">
        <link rel="apple-touch-icon" href="/brand/mritc-icon.png?v=2">

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @include('shared.brand-style')
        <x-inertia::head>
            <title>{{ config('app.name', 'MRITCONG') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>

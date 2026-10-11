<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <link rel="icon" href="{{ asset('mascot.jpg') }}" type="image/jpeg">
        <title>{{ $title ?? config('app.name', 'Xplora') }}</title>
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        @inertiaHead
    </head>
    <body class="min-h-screen bg-[#F6FBF8] text-[#1F2937] antialiased">
        @inertia
    </body>
</html>

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Eventia — USM Event Attendance & Evaluation System' }}</title>
    <meta name="description" content="Eventia — University of Southern Mindanao Event Attendance and Evaluation System">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Mona+Sans:wdth,wght@100..112,400..750&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="{{ asset('images/eventia-logo.png') }}">
    {{-- Arms the entrance before first paint; skipped for reduced motion, history returns, deep links, and errors. --}}
    <script>
        (() => {
            const root = document.documentElement;
            if (!matchMedia('(prefers-reduced-motion: no-preference)').matches || location.hash
                || performance.getEntriesByType('navigation')[0]?.type === 'back_forward') return;
            root.classList.add('enter');
            requestAnimationFrame(() => setTimeout(() => root.classList.contains('enter-go') || root.classList.remove('enter'), 1800));
        })();
    </script>
    @vite('resources/css/app.css')
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}?v={{ filemtime(public_path('css/landing.css')) }}">
    <script src="{{ asset('js/landing.js') }}?v={{ filemtime(public_path('js/landing.js')) }}" defer></script>
</head>
<body class="landing">
    {{ $slot }}
</body>
</html>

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
    @php($fontUrl = 'https://fonts.googleapis.com/css2?family=Mona+Sans:wdth,wght@100..112,400..750&display=swap')
    <link rel="preload" as="style" href="{{ $fontUrl }}">
    {{-- The script decides readiness, so it must not queue behind the photograph it waits for --}}
    <link rel="preload" as="script" href="{{ asset('js/landing.js') }}?v={{ filemtime(public_path('js/landing.js')) }}" fetchpriority="high">
    {{ $preload ?? '' }}
    <link rel="icon" type="image/png" href="{{ asset('images/eventia-logo.png') }}">
    {{-- Holds the first view until it can be presented whole. Runs before any stylesheet, so a slow or
         failed asset can only shorten the entrance, never keep someone from signing in. --}}
    <style>html.hold { background: #0a3d25; } html.hold body { opacity: 0; }</style>
    <script>
        (() => {
            const root = document.documentElement;
            const replay = ['', '#top'].includes(location.hash) && performance.getEntriesByType('navigation')[0]?.type !== 'back_forward';
            root.classList.add('hold');
            if (replay && matchMedia('(prefers-reduced-motion: no-preference)').matches) root.classList.add('enter');

            /* The typeface stays out of the page until its files are here, so text is never set twice */
            const sheet = Object.assign(document.createElement('link'), { rel: 'stylesheet', media: 'print', href: @js($fontUrl) });
            let late = false;
            const fonts = new Promise((resolve, reject) => Object.assign(sheet, { onload: resolve, onerror: reject }))
                .then(() => {
                    if (late) return false;
                    sheet.media = 'all';
                    return document.fonts.load('700 1em "Mona Sans"').then(faces => faces.length > 0);
                })
                .catch(() => false)
                .then(loaded => {
                    if (!loaded) sheet.media = 'print';
                    return loaded && !late;
                });
            document.head.append(sheet);

            let opened = false, finish;
            const done = new Promise(resolve => { finish = resolve; });
            const intents = ['pointerdown', 'keydown', 'wheel', 'touchstart'];
            /* Reload shortcuts still held down and upward wheel inertia are not someone acting */
            const acting = event => event.type === 'keydown' ? !(event.repeat || event.ctrlKey || event.metaKey || event.altKey || ['Control', 'Meta', 'Alt', 'Shift'].includes(event.key))
                : event.type !== 'wheel' || event.deltaY > 0;
            const skip = event => acting(event) && open(false);

            /* Ends the hold once: with the entrance, or by simply showing the page */
            function open(animate) {
                if (opened) return false;
                opened = true;
                clearTimeout(limit);
                intents.forEach(type => removeEventListener(type, skip, true));
                root.classList.remove('hold');
                if (animate) {
                    root.classList.add('enter-go');
                    return true;
                }
                root.classList.remove('enter');
                root.classList.add('settled');
                fontsHere || (late = true, sheet.media = 'print');
                /* A photograph that is still on its way fades in when it can be shown whole */
                const showPhoto = () => document.querySelector('.gate-photo img')?.decode()
                    .then(() => root.classList.add('photo-in')).catch(() => {});
                document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', showPhoto) : showPhoto();
                finish();
                return true;
            }

            let fontsHere = false;
            fonts.then(loaded => { fontsHere = loaded; });
            /* Upper bound only. Readiness itself is decided in landing.js. */
            const limit = setTimeout(open, root.classList.contains('enter') ? 5000 : 1200, false);
            intents.forEach(type => addEventListener(type, skip, { capture: true, passive: true }));
            window.eventiaEntrance = { fonts, done, acting, finish, open, get opened() { return opened; } };
        })();
    </script>
    <noscript><link rel="stylesheet" href="{{ $fontUrl }}"></noscript>
    @vite('resources/css/app.css')
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}?v={{ filemtime(public_path('css/landing.css')) }}">
    <script src="{{ asset('js/landing.js') }}?v={{ filemtime(public_path('js/landing.js')) }}" defer></script>
</head>
<body class="landing">
    {{ $slot }}
</body>
</html>

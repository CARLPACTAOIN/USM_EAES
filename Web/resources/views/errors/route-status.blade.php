@php
    $status = $status ?? 404;
    $title = $title ?? 'Page not found';
    $message = $message ?? 'The page you requested is unavailable.';
    $tone = $tone ?? 'default';
    $method = request()->method();
    $path = '/' . ltrim(request()->path(), '/');

    // A signed-in person is never sent to the login page (brief UI-0080/0081).
    if (auth()->check() && auth()->user()?->hasAnyRole(['Super Admin (OSA)', 'USG Admin', 'LSG Admin', 'Society Admin', 'Academic Unit Admin', 'Office Event Admin', 'HR Admin'])) {
        $homeUrl = route('dashboard');
        $homeLabel = 'Return to dashboard';
    } elseif (auth()->check() && auth()->user()?->hasRole('Student')) {
        $homeUrl = route('portal');
        $homeLabel = 'Return to portal';
    } elseif (auth()->check()) {
        $homeUrl = route(app(\App\Support\HomeRouteResolver::class)->resolve(auth()->user()));
        $homeLabel = 'Go to your workspace';
    } else {
        $homeUrl = route('login');
        $homeLabel = 'Return to login';
    }

    // If that workspace is the page that just refused, the role page explains which role is missing instead.
    if (auth()->check() && rtrim(parse_url($homeUrl, PHP_URL_PATH) ?? '', '/') === rtrim($path, '/')) {
        $homeUrl = route('authority-context.index');
        $homeLabel = 'See your roles';
    }
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $status }} {{ $title }} — Eventia</title>
    <meta name="description" content="Eventia route status page">
    <link rel="icon" type="image/png" href="{{ asset('images/eventia-logo.png') }}">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Mona+Sans:wdth,wght@100..112,400..750&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/site-refresh.css') }}">
    <link rel="stylesheet" href="{{ asset('css/eventia.css') }}">
</head>
<body class="route-error-body">
    <main class="route-error-card" role="alert" aria-live="polite">
        <span class="route-error-code route-error-code--{{ $tone }}">{{ $status }}</span>
        <h1 class="route-error-title">{{ $title }}</h1>
        <p class="route-error-message">{{ $message }}</p>

        <dl class="route-error-meta">
            <div>
                <dt>Request</dt>
                <dd>{{ $method }} {{ $path }}</dd>
            </div>
            <div>
                <dt>System</dt>
                <dd>Eventia Portal</dd>
            </div>
        </dl>

        <div class="route-error-actions">
            <a href="{{ $homeUrl }}" class="route-error-button route-error-button--primary">{{ $homeLabel }}</a>
            <button type="button" class="route-error-button" onclick="history.length > 1 ? history.back() : window.location.assign(@js($homeUrl))">
                Go Back
            </button>
        </div>
    </main>
</body>
</html>

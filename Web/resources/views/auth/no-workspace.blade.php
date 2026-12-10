<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>No workspace assigned — Eventia</title>
    <link rel="stylesheet" href="{{ asset('css/site-refresh.css') }}">
    <link rel="stylesheet" href="{{ asset('css/eventia.css') }}">
</head>
<body class="route-error-body">
    <main class="route-error-card">
        <h1 class="route-error-title">No workspace assigned</h1>
        <p class="route-error-message">You are signed in to Eventia as {{ auth()->user()->email }}. If you need access to a workspace, contact the Office of Student Affairs.</p>
        <form class="route-error-actions" method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="route-error-button route-error-button--primary" type="submit">Sign out</button>
        </form>
    </main>
</body>
</html>

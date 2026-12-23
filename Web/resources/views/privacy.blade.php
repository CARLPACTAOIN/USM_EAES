@php($retentionDays = (int) config('services.eaes.unlinked_scan_retention_days'))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Privacy notice — Eventia</title>
    <link rel="icon" type="image/png" href="{{ asset('images/eventia-logo.png') }}">
    <link href="https://fonts.googleapis.com/css2?family=Mona+Sans:wdth,wght@100..112,400..750&display=swap" rel="stylesheet">
    @vite('resources/css/app.css')
    <link rel="stylesheet" href="{{ asset('css/site-refresh.css') }}">
    <link rel="stylesheet" href="{{ asset('css/eventia.css') }}">
</head>
<body>
    <main class="privacy-page">
        <a class="text-link" href="{{ auth()->check() ? route(app(\App\Support\HomeRouteResolver::class)->resolve(auth()->user())) : route('login') }}">{{ auth()->check() ? 'Back to Eventia' : 'Back to sign in' }}</a>
        <h1>Privacy notice</h1>
        <p>Eventia is the event attendance and evaluation system of the {{ config('services.eaes.university_name') }}. This notice explains what it records about you and why, under the Data Privacy Act of 2012 (Republic Act No. 10173). Version {{ \Illuminate\Support\Carbon::parse(\App\Support\PrivacyNotice::VERSION)->format('F j, Y') }}.</p>

        <h2>What Eventia records</h2>
        <ul>
            <li>Your name and USM email address, from your Google sign-in. Eventia never receives your Google password.</li>
            <li>For students: your ID number, the code in your ID card’s QR, year level, college, department, program, and organizations.</li>
            <li>The date and time you are scanned in and out of an event, and which scanner recorded it. Location is not recorded.</li>
            <li>Event evaluations you choose to send.</li>
            <li>For organizers and approvers: your role, decisions, remarks, and changes you make to records.</li>
        </ul>

        <h2>Why it is recorded</h2>
        <p>To confirm attendance, process event proposals and permits, prepare event reports, and keep a record of who made each decision. Your information is not sold, used for advertising, or sent to an AI service.</p>

        <h2>Who can see it</h2>
        <ul>
            <li>Officers of an event see the attendance of its participants.</li>
            <li>Assigned scanners keep the event’s list of names, ID numbers, programs, and QR codes on their phone so it works without a signal. The app removes the list when the event is completed.</li>
            <li>The Office of Student Affairs sees records for all events except internal events of organizations.</li>
            <li>No page or report shows who wrote an evaluation. Eventia stores your account with it only to accept one evaluation per person, and shows results only after at least {{ config('services.eaes.evaluation_min_responses') }} responses.</li>
        </ul>

        <h2>How long it is kept</h2>
        <p>Attendance, evaluation, and approval records are kept as university records.
            @if($retentionDays > 0)
                Scans that were never matched to a person are deleted {{ $retentionDays }} days after the event.
            @endif
            Ask the contact below about the retention period that applies to your records.</p>

        <h2>Your rights</h2>
        <p>You may ask to see your records, correct them, object to their use, or ask for their removal where the law allows. You may also file a complaint with the National Privacy Commission.</p>

        <h2>Contact</h2>
        <p>{{ config('services.eaes.privacy_contact') }}</p>
    </main>
</body>
</html>

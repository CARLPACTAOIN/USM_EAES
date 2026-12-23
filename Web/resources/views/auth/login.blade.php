@php($allowedDomain = \Illuminate\Support\Str::lower(ltrim((string) config('services.eaes.allowed_email_domain', 'usm.edu.ph'), '@')))
@php($gateSources = asset('images/landing/usm-gate-1100.webp').' 1100w, '.asset('images/landing/usm-gate-1680.webp').' 1680w, '.asset('images/landing/usm-gate-2048.webp').' 2048w')
@php($gateSizes = '(min-width: 1024px) 85vw, (min-width: 640px) 100vw, 160vw')
<x-layouts.guest title="Sign in — Eventia">
    <x-slot:preload>
        <link rel="preload" as="image" href="{{ asset('images/landing/usm-gate-2048.webp') }}" imagesrcset="{{ $gateSources }}" imagesizes="{{ $gateSizes }}" fetchpriority="high">
        <link rel="preload" as="image" href="{{ asset('images/landing/eventia-mark.webp') }}">
    </x-slot:preload>
    <main>
        <section class="gate" aria-labelledby="gate-title">
            <figure class="gate-photo">
                <img src="{{ asset('images/landing/usm-gate-2048.webp') }}"
                     srcset="{{ $gateSources }}"
                     sizes="{{ $gateSizes }}"
                     width="2048" height="1365" fetchpriority="high"
                     alt="A student cycles toward the welcome gate of the University of Southern Mindanao.">
                <figcaption class="photo-credit">Photo by MAiC Photography</figcaption>
            </figure>

            <div class="gate-panel">
                {{-- The seam follows the flared, gold-edged pillar of the USM gate. --}}
                <svg class="seam seam-side" viewBox="0 0 160 800" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                    <path class="seam-fill" d="M10 -10C22 250 128 300 128 480C128 620 92 700 66 810H162V-10Z"/>
                    <path class="seam-gold" d="M10 -10C22 250 128 300 128 480C128 620 92 700 66 810"/>
                    <path class="seam-green" d="M19 -10C31 250 137 300 137 480C137 620 101 700 75 810"/>
                    <path class="seam-light" d="M10 -10C22 250 128 300 128 480C128 620 92 700 66 810"/>
                </svg>
                <svg class="seam seam-top" viewBox="0 0 800 80" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                    <path class="seam-fill" d="M-10 8C230 14 300 60 480 60C620 60 710 40 810 26V82H-10Z"/>
                    <path class="seam-gold" d="M-10 8C230 14 300 60 480 60C620 60 710 40 810 26"/>
                    <path class="seam-green" d="M-10 18C230 24 300 70 480 70C620 70 710 50 810 36"/>
                </svg>

                {{-- Entrance only: the curve that lays the panel down. --}}
                <svg class="seam seam-side seam-sweep" viewBox="0 0 160 800" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                    <path class="seam-gold" d="M10 -10C22 250 128 300 128 480C128 620 92 700 66 810"/>
                </svg>
                <svg class="seam seam-top seam-sweep" viewBox="0 0 800 80" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                    <path class="seam-gold" d="M-10 8C230 14 300 60 480 60C620 60 710 40 810 26"/>
                </svg>

                <div class="gate-content">
                    <div class="brand">
                        <img src="{{ asset('images/landing/eventia-mark.webp') }}" alt="" width="240" height="186">
                        <p><strong>Eventia</strong><span>University of Southern Mindanao</span></p>
                    </div>

                    <div class="gate-message">
                        <h1 id="gate-title">Every USM event starts here.</h1>
                        <p class="gate-lead">Plan activities, get them approved, record attendance, and learn from the people who came.</p>
                    </div>

                    <div class="sign-in">
                        @if(session('error'))
                        <p class="sign-in-error" role="alert">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5M12 16.2v.1"/></svg>
                            <span>{{ session('error') }}</span>
                        </p>
                        @endif

                        <a href="{{ route('auth.google') }}" id="google-login-btn" class="google-button" aria-describedby="google-login-help">
                            <svg viewBox="0 0 48 48" aria-hidden="true" focusable="false">
                                <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                                <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
                                <path fill="#FBBC05" d="M10.53 28.59A14.5 14.5 0 0 1 9.77 24c0-1.6.27-3.14.76-4.59l-7.98-6.19A23.9 23.9 0 0 0 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
                                <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
                            </svg>
                            <span>Continue with USM Google account</span>
                        </a>
                        <p id="google-login-help" class="sign-in-help">Only <strong>{{ '@'.$allowedDomain }}</strong> accounts can sign in. <a href="{{ route('privacy') }}">Privacy notice</a></p>
                    </div>
                </div>

                {{-- Rests on the seam (desktop) or on a hill in the next section's colour (smaller screens). --}}
                <a href="#lap" class="descend">
                    <svg class="descend-hill" viewBox="0 0 240 60" aria-hidden="true" focusable="false">
                        <path class="descend-hill-fill" d="M0 60C62 60 66 4 120 4C174 4 178 60 240 60Z"/>
                        <path class="descend-hill-edge" d="M0 60C62 60 66 4 120 4C174 4 178 60 240 60"/>
                    </svg>
                    <span class="descend-mark" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false"><path d="M6 6L12 12L18 6"/><path d="M6 13L12 19L18 13"/></svg>
                    </span>
                    <span class="descend-label">See how an event comes together</span>
                </a>
            </div>
        </section>

        <section class="lap" id="lap" tabindex="-1" aria-labelledby="lap-title">
            <div class="lap-inner">
                <div class="lap-heading">
                    <h2 id="lap-title">From first proposal to final report</h2>
                    <p>Organizations, university offices, and students follow the same event, all the way around.</p>
                </div>

                <figure class="lap-photo">
                    <img src="{{ asset('images/landing/usm-oval-1440.webp') }}"
                         srcset="{{ asset('images/landing/usm-oval-800.webp') }} 800w, {{ asset('images/landing/usm-oval-1440.webp') }} 1440w"
                         sizes="100vw" width="1440" height="810" loading="lazy"
                         alt="Aerial view of students gathered in formation on the USM oval, near a green and gold campus building.">
                    {{-- One lap of the oval, then out of the photograph and into the event stages. --}}
                    <svg class="lap-route" viewBox="0 0 1400 787.5" aria-hidden="true" focusable="false">
                        <path pathLength="1" d="M760 653C726 652 685 652 650 646C614 640 578 630 545 617C511 603 482 588 450 567C417 545 383 516 350 489C316 461 283 429 250 402C216 374 173 342 150 325C126 307 117 305 108 295C98 284 92 274 94 262C95 249 99 232 115 220C131 207 159 196 190 188C220 179 265 174 300 170C335 165 370 161 400 160C430 158 446 155 480 159C513 163 563 174 600 184C636 193 666 203 700 214C733 224 766 234 800 245C833 255 870 266 900 277C930 287 955 297 980 310C1005 322 1031 337 1050 352C1069 367 1084 383 1094 400C1103 416 1105 431 1105 450C1105 468 1103 493 1094 512C1084 530 1074 544 1050 562C1026 580 983 605 950 620C916 634 881 641 850 647C818 652 793 653 760 653C560 660 77 590 77 790"/>
                    </svg>
                    {{-- Scroll story: shown only when public/js/landing.js enables it. --}}
                    <div class="story" aria-hidden="true">
                        <div class="story-tint"></div>
                        <div class="story-ground"></div>
                        <svg focusable="false">
                            <g class="story-camera">
                                <path class="story-track" d="M760 653C793 653 818 652 850 647C881 641 916 634 950 620C983 605 1026 580 1050 562C1074 544 1084 530 1094 512C1103 493 1105 468 1105 450C1105 431 1103 416 1094 400C1084 383 1069 367 1050 352C1031 337 1005 322 980 310C955 297 930 287 900 277C870 266 833 255 800 245C766 234 733 224 700 214C666 203 636 193 600 184C563 174 513 163 480 159C446 155 430 158 400 160C370 161 335 165 300 170C265 174 220 179 190 188C159 196 131 207 115 220C99 232 95 249 94 262C92 274 98 284 108 295C117 305 126 307 150 325C173 342 216 374 250 402C283 429 316 461 350 489C383 516 417 545 450 567C482 588 511 603 545 617C578 630 614 640 650 646C685 652 726 652 760 653"/>
                                <path class="story-line"/>
                            </g>
                        </svg>
                        <span class="story-flag"><span>Propose</span></span>
                        <span class="story-flag"><span>Get approval</span></span>
                        <span class="story-flag"><span>Receive the permit</span></span>
                        <span class="story-flag"><span>Record attendance</span></span>
                        <span class="story-flag"><span>Listen and report</span></span>
                    </div>
                    <figcaption class="photo-credit">Photo by The Mindanao Tech</figcaption>
                </figure>

                {{-- Continues the gate's seam, so one gold line runs down the page. --}}
                <svg class="seam seam-side" viewBox="0 0 160 800" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                    <path class="seam-fill" d="M69 0C42 110 14 190 14 340C14 520 104 590 104 800H162V0Z"/>
                    <path class="seam-gold" d="M69 0C42 110 14 190 14 340C14 520 104 590 104 800"/>
                    <path class="seam-green" d="M78 0C51 110 23 190 23 340C23 520 113 590 113 800"/>
                </svg>
                <svg class="seam seam-top" viewBox="0 0 800 80" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                    <path class="seam-fill" d="M-10 26C90 40 180 60 320 60C500 60 570 18 810 12V82H-10Z"/>
                    <path class="seam-gold" d="M-10 26C90 40 180 60 320 60C500 60 570 18 810 12"/>
                </svg>

                <svg class="story-marker" aria-hidden="true" focusable="false">
                    <g class="story-head"><circle r="17"/><path d="M0 -9L9 0L0 9L-9 0Z"/></g>
                </svg>

                <ol class="stages" role="list">
                    <li><h3>Propose</h3><p>Prepare the activity, schedule, venue, and evaluation form in one proposal.</p></li>
                    <li><h3>Get approval</h3><p>The right people review it in order. Remarks and revisions stay with the proposal.</p></li>
                    <li><h3>Receive the permit</h3><p>Once every required approval is in, OSA’s final approval releases the digital permit.</p></li>
                    <li><h3>Record attendance</h3><p>Assigned scanners check people in and out, even where the signal is weak.</p></li>
                    <li><h3>Listen and report</h3><p>Attendees share optional feedback, and organizers get clear summaries.</p></li>
                </ol>
            </div>
        </section>
    </main>

    <footer class="landing-footer">
        <p>Eventia: USM Event Attendance & Evaluation System</p>
        <a href="{{ route('privacy') }}">Privacy notice</a>
        <a href="#top">Back to sign in</a>
    </footer>
</x-layouts.guest>

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Eventia — USM Event Attendance & Evaluation System' }}</title>
    <meta name="description" content="Eventia — University of Southern Mindanao Event Attendance and Evaluation System">
    <link rel="icon" type="image/png" href="{{ asset('images/eventia-logo.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Mona+Sans:wdth,wght@100..112,400..750&display=swap" rel="stylesheet">
    @if(request()->routeIs('portal.profile*'))
        <script src="{{ asset('vendor/html5-qrcode/html5-qrcode.min.js') }}"></script>
        <script>
            document.addEventListener('alpine:init', () => {
                window.Alpine.data('profileQrScanner', (initialValue = '') => ({
                    mode: 'scanner',
                    scannedValue: initialValue || '',
                    scanning: false,
                    cameraError: '',
                    readerId: '',
                    scanner: null,
                    init() {
                        this.readerId = `qr-reader-${Math.random().toString(36).slice(2)}`;
                        this.$nextTick(() => {
                            if (this.$refs.reader) {
                                this.$refs.reader.id = this.readerId;
                            }
                        });
                    },
                    async startScanner() {
                        this.cameraError = '';
                        if (!this.readerId || !window.Html5Qrcode) {
                            this.cameraError = 'Camera scanner is unavailable. Use manual entry instead.';
                            this.mode = 'manual';
                            return;
                        }

                        this.scanner = new window.Html5Qrcode(this.readerId);

                        try {
                            await this.scanner.start(
                                { facingMode: 'environment' },
                                { fps: 10, qrbox: { width: 250, height: 250 } },
                                async (decodedText) => {
                                    this.scannedValue = decodedText;
                                    await this.stopScanner();
                                },
                                () => {}
                            );
                            this.scanning = true;
                        } catch (error) {
                            this.cameraError = 'Camera access failed. Use manual entry instead.';
                            this.mode = 'manual';
                            this.scanning = false;
                        }
                    },
                    async stopScanner() {
                        if (!this.scanner) {
                            this.scanning = false;
                            return;
                        }

                        try {
                            await this.scanner.stop();
                            await this.scanner.clear();
                        } catch (error) {
                            // html5-qrcode throws if stop runs before a stream fully starts.
                        }

                        this.scanner = null;
                        this.scanning = false;
                    }
                }));
            });
        </script>
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/site-refresh.css') }}">
    @if(request()->routeIs('dashboard.events*') || request()->routeIs('dashboard.venues*', 'dashboard.my-spaces') || request()->routeIs('dashboard.venue-availability*') || request()->routeIs('dashboard.admin-users*') || request()->routeIs('dashboard.admin-access*') || request()->routeIs('dashboard.organizations.index', 'dashboard.school-years.workspace.*', 'dashboard.departments.workspace.*', 'dashboard.programs.workspace.*', 'dashboard.officer-roster-workspace.*') || request()->routeIs('dashboard.analytics*') || request()->routeIs('portal.profile*') || request()->routeIs('dashboard.proposal-process-templates*'))
        <link rel="stylesheet" href="{{ asset('css/proposal-modal.css') }}">
    @endif
    <link rel="stylesheet" href="{{ asset('css/eventia.css') }}?v={{ filemtime(public_path('css/eventia.css')) }}">
    @livewireStyles
    @stack('styles')
</head>
@php
    $hasMobileTabs = auth()->user()?->hasRole('Student') && ! auth()->user()?->hasAnyRole(['Super Admin (OSA)', 'USG Admin', 'LSG Admin', 'Society Admin', 'Academic Unit Admin', 'Office Event Admin', 'HR Admin']);
@endphp
<body @class(['eaes-app-body min-h-dvh', 'has-mobile-tabs' => $hasMobileTabs]) x-data="sidebar" @keydown.escape.window="close()">
    <a href="#main" class="skip-link">Skip to content</a>
    @php
        $isAdmin = auth()->user()?->hasAnyRole(['Super Admin (OSA)', 'USG Admin', 'LSG Admin', 'Society Admin', 'Academic Unit Admin', 'Office Event Admin', 'HR Admin']);
        $hasStudentPortal = auth()->user()?->hasRole('Student');
    @endphp

    {{-- Mobile Top Bar --}}
    <header class="mobile-topbar lg:hidden fixed top-0 left-0 right-0 z-50 h-14 flex items-center justify-between px-4 bg-(--color-sidebar) text-white">
        <button @click="toggle()" x-ref="drawerToggle" class="btn-icon text-white" aria-label="Open navigation" aria-controls="app-sidebar" :aria-expanded="open.toString()">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        <div class="flex items-center gap-2">
            <img src="{{ asset('images/landing/eventia-mark.webp') }}" alt="" width="30" height="24">
            <strong>Eventia</strong>
        </div>
        <div class="w-8 h-8 rounded-full bg-(--color-sidebar-active) flex items-center justify-center text-xs font-semibold">
            {{ substr(auth()->user()->name ?? 'U', 0, 1) }}
        </div>
    </header>

    {{-- Mobile Overlay --}}
    <div x-show="open" @click="close()" class="lg:hidden fixed inset-0 z-50 bg-black/50" x-transition.opacity x-cloak></div>

    {{-- Sidebar --}}
    <aside id="app-sidebar" class="sidebar" :class="{ 'open': open }" x-ref="drawer" :inert="drawer && ! open" @keydown.tab="trap($event)" aria-label="Navigation">
        <div class="sidebar-head">
            <a href="{{ $isAdmin ? route('dashboard') : ($hasStudentPortal ? route('portal') : route('dashboard.workflow-tasks.index')) }}" class="sidebar-brand">
                <span><img src="{{ asset('images/landing/eventia-mark.webp') }}" alt="" width="38" height="30"></span>
                <span><strong>Eventia</strong><small><span class="sidebar-brand-full">University of Southern Mindanao</span><abbr class="sidebar-brand-short" title="University of Southern Mindanao">USM</abbr></small></span>
            </a>
            <button type="button" class="sidebar-close" x-ref="drawerClose" @click="close()" aria-label="Close navigation">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 6l12 12M6 18L18 6"/></svg>
            </button>
        </div>

        @if(($authorityContexts ?? collect())->count() > 1)
            <form method="POST" action="{{ route('authority-context.store') }}" class="sidebar-authority">
                @csrf
                <label for="sidebar-authority-context">Acting as</label>
                <div><select id="sidebar-authority-context" name="assignment_id" required title="Acting as">
                    <option value="" class="text-slate-900">Select organization</option>
                    @foreach($authorityContexts as $assignment)
                        <option value="{{ $assignment->id }}" class="text-slate-900" @selected($currentAdminScope?->assignment?->id === $assignment->id)>
                            {{ $assignment->organization?->acronym ?? $assignment->organization?->name ?? $assignment->role_name }} · {{ $assignment->position_title ?? $assignment->role_name }}
                        </option>
                    @endforeach
                </select>
                <button type="submit">Use<span class="sr-only"> this context</span></button></div>
            </form>
        @endif

        <nav class="sidebar-scroll" aria-label="Main">
            @foreach($sidebarNavigation ?? [] as $group)
                @if($group['label'])
                    <p class="sidebar-group">{{ $group['label'] }}</p>
                @endif
                @foreach($group['items'] as $item)
                    <x-nav-link :href="route($item['route'], $item['parameters'] ?? [])" :active="request()->routeIs(...$item['active'])" :label="$item['label']">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="{{ $item['icon'] }}"/></svg>
                        @isset($item['badge'])
                            <x-slot:badge>@livewire('dashboard.notification-sidebar-badge', ['type' => $item['badge']], key('sidebar-notification-'.$item['badge']))</x-slot:badge>
                        @endisset
                    </x-nav-link>
                @endforeach
            @endforeach
        </nav>

        {{-- Name and role always; the email joins them when the window is tall enough (brief §1). --}}
        @php
            $dockAssignment = $currentAdminScope?->assignment ?? null;
            $dockRole = $dockAssignment
                ? trim(($dockAssignment->position_title ?: $dockAssignment->role_name).' · '.($dockAssignment->organization?->acronym ?? $dockAssignment->organization?->name ?? ''), ' ·')
                : null;
            if ($dockRole === null && auth()->user()?->hasAnyRole(['Faculty', 'Chief Security'])) {
                // Institutional approvers (adviser, chair, dean, security) hold an appointment, not an admin scope.
                $dockAppointment = auth()->user()?->activeAdminAssignments()->currentlyEffective()
                    ->whereIn('role_name', array_keys(\App\Services\AdminAssignmentService::INSTITUTIONAL_APPOINTMENTS))
                    ->whereHas('schoolYear', fn ($year) => $year->where('status', '!=', \App\Models\SchoolYear::STATUS_CLOSED))
                    ->with(['organization', 'department', 'college'])->first();
                $dockRole = $dockAppointment
                    ? trim($dockAppointment->role_name.' · '.($dockAppointment->organization?->acronym ?? $dockAppointment->department?->code ?? $dockAppointment->college?->code ?? ''), ' ·')
                    : null;
            }
            $dockRole ??= auth()->user()?->getRoleNames()->first() ?? '';
        @endphp
        <div class="eaes-user-dock">
            <div title="{{ trim((auth()->user()->name ?? 'User').' · '.$dockRole.' · '.(auth()->user()->email ?? ''), ' ·') }}">
                {{-- Students have My profile instead. --}}
                @unless($hasStudentPortal)<a class="dock-account" href="{{ route('account.show') }}" @if(request()->routeIs('account.show')) aria-current="page" @endif><span class="sr-only">My account: </span>@endunless
                <p>{{ auth()->user()->name ?? 'User' }}</p>
                @if($dockRole)<p class="dock-role">{{ $dockRole }}</p>@endif
                <p class="dock-email">{{ auth()->user()->email ?? '' }}</p>
                @unless($hasStudentPortal)</a>@endunless
            </div>
            <button type="button" class="dock-signout" aria-label="Sign out" title="Sign out"
                    onclick="document.getElementById('sign-out-confirm-modal')?.showModal()"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg></button>
        </div>
        <svg class="sidebar-seam" viewBox="0 0 14 800" preserveAspectRatio="none" aria-hidden="true" focusable="false">
            <path d="M0 0H3C3 190 12 300 12 470C12 620 7 720 4 800H0Z"/>
            <path d="M3 0C3 190 12 300 12 470C12 620 7 720 4 800"/>
        </svg>
    </aside>

    <dialog id="sign-out-confirm-modal"
            class="confirm-modal"
            aria-labelledby="sign-out-confirm-title"
            aria-describedby="sign-out-confirm-description"
            onclick="if (event.target === this) this.close()">
        <div class="confirm-modal-panel">
            <div class="confirm-modal-header">
                <span class="confirm-modal-icon" aria-hidden="true">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                </span>
                <div>
                    <h2 id="sign-out-confirm-title" class="confirm-modal-title">Sign out?</h2>
                    <p id="sign-out-confirm-description" class="confirm-modal-description">Your current session will end on this device.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('logout') }}" class="confirm-modal-actions">
                @csrf
                <button type="button" onclick="document.getElementById('sign-out-confirm-modal')?.close()" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-destructive">Sign out</button>
            </form>
        </div>
    </dialog>

    {{-- Main Content --}}
    <main id="main" tabindex="-1" class="main-content min-h-dvh pt-14 lg:pt-0">
        {{-- Flash Messages --}}
        @if(session('success'))
        <div class="toast toast-success" x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4000)" x-transition x-cloak role="status">
            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span class="text-sm">{{ session('success') }}</span>
            <button @click="show = false" class="ml-auto" aria-label="Dismiss"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg></button>
        </div>
        @endif

        @if(session('error'))
        {{-- Errors stay until dismissed: a failure must not disappear before it is read. --}}
        <div class="toast toast-error" x-data="{ show: true }" x-show="show" x-transition x-cloak role="alert">
            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span class="text-sm">{{ session('error') }}</span>
            <button @click="show = false" class="ml-auto" aria-label="Dismiss"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg></button>
        </div>
        @endif

        <div class="eaes-page-shell p-4 lg:p-8">
            {{ $slot }}
        </div>
    </main>

    @if($hasMobileTabs)
        <nav class="mobile-tabs" aria-label="Student portal">
            <a href="{{ route('portal') }}" @if(request()->routeIs('portal')) aria-current="page" @endif><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>Home</a>
            <a href="{{ route('portal.profile') }}" @if(request()->routeIs('portal.profile*')) aria-current="page" @endif><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>Profile</a>
            <a href="{{ route('portal.evaluations') }}" @if(request()->routeIs('portal.evaluations') || request()->routeIs('portal.evaluation')) aria-current="page" @endif><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5h6m-7 4h8m-9 4h5m-6 8h12a2 2 0 0 0 2-2V7.5L14.5 2H6a2 2 0 0 0-2 2v15a2 2 0 0 0 2 2z"/></svg>Evaluations</a>
        </nav>
    @endif

    @livewireScriptConfig
    @stack('scripts')
</body>
</html>

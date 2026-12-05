<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Eventia â€” USM Event Attendance & Evaluation System' }}</title>
    <meta name="description" content="Eventia â€” University of Southern Mindanao Event Attendance and Evaluation System">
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
    @if(request()->routeIs('dashboard.events*') || request()->routeIs('dashboard.venues*') || request()->routeIs('dashboard.venue-availability*') || request()->routeIs('dashboard.admin-users*') || request()->routeIs('dashboard.admin-access*') || request()->routeIs('dashboard.school-years.workspace.*', 'dashboard.departments.workspace.*', 'dashboard.programs.workspace.*', 'dashboard.officer-roster-workspace.*') || request()->routeIs('dashboard.analytics*') || request()->routeIs('portal.profile*') || request()->routeIs('dashboard.proposal-process-templates*'))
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
        $notificationSummary = $notificationSummary ?? ['unread_count' => 0, 'needs_action_count' => 0];
        $unreadNotificationCount = (int) ($notificationSummary['unread_count'] ?? 0);
        $unreadNotificationLabel = $unreadNotificationCount > 99 ? '99+' : (string) $unreadNotificationCount;
        $canManageOrganizationProfile = $currentAdminScope
            && !$currentAdminScope->isSuperAdmin()
            && $currentAdminScope->organization;
    @endphp

    {{-- â”€â”€â”€ Mobile Top Bar â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ --}}
    <header class="mobile-topbar lg:hidden fixed top-0 left-0 right-0 z-50 h-14 flex items-center justify-between px-4 bg-(--color-sidebar) text-white">
        <button @click="toggle()" class="btn-icon text-white" aria-label="Toggle navigation">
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

    {{-- â”€â”€â”€ Mobile Overlay â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ --}}
    <div x-show="open" @click="close()" class="lg:hidden fixed inset-0 z-50 bg-black/50" x-transition.opacity x-cloak></div>

    {{-- â”€â”€â”€ Sidebar â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ --}}
    <aside class="sidebar" :class="{ 'open': open }">
        <a href="{{ $isAdmin ? route('dashboard') : ($hasStudentPortal ? route('portal') : route('dashboard.workflow-tasks.index')) }}" class="sidebar-brand">
            <span><img src="{{ asset('images/landing/eventia-mark.webp') }}" alt="" width="38" height="30"></span>
            <span><strong>Eventia</strong><small>University of Southern Mindanao</small></span>
        </a>

        @if(($authorityContexts ?? collect())->count() > 1)
            <form method="POST" action="{{ route('authority-context.store') }}" class="sidebar-authority">
                @csrf
                <label for="sidebar-authority-context">Active authority</label>
                <div><select id="sidebar-authority-context" name="assignment_id" required>
                    <option value="" class="text-slate-900">Select organization</option>
                    @foreach($authorityContexts as $assignment)
                        <option value="{{ $assignment->id }}" class="text-slate-900" @selected($currentAdminScope?->assignment?->id === $assignment->id)>
                            {{ $assignment->organization?->acronym ?? $assignment->organization?->name ?? $assignment->role_name }} Â· {{ $assignment->position_title ?? $assignment->role_name }}
                        </option>
                    @endforeach
                </select>
                <button type="submit">Use this context</button></div>
            </form>
        @endif

        <nav class="sidebar-scroll" aria-label="Main">
            @if($isAdmin)
                <p class="sidebar-group">Events</p>
                <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" label="Overview"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg><x-slot:badge>@livewire('dashboard.notification-sidebar-badge', ['type' => 'unread'], key('sidebar-notification-unread'))</x-slot:badge></x-nav-link>
                <x-nav-link :href="route('dashboard.events')" :active="request()->routeIs('dashboard.events*')" label="Event Proposals"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg><x-slot:badge>@livewire('dashboard.notification-sidebar-badge', ['type' => 'needs_action'], key('sidebar-notification-needs-action'))</x-slot:badge></x-nav-link>
                <x-nav-link :href="route('dashboard.workflow-tasks.index')" :active="request()->routeIs('dashboard.workflow-tasks*')" label="Workflow Tasks"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 6.75h11.25M9 12h11.25M9 17.25h11.25M4.5 6.75l1.5 1.5 2.25-3M4.5 12l1.5 1.5 2.25-3M4.5 17.25l1.5 1.5 2.25-3"/></svg></x-nav-link>
                @can('create-proposals')
                <x-nav-link :href="route('dashboard.venue-availability')" :active="request()->routeIs('dashboard.venue-availability*')" label="Venue Availability"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 20h16M6 20V8l6-4 6 4v12M9 12h6m-6 4h6"/></svg></x-nav-link>
                @endcan

                <p class="sidebar-group">Attendance and results</p>
                <x-nav-link :href="route('dashboard.pending-links')" :active="request()->routeIs('dashboard.pending-links*')" label="Pending QR Links"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg></x-nav-link>
                <x-nav-link :href="route('dashboard.analytics')" :active="request()->routeIs('dashboard.analytics*')" label="Analytics"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg></x-nav-link>

                @if($canManageOrganizationProfile || auth()->user()?->hasRole('Super Admin (OSA)'))
                    <p class="sidebar-group">Administration</p>
                @endif
                @if($canManageOrganizationProfile)
                <x-nav-link :href="route('dashboard.organization-profile')" :active="request()->routeIs('dashboard.organization-profile*')" label="Organization Profile"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3.75 21h16.5M4.5 3h15l-.75 18H5.25L4.5 3zm3.75 4.5h7.5m-7.5 4h7.5m-7.5 4h4"/></svg></x-nav-link>
                @endif
                @if(auth()->user()?->hasRole('Super Admin (OSA)'))
                <x-nav-link :href="route('dashboard.venues')" :active="request()->routeIs('dashboard.venues*')" label="Venue Catalog"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 20h16M6 20V8l6-4 6 4v12M9 12h6m-6 4h6"/></svg></x-nav-link>
                <x-nav-link :href="route('dashboard.proposal-process-templates.index')" :active="request()->routeIs('dashboard.proposal-process-templates*') || request()->routeIs('dashboard.proposal-process-template-versions*')" label="Workflow Templates"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 6.75h11.25M9 12h11.25M9 17.25h11.25M3.75 6.75h.008v.008H3.75V6.75zm0 5.25h.008v.008H3.75V12zm0 5.25h.008v.008H3.75v-.008z"/></svg></x-nav-link>
                <x-nav-link :href="route('dashboard.admin-users')" :active="request()->routeIs('dashboard.admin-users*') || request()->routeIs('dashboard.admin-access*')" label="Admin Access"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg></x-nav-link>
                <x-nav-link :href="route('dashboard.departments.workspace.index')" :active="request()->routeIs('dashboard.departments.workspace.*', 'dashboard.programs.workspace.*')" label="Master Data"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 7h18M5 7v13m14-13v13M3 20h18M9 11v5m6-5v5M3 7l9-4 9 4"/></svg></x-nav-link>
                <x-nav-link :href="route('dashboard.school-years.workspace.index')" :active="request()->routeIs('dashboard.school-years.workspace.*')" label="School Years"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 3v4m8-4v4M4 10h16M6 5h12a2 2 0 012 2v12a2 2 0 01-2 2H6a2 2 0 01-2-2V7a2 2 0 012-2z"/></svg></x-nav-link>
                @endif

                @if($hasStudentPortal)
                    <p class="sidebar-group">Student Portal</p>
                <x-nav-link :href="route('portal')" :active="request()->routeIs('portal')" label="Portal Home"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg></x-nav-link>
                <x-nav-link :href="route('portal.profile')" :active="request()->routeIs('portal.profile*')" label="My Profile"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg></x-nav-link>
                <x-nav-link :href="route('portal.evaluations')" :active="request()->routeIs('portal.evaluations') || request()->routeIs('portal.evaluation')" label="Evaluations"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5h6m-7 4h8m-9 4h5m-6 8h12a2 2 0 0 0 2-2V7.5L14.5 2H6a2 2 0 0 0-2 2v15a2 2 0 0 0 2 2z"/></svg></x-nav-link>
                @endif
            @elseif($hasStudentPortal)
                <p class="sidebar-group">Student Portal</p>
                <x-nav-link :href="route('portal')" :active="request()->routeIs('portal')" label="Portal Home"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg></x-nav-link>
                <x-nav-link :href="route('portal.profile')" :active="request()->routeIs('portal.profile*')" label="My Profile"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg></x-nav-link>
                <x-nav-link :href="route('portal.evaluations')" :active="request()->routeIs('portal.evaluations') || request()->routeIs('portal.evaluation')" label="Evaluations"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5h6m-7 4h8m-9 4h5m-6 8h12a2 2 0 0 0 2-2V7.5L14.5 2H6a2 2 0 0 0-2 2v15a2 2 0 0 0 2 2z"/></svg></x-nav-link>
            @else
                {{-- Approvers without an admin or student role, such as venue custodians --}}
                <p class="sidebar-group">Approvals</p>
                <x-nav-link :href="route('dashboard.workflow-tasks.index')" :active="request()->routeIs('dashboard.workflow-tasks*')" label="Workflow Tasks"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 6.75h11.25M9 12h11.25M9 17.25h11.25M4.5 6.75l1.5 1.5 2.25-3M4.5 12l1.5 1.5 2.25-3M4.5 17.25l1.5 1.5 2.25-3"/></svg></x-nav-link>
                @if(auth()->user()?->hasAnyRole(['Faculty', 'Chief Security']))
                <x-nav-link :href="route('dashboard.notifications')" :active="request()->routeIs('dashboard.notifications*')" label="Notifications"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1"/></svg></x-nav-link>
                @endif
            @endif
            @if($hasOfficerRosterAccess ?? false)
                <x-nav-link :href="route('dashboard.officer-roster-workspace.index')"
                            :active="request()->routeIs('dashboard.officer-roster-workspace.*')"
                            :label="auth()->user()->hasRole('Super Admin (OSA)') ? 'Officer Rosters' : 'My Organizations'">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 6h11M9 12h11M9 18h11M4 6h1M4 12h1M4 18h1"/>
                    </svg>
                </x-nav-link>
            @endif
        </nav>

        <div class="eaes-user-dock">
            <div>
                <p>{{ auth()->user()->name ?? 'User' }}</p>
                <p>{{ auth()->user()->email ?? '' }}</p>
            </div>
            <button type="button" class="dock-signout" aria-label="Sign Out" title="Sign Out"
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
                <button type="submit" class="btn btn-destructive">Sign Out</button>
            </form>
        </div>
    </dialog>

    {{-- â”€â”€â”€ Main Content â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ --}}
    <main id="main" tabindex="-1" class="main-content min-h-dvh pt-14 lg:pt-0">
        {{-- Flash Messages --}}
        @if(session('success'))
        <div class="toast toast-success" x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4000)" x-transition x-cloak role="alert">
            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span class="text-sm">{{ session('success') }}</span>
            <button @click="show = false" class="ml-auto" aria-label="Dismiss"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg></button>
        </div>
        @endif

        @if(session('error'))
        <div class="toast toast-error" x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 5000)" x-transition x-cloak role="alert">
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

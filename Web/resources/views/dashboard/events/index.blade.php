<x-layouts.app :title="'Events — Eventia'">
    @livewire('dashboard.events-workspace', [
        'workspace' => request('workspace', 'organized'),
        'status' => request('status', ''),
        'search' => request('q', ''),
        'perPage' => (int) request('per_page', 15),
        'modal' => request('modal', ''),
        'eventId' => request('event', ''),
        'schoolYear' => is_string(request('school_year')) ? request('school_year') : '',
    ])

    @if($user->hasRole('Super Admin (OSA)'))
    {{-- Proposal Review Details Modal --}}
    @endif

    {{-- Export Options Modal --}}
    <x-modal id="export-modal"
             title="Export event"
             size="sm"
             close-label="Close export modal">
        <x-slot:kicker><span id="export-modal-event-title">Event proposal</span></x-slot:kicker>
        <div class="export-option-grid">
            <section class="export-option-section" aria-labelledby="attendance-export-title">
                <h3 id="attendance-export-title" class="export-option-heading">Attendance</h3>
                <div class="export-option-actions">
                    <a id="export-modal-attendance-pdf" aria-label="Download Attendance report, PDF" class="export-option-card export-option-pdf" href="#">
                        <span class="export-option-icon" aria-hidden="true">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 3h7l5 5v13H7zM14 3v5h5"/></svg>
                        </span>
                        <span>
                            <span class="export-option-type">PDF</span>
                            <span class="export-option-label">Attendance report</span>
                        </span>
                    </a>
                    <a id="export-modal-attendance-excel" aria-label="Download Attendance report, Excel" class="export-option-card export-option-xlsx" href="#">
                        <span class="export-option-icon" aria-hidden="true">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 5h16v14H4zM4 10h16M9 5v14"/></svg>
                        </span>
                        <span>
                            <span class="export-option-type">Excel</span>
                            <span class="export-option-label">Attendance report</span>
                        </span>
                    </a>
                </div>
            </section>

            <section class="export-option-section" aria-labelledby="evaluation-export-title">
                <h3 id="evaluation-export-title" class="export-option-heading">Evaluation</h3>
                <div class="export-option-actions">
                    <a id="export-modal-evaluations-pdf" aria-label="Download Evaluation report, PDF" class="export-option-card export-option-pdf" href="#">
                        <span class="export-option-icon" aria-hidden="true">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 3h7l5 5v13H7zM14 3v5h5"/></svg>
                        </span>
                        <span>
                            <span class="export-option-type">PDF</span>
                            <span class="export-option-label">Evaluation report</span>
                        </span>
                    </a>
                    <a id="export-modal-evaluations-excel" aria-label="Download Evaluation report, Excel" class="export-option-card export-option-xlsx" href="#">
                        <span class="export-option-icon" aria-hidden="true">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 5h16v14H4zM4 10h16M9 5v14"/></svg>
                        </span>
                        <span>
                            <span class="export-option-type">Excel</span>
                            <span class="export-option-label">Evaluation report</span>
                        </span>
                    </a>
                </div>
            </section>
        </div>
        {{-- One dismiss action: the header close button. Each option is a download link, so no footer. --}}
    </x-modal>

    {{-- Real-Time Analytics Modal --}}
    <div x-data="analyticsModal" x-on:open-analytics.window="openModal($event.detail)">
        <x-modal id="analytics-modal"
                 title="Real-time event analytics"
                 size="lg"
                 close-label="Close analytics modal"
                 x-on:close="resetModal()">
            <x-slot:kicker><span x-text="eventTitle || 'Event analytics'"></span></x-slot:kicker>
            <x-slot:subtitle><span id="analytics-modal-description">Aggregated evaluation rates and participant demographics.</span></x-slot:subtitle>
                {{-- Loading State --}}
                <div x-show="loading" class="py-12 flex flex-col items-center justify-center gap-3">
                    <div class="w-8 h-8 rounded-full border-4 border-(--color-accent-light) border-t-(--color-accent) animate-spin"></div>
                    <p class="text-sm text-(--color-text-secondary)">Retrieving real-time analytics...</p>
                </div>

                {{-- Content State --}}
                <div x-show="!loading" class="space-y-4">
                    {{-- Grid 1: Attendance & Evaluations Summary --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        {{-- Attendance Card --}}
                        <div class="proposal-modal-section">
                            <h3 class="font-semibold text-sm text-(--color-text-primary) mb-3 flex items-center gap-2">
                                <svg class="w-4 h-4 text-(--color-accent)" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                                Attendance rate
                            </h3>
                            <div class="flex items-baseline gap-2 mb-1">
                                <span class="text-2xl font-bold text-(--color-text-primary)" x-text="(attendance.attendance_rate || 0) + '%'"></span>
                                <span class="text-xs text-(--color-text-tertiary)" x-text="'(' + (attendance.attended || 0) + ' / ' + (attendance.total_demographic || 0) + ' participants)'"></span>
                            </div>
                            <div class="w-full bg-(--color-surface-raised) h-2 rounded-full overflow-hidden">
                                <div class="bg-(--color-accent) h-full transition-all duration-500" :style="'width: ' + (attendance.attendance_rate || 0) + '%'"></div>
                            </div>
                        </div>

                        {{-- Evaluation Rating Card --}}
                        <div class="proposal-modal-section">
                            <h3 class="font-semibold text-sm text-(--color-text-primary) mb-3 flex items-center gap-2">
                                <svg class="w-4 h-4 text-amber-500" fill="currentColor" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                                Evaluation Rating
                            </h3>
                            <div class="flex items-baseline gap-2">
                                <span class="text-2xl font-bold text-(--color-text-primary)" x-text="(evaluations.average_rating || '—')"></span>
                                <span class="text-xs text-(--color-text-tertiary)">/ 5.00 average</span>
                            </div>
                            <p class="text-xs text-(--color-text-tertiary) mt-1" x-text="'Total evaluations: ' + (evaluations.total_submitted || 0) + (evaluations.results_withheld_reason ? '. ' + evaluations.results_withheld_reason : '')"></p>
                        </div>
                    </div>

                    {{-- Scope Rollups --}}
                    <div class="proposal-modal-section">
                        <h3 class="font-semibold text-sm text-(--color-text-primary) mb-3 flex items-center gap-2">
                            <svg class="w-4 h-4 text-(--color-accent)" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8.25 6.75h7.5M8.25 12h7.5m-7.5 5.25h4.5M4.5 5.25A2.25 2.25 0 016.75 3h10.5a2.25 2.25 0 012.25 2.25v13.5A2.25 2.25 0 0117.25 21H6.75a2.25 2.25 0 01-2.25-2.25V5.25z"/></svg>
                            Participating organization rollup
                        </h3>
                        <div class="space-y-2">
                            <template x-for="scope in scopeRollups" :key="scope.id">
                                <div class="rounded-lg border border-(--color-border) bg-(--color-surface-raised) px-3 py-2">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <p class="text-sm font-semibold text-(--color-text-primary) truncate" x-text="scope.name"></p>
                                            <p class="text-xs text-(--color-text-tertiary)" x-text="scope.participant_type + ' · ' + scope.capture_mode + ' · ' + scope.ppa_status"></p>
                                        </div>
                                        <div class="text-right text-xs">
                                            <p class="font-semibold text-(--color-text-primary)" x-text="scope.attendance_rate + '%'"></p>
                                            <p class="text-(--color-text-tertiary)" x-text="scope.attended + ' / ' + scope.registered"></p>
                                        </div>
                                    </div>
                                </div>
                            </template>
                            <div x-show="scopeRollups.length === 0" class="text-xs text-(--color-text-tertiary) italic">
                                No approved participating organizations are available for rollup yet.
                            </div>
                        </div>
                    </div>

                    {{-- Section 3: Demographic Aggregations --}}
                    <div class="proposal-modal-section">
                        <h3 class="font-semibold text-sm text-(--color-text-primary) mb-3 flex items-center gap-2">
                            <svg class="w-4 h-4 text-(--color-accent)" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                            Participant Demographic Breakdown
                        </h3>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="demo in demographics" :key="demo.program_code">
                                <div class="px-3 py-1.5 rounded-lg border border-(--color-border) bg-(--color-surface-raised) flex items-center gap-2 text-xs">
                                    <span class="font-bold text-(--color-accent)" x-text="demo.program_code || 'N/A'"></span>
                                    <span class="w-px h-3 bg-white/20"></span>
                                    <span class="text-(--color-text-secondary)" x-text="demo.count + ' student(s)'"></span>
                                </div>
                            </template>
                            <div x-show="demographics.length === 0" class="text-xs text-(--color-text-tertiary) italic">
                                No demographic details available yet.
                            </div>
                        </div>
                    </div>
                </div>
            <x-slot:footerStart>
                <p class="proposal-required-note">Real-time attendance & feedback metrics</p>
            </x-slot:footerStart>
            <x-slot:footer>
                <button type="button" data-modal-close class="btn btn-secondary">Close</button>
            </x-slot:footer>
        </x-modal>
    </div>

    <script>
        window.initEventsDashboard = () => {
            const modal = document.getElementById('export-modal');
            if (!modal) return;

            const title = document.getElementById('export-modal-event-title');
            const firstLink = document.getElementById('export-modal-attendance-pdf');
            const linkTargets = {
                attendancePdf: firstLink,
                attendanceExcel: document.getElementById('export-modal-attendance-excel'),
                evaluationsPdf: document.getElementById('export-modal-evaluations-pdf'),
                evaluationsExcel: document.getElementById('export-modal-evaluations-excel'),
            };

            document.querySelectorAll('[data-export-trigger]').forEach((button) => {
                if (button.dataset.exportBound === 'true') {
                    return;
                }

                button.dataset.exportBound = 'true';
                button.addEventListener('click', () => {
                    const data = button.dataset;
                    title.textContent = data.exportTitle || 'Event proposal';
                    linkTargets.attendancePdf.href = data.attendancePdf || '#';
                    linkTargets.attendanceExcel.href = data.attendanceExcel || '#';
                    linkTargets.evaluationsPdf.href = data.evaluationsPdf || '#';
                    linkTargets.evaluationsExcel.href = data.evaluationsExcel || '#';

                    window.dispatchEvent(new CustomEvent('open-modal', { detail: { id: modal.id } }));
                    firstLink?.focus();
                });
            });
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', window.initEventsDashboard);
        } else {
            window.initEventsDashboard();
        }

        if (window.__eventsDashboardNavigateBound !== true) {
            window.__eventsDashboardNavigateBound = true;
            document.addEventListener('livewire:navigated', () => window.initEventsDashboard?.());
        }

        const bindEventsWorkspaceMorphHook = () => {
            if (window.__eventsWorkspaceMorphBound === true || !window.Livewire?.hook) {
                return;
            }

            window.__eventsWorkspaceMorphBound = true;
            window.Livewire.hook('morphed', ({ component }) => {
                if (component.name === 'dashboard.events-workspace') {
                    requestAnimationFrame(() => window.initEventsDashboard?.());
                }
            });
        };

        document.addEventListener('livewire:initialized', bindEventsWorkspaceMorphHook);
        bindEventsWorkspaceMorphHook();

        document.addEventListener('alpine:init', () => {
            Alpine.data('analyticsModal', () => ({
                loading: false,
                eventId: null,
                eventTitle: '',
                attendance: { total_demographic: 0, attended: 0, attendance_rate: 0 },
                evaluations: { total_submitted: 0, average_rating: 0 },
                demographics: [],
                scopeRollups: [],

                async openModal(detail) {
                    this.eventId = detail.id;
                    this.eventTitle = detail.title;
                    this.loading = true;
                    
                    window.dispatchEvent(new CustomEvent('open-modal', { detail: { id: 'analytics-modal' } }));

                    try {
                        const response = await fetch(`/dashboard/events/${this.eventId}/analytics/data`);
                        if (!response.ok) throw new Error('Failed to retrieve analytics');
                        const data = await response.json();
                        
                        this.attendance = data.attendance;
                        this.evaluations = data.evaluations;
                        this.demographics = data.demographics || [];
                        this.scopeRollups = data.attendance?.participant_scopes || [];
                    } catch (e) {
                        console.error(e);
                        window.eventiaConfirm({ title: 'Analytics did not load', message: 'Could not retrieve real-time analytics data. Please try again.', action: 'Close', cancel: '' });
                        window.dispatchEvent(new CustomEvent('close-modal', { detail: { id: 'analytics-modal' } }));
                    } finally {
                        this.loading = false;
                    }
                },

                resetModal() {
                    this.eventId = null;
                    this.eventTitle = '';
                },

                getPercentage(value, total) {
                    if (!total || total <= 0) return 0;
                    return Math.round((value / total) * 100);
                }
            }));
        });
    </script>

</x-layouts.app>

<x-layouts.app :title="($event->title ?: 'Draft proposal') . ' - Eventia'">
    @php
        $packet = $event->canonicalPpaPacket;
        $specificObjectivesText = is_array($packet?->specific_objectives)
            ? implode("\n", $packet->specific_objectives)
            : ($packet?->specific_objectives ?? '');
        $majorActivitiesText = is_array($packet?->major_activities)
            ? implode("\n", $packet->major_activities)
            : ($packet?->major_activities ?? '');
        $currentLocationType = $event->location_type ?: 'on-campus';
    @endphp

    <div class="space-y-6 pb-16" x-data="ppaPacketWorkspace({
        eventId: @js($event->id),
        saveUrl: @js(route('dashboard.proposal-drafts.save', $event)),
        initialLocationType: @js($currentLocationType),
        initialScore: @js($readiness['score']),
        initialMissingCount: @js($readiness['missing_count']),
        initialIssues: @js($readiness['issues']),
        initialGroupedIssues: @js($readiness['grouped_issues']),
        initialBudgetBreakdown: @js($packet?->budget_breakdown ?? []),
        initialBudgetCost: @js($packet?->budget_cost),
        initialStartDate: @js($event->start_date?->toDateString() ?? ''),
        initialEndDate: @js($event->end_date?->toDateString() ?? ''),
        initialEventDays: @js($eventDays),
        initialProgramActivities: @js($packet?->program_activities ?? []),
    })">
        <p class="sr-only" role="alert" aria-live="assertive" x-text="focusedIssue"></p>
        <header class="page-header packet-header">
            <div>
                <h1>{{ $event->title ?: 'Untitled Proposal Draft' }}</h1>
                <p>Proposal draft{{ $event->title ? '' : ', unsaved' }} for SY {{ $event->schoolYear?->label ?? 'Active' }}. You can exit at any time; your draft remains available from Events.</p>
            </div>
            <div class="page-header-actions">
                <button type="button" @click="flushPendingBefore('{{ route('dashboard.events.proposal-preview', $event) }}')" class="btn btn-secondary">Proposal preview</button>
                <button type="button" @click="flushPendingBefore('{{ route('dashboard.events.permit-preview', $event) }}')" class="btn btn-secondary">Permit preview</button>
                <a href="{{ route('dashboard.events') }}" class="btn btn-ghost">Exit draft</a>
            </div>
        </header>

        <div class="packet-status">
            <p>Proposal <strong x-text="missingCount ? 'Needs attention' : 'Ready'">{{ $readiness['missing_count'] ? 'Needs attention' : 'Ready' }}</strong></p>
            <p><strong x-text="score + '%'">{{ $readiness['score'] }}%</strong> complete, <span x-text="missingCount + (missingCount === 1 ? ' item missing' : ' items missing')">{{ $readiness['missing_count'] }} {{ Str::plural('item', $readiness['missing_count']) }} missing</span></p>
            <div class="packet-meter" role="progressbar" aria-label="Packet completion" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="score"><span style="width: {{ $readiness['score'] }}%" :style="`width: ${score}%`"></span></div>
            <p role="status" aria-live="polite" :class="{ 'is-failed': saveFailed }"><span x-text="status">Saved just now</span>
                <button x-show="saveFailed" x-cloak @click="retrySave()" type="button" class="text-link">Retry</button></p>
        </div>

        

        <!-- ─── Main Two-Column Document Layout ───────────────── -->
        <div class="packet-layout">
        <nav class="packet-nav" aria-label="Packet sections" x-data="{ open: false }" :class="{ 'is-open': open }" @click.outside="open = false">
            <button type="button" class="packet-nav-toggle" @click="open = !open" :aria-expanded="open.toString()"><span>Section <span x-text="activeSection">1</span> of 6</span><strong x-text="['Basics', 'Schedule & venue', 'Program & beneficiaries', 'Budget', 'Evaluation & files', 'Review & submit'][activeSection - 1]">Basics</strong></button>
            <ol class="route" role="tablist" aria-label="Packet sections">
                <li role="presentation" :class="{ 'is-current': activeSection === 1, 'is-done': (groupedIssues.basics || []).length === 0 }">
                    <button type="button" role="tab" :aria-selected="activeSection === 1" @click="setSection(1); open = false"><strong>Basics</strong>
                        <span x-text="(groupedIssues.basics || []).length ? (groupedIssues.basics || []).length + ' missing' : 'Complete'">{{ count($readiness['grouped_issues']['basics'] ?? []) ? count($readiness['grouped_issues']['basics']).' missing' : 'Complete' }}</span></button>
                </li>
                <li role="presentation" :class="{ 'is-current': activeSection === 2, 'is-done': (groupedIssues.schedule_and_venue || []).length === 0 }">
                    <button type="button" role="tab" :aria-selected="activeSection === 2" @click="setSection(2); open = false"><strong>Schedule &amp; venue</strong>
                        <span x-text="(groupedIssues.schedule_and_venue || []).length ? (groupedIssues.schedule_and_venue || []).length + ' missing' : 'Complete'">{{ count($readiness['grouped_issues']['schedule_and_venue'] ?? []) ? count($readiness['grouped_issues']['schedule_and_venue']).' missing' : 'Complete' }}</span></button>
                </li>
                <li role="presentation" :class="{ 'is-current': activeSection === 3, 'is-done': (groupedIssues.program_and_beneficiaries || []).length === 0 }">
                    <button type="button" role="tab" :aria-selected="activeSection === 3" @click="setSection(3); open = false"><strong>Program &amp; beneficiaries</strong>
                        <span x-text="(groupedIssues.program_and_beneficiaries || []).length ? (groupedIssues.program_and_beneficiaries || []).length + ' missing' : 'Complete'">{{ count($readiness['grouped_issues']['program_and_beneficiaries'] ?? []) ? count($readiness['grouped_issues']['program_and_beneficiaries']).' missing' : 'Complete' }}</span></button>
                </li>
                <li role="presentation" :class="{ 'is-current': activeSection === 4, 'is-done': (groupedIssues.budget || []).length === 0 }">
                    <button type="button" role="tab" :aria-selected="activeSection === 4" @click="setSection(4); open = false"><strong>Budget</strong>
                        <span x-text="(groupedIssues.budget || []).length ? (groupedIssues.budget || []).length + ' missing' : 'Complete'">{{ count($readiness['grouped_issues']['budget'] ?? []) ? count($readiness['grouped_issues']['budget']).' missing' : 'Complete' }}</span></button>
                </li>
                <li role="presentation" :class="{ 'is-current': activeSection === 5, 'is-done': (groupedIssues.evaluation_and_supporting_files || []).length === 0 }">
                    <button type="button" role="tab" :aria-selected="activeSection === 5" @click="setSection(5); open = false"><strong>Evaluation &amp; files</strong>
                        <span x-text="(groupedIssues.evaluation_and_supporting_files || []).length ? (groupedIssues.evaluation_and_supporting_files || []).length + ' missing' : 'Complete'">{{ count($readiness['grouped_issues']['evaluation_and_supporting_files'] ?? []) ? count($readiness['grouped_issues']['evaluation_and_supporting_files']).' missing' : 'Complete' }}</span></button>
                </li>
                <li role="presentation" :class="{ 'is-current': activeSection === 6 }">
                    <button type="button" role="tab" :aria-selected="activeSection === 6" @click="setSection(6); open = false"><strong>Review &amp; submit</strong>
                        <span x-text="missingCount ? missingCount + ' to resolve' : 'Ready'">{{ $readiness['missing_count'] ? $readiness['missing_count'].' to resolve' : 'Ready' }}</span></button>
                </li>
            </ol>
        </nav>
            <!-- ── Central Document Editor ── -->
            <article class="card p-6 sm:p-8 space-y-8" aria-labelledby="section-heading">

                <!-- ════════ SECTION 1: BASICS ════════ -->
                <section x-show="activeSection === 1" class="space-y-6" aria-labelledby="basics-heading">
                    <div>
                        <h2 id="basics-heading" class="text-xl font-bold text-(--color-text-primary)">Basics</h2>
                        <p class="mt-1 text-sm text-(--color-text-secondary)">Identify the activity, proponent, PPA category, and implementing offices.</p>
                    </div>

                    <!-- Read-Only Prefilled Governance Context -->
                    <div class="rounded-lg border border-(--color-border) bg-(--color-surface-raised) p-4 text-xs sm:text-sm text-(--color-text-secondary) space-y-2">
                        <div class="flex items-center justify-between border-b border-(--color-border) pb-2">
                            <span class="font-semibold text-(--color-text-primary) text-[11px] ">Governance context (prefilled &amp; read-only)</span>
                            <span class="badge badge-neutral text-[10px]">Verified authority</span>
                        </div>
                        <div class="grid sm:grid-cols-2 gap-3 pt-1">
                            <div><strong class="text-(--color-text-primary)">Organizer:</strong> {{ $event->organization_name_snapshot }}</div>
                            <div><strong class="text-(--color-text-primary)">Proponent:</strong> {{ $packet?->proponent_name ?? $event->proponent_name_snapshot ?? auth()->user()->name }}</div>
                            @if($event->usesRosterProponent())
                                <div><strong class="text-(--color-text-primary)">Proponent email:</strong> {{ $packet?->proponent_email ?: 'N/A' }}</div>
                            @endif
                            <div><strong class="text-(--color-text-primary)">Prepared by:</strong> {{ $packet?->preparedBy?->name ?? auth()->user()->name }}</div>
                            <div><strong class="text-(--color-text-primary)">College / Dept:</strong> {{ $event->college_name_snapshot }} {{ $event->department_name_snapshot ? '• '.$event->department_name_snapshot : '' }}</div>
                        </div>
                    </div>

                    <!-- Editable Fields -->
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label for="draft-title" class="form-label">
                                PPA title <span class="text-red-500">*</span>
                            </label>
                            <input id="draft-title" name="title" type="text" class="form-input" value="{{ $event->title }}"
                                placeholder="e.g. 2026 Leadership Development Summit"
                                @input="queueSave('title', $event.target.value)" @change="queueSave('title', $event.target.value)">
                            <p class="text-xs text-(--color-text-tertiary) mt-1">Official event or activity title as stated in university communications.</p>
                        </div>

                        <div>
                            <label for="draft-category" class="form-label">
                                PPA category <span class="text-red-500">*</span>
                            </label>
                            <select id="draft-category" name="proposal_category" class="form-input form-select"
                                @change="queueSave('proposal_category', $event.target.value)">
                                <option value="">Select category</option>
                                @foreach(['program' => 'Program', 'project' => 'Project', 'activity' => 'Activity'] as $value => $label)
                                    <option value="{{ $value }}" @selected($event->proposal_category === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="draft-proponent-position" class="form-label">
                                Proponent position <span class="text-red-500">*</span>
                            </label>
                            <input id="draft-proponent-position" name="proponent_position" type="text" class="form-input"
                                value="{{ $packet?->proponent_position }}" placeholder="e.g. Secretary / Project Head"
                                @readonly($event->usesRosterProponent())
                                @unless($event->usesRosterProponent())
                                    @input="queueSave('canonical_packet', { proponent_position: $event.target.value })"
                                    @change="queueSave('canonical_packet', { proponent_position: $event.target.value })"
                                @endunless>
                        </div>

                        <div>
                            <label for="draft-proponent-contact" class="form-label">
                                Proponent contact number <span class="text-red-500">*</span>
                            </label>
                            <input id="draft-proponent-contact" name="proponent_contact_number" type="text" class="form-input"
                                value="{{ $packet?->proponent_contact_number }}" placeholder="e.g. 0917-123-4567"
                                @input="queueSave('canonical_packet', { proponent_contact_number: $event.target.value })"
                                @change="queueSave('canonical_packet', { proponent_contact_number: $event.target.value })">
                        </div>

                        <div>
                            <label for="draft-implementing-office" class="form-label">
                                Implementing office <span class="text-red-500">*</span>
                            </label>
                            <input id="draft-implementing-office" name="implementing_office" type="text" class="form-input"
                                value="{{ $packet?->implementing_office }}" placeholder="e.g. Committee on Student Affairs"
                                @input="queueSave('canonical_packet', { implementing_office: $event.target.value })"
                                @change="queueSave('canonical_packet', { implementing_office: $event.target.value })">
                        </div>

                        <div class="sm:col-span-2">
                            <label for="draft-collaborating-office" class="form-label">Collaborating office (optional)</label>
                            <input id="draft-collaborating-office" name="collaborating_office" type="text" class="form-input"
                                value="{{ $packet?->collaborating_office }}" placeholder="e.g. Department of Information Systems"
                                @input="queueSave('canonical_packet', { collaborating_office: $event.target.value })"
                                @change="queueSave('canonical_packet', { collaborating_office: $event.target.value })">
                        </div>
                    </div>
                </section>

                <!-- ════════ SECTION 2: SCHEDULE AND VENUE ════════ -->
                <section x-show="activeSection === 2" class="space-y-6" aria-labelledby="schedule-heading">
                    <div>
                        <h2 id="schedule-heading" class="text-xl font-bold text-(--color-text-primary)">Schedule and venue</h2>
                        <p class="mt-1 text-sm text-(--color-text-secondary)">Set when and where the activity will happen. Venue requirements adapt automatically to location type.</p>
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="draft-start-date" class="form-label">
                                Activity start date <span class="text-red-500">*</span>
                            </label>
                            <input id="draft-start-date" name="start_date" type="date" class="form-input"
                                value="{{ $event->start_date?->toDateString() }}"
                                @change="updateScheduleDate('start_date', $event.target.value)">
                        </div>

                        <div>
                            <label for="draft-end-date" class="form-label">
                                Activity end date <span class="text-red-500">*</span>
                            </label>
                            <input id="draft-end-date" name="end_date" type="date" class="form-input"
                                value="{{ $event->end_date?->toDateString() }}"
                                @change="updateScheduleDate('end_date', $event.target.value)">
                        </div>

                        <div id="draft-event-schedule" tabindex="-1" class="space-y-4 sm:col-span-2" @input="saveEventDays()">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="form-label mb-0">Daily schedule</h3>
                                <button type="button" class="btn btn-secondary text-xs" x-cloak
                                    x-show="hasScheduleRange && eventDays.length > 1" @click="copyFirstDaySchedule()">
                                    Copy first day’s schedule to all days
                                </button>
                            </div>
                            <p class="text-sm text-(--color-text-secondary)" x-show="!hasScheduleRange">Enter a start and end date to set the daily schedule.</p>
                            <template x-if="hasScheduleRange">
                                <div class="space-y-4">
                                    <template x-for="day in eventDays" :key="day.date">
                                        <fieldset class="space-y-3 border-t border-(--color-border) pt-3">
                                            <legend class="px-1 text-sm font-semibold" x-text="day.date"></legend>
                                            <div class="grid gap-3 sm:grid-cols-2">
                                                <label><span class="form-label">Day start</span><input type="time" class="form-input" x-model="day.start_time"></label>
                                                <label><span class="form-label">Day end</span><input type="time" class="form-input" x-model="day.end_time"></label>
                                            </div>
                                            <template x-for="(session, index) in day.sessions" :key="index">
                                                <fieldset class="space-y-2">
                                                    <legend class="text-sm font-medium" x-text="'Session ' + (index + 1)"></legend>
                                                    <div class="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                                        <label><span class="form-label">Name (optional)</span><input type="text" maxlength="80" class="form-input" x-model="session.name"></label>
                                                        <label><span class="form-label">Session start</span><input type="time" class="form-input" x-model="session.start_time"></label>
                                                        <label><span class="form-label">Session end</span><input type="time" class="form-input" x-model="session.end_time"></label>
                                                        <button type="button" class="btn btn-ghost text-xs" x-show="day.sessions.length > 1"
                                                            :aria-label="'Remove session ' + (index + 1)" @click="removeEventSession(day, index)">Remove</button>
                                                    </div>
                                                </fieldset>
                                            </template>
                                            <button type="button" class="btn btn-secondary text-xs" @click="addEventSession(day)">Add session</button>
                                        </fieldset>
                                    </template>
                                </div>
                            </template>
                        </div>

                        <div class="sm:col-span-2">
                            <label for="draft-location-type" class="form-label">
                                Where will this activity happen? <span class="text-red-500">*</span>
                            </label>
                            <select id="draft-location-type" name="location_type" class="form-input form-select"
                                x-model="locationType"
                                @change="queueSave('location_type', $event.target.value)">
                                <option value="on-campus">On-campus (University venue catalog)</option>
                                <option value="off-campus">Off-campus (External venue with confirmation)</option>
                                <option value="online">Online (Virtual platform / webinar)</option>
                            </select>
                        </div>
                    </div>

                    <!-- On-Campus Branch -->
                    <div x-show="locationType === 'on-campus'" class="space-y-4 rounded-lg border border-(--color-border) p-5 bg-(--color-surface-raised)">
                        <h3 class="text-sm font-semibold text-(--color-text-primary)">On-campus venue</h3>
                        <p class="text-xs text-(--color-text-secondary)">Select an active venue from the university catalog or provide campus location details.</p>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label for="draft-venue-id" class="form-label">Catalog venue</label>
                                <select id="draft-venue-id" name="venue_id" class="form-input form-select"
                                    @change="queueSave('venue_id', $event.target.value)">
                                    <option value="">Select a campus venue</option>
                                    @foreach($venues as $venue)
                                        <option value="{{ $venue->id }}" @selected($event->venue_id === $venue->id)>
                                            {{ $venue->displayName() }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="sm:col-span-2">
                                <label for="draft-location-details" class="form-label">Campus specific room / hall notes</label>
                                <input id="draft-location-details" name="location_details" type="text" class="form-input"
                                    value="{{ $event->location_details }}" placeholder="e.g. Room 204, IT Building"
                                    @input="queueSave('location_details', $event.target.value)" @change="queueSave('location_details', $event.target.value)">
                            </div>
                        </div>
                    </div>

                    <!-- Off-Campus Branch -->
                    <div x-show="locationType === 'off-campus'" class="space-y-4 rounded-lg border border-amber-800/40 p-5 bg-amber-950/10">
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-semibold text-amber-300">External venue confirmation requirements</h3>
                            <span class="badge badge-warning text-[10px]">Off-campus required</span>
                        </div>
                        <p class="text-xs text-(--color-text-secondary)">
                            Off-campus proposals require confirming office records, date, and private confirmation evidence.
                        </p>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label for="draft-location-details" class="form-label">
                                    Off-campus venue name and complete address <span class="text-red-500">*</span>
                                </label>
                                <input id="draft-location-details" name="location_details" type="text" class="form-input"
                                    value="{{ $event->location_details }}" placeholder="e.g. Southpoint Convention Center, Kabacan, Cotabato"
                                    @input="queueSave('location_details', $event.target.value)" @change="queueSave('location_details', $event.target.value)">
                            </div>

                            <div>
                                <label for="draft-confirmation-office" class="form-label">
                                    Confirming external office / authority <span class="text-red-500">*</span>
                                </label>
                                <input id="draft-confirmation-office" name="venue_confirmation_office" type="text" class="form-input"
                                    value="{{ $event->venue_confirmation_office }}" placeholder="e.g. Municipal Tourism Office"
                                    @input="queueSave('venue_confirmation_office', $event.target.value)" @change="queueSave('venue_confirmation_office', $event.target.value)">
                            </div>

                            <div>
                                <label for="draft-confirmation-date" class="form-label">
                                    Confirmation date <span class="text-red-500">*</span>
                                </label>
                                <input id="draft-confirmation-date" name="venue_confirmation_date" type="date" class="form-input"
                                    value="{{ $event->venue_confirmation_date?->toDateString() }}"
                                    @input="queueSave('venue_confirmation_date', $event.target.value)" @change="queueSave('venue_confirmation_date', $event.target.value)">
                            </div>

                            <div class="sm:col-span-2">
                                <label for="draft-confirmation-reference" class="form-label">Confirmation reference number (optional)</label>
                                <input id="draft-confirmation-reference" name="venue_confirmation_reference_number" type="text" class="form-input"
                                    value="{{ $event->venue_confirmation_reference_number }}" placeholder="e.g. MTO-2026-CONF-044"
                                    @input="queueSave('venue_confirmation_reference_number', $event.target.value)" @change="queueSave('venue_confirmation_reference_number', $event.target.value)">
                            </div>

                            <div class="sm:col-span-2 space-y-2">
                                <label for="draft-venue-evidence" class="form-label">
                                    Private venue confirmation evidence <span class="text-red-500">*</span>
                                </label>
                                @if($event->venue_confirmation_document_path)
                                    <div class="flex items-center justify-between p-3 rounded-lg border border-(--color-border) bg-(--color-surface-raised) text-xs">
                                        <div class="flex items-center gap-2">
                                            <span class="text-(--color-success)">✓ Attached:</span>
                                            <span class="font-medium text-(--color-text-primary)">{{ $event->venue_confirmation_document_original_name ?: 'Venue evidence' }}</span>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <a href="{{ route('dashboard.events.venue-evidence', $event) }}" target="_blank" class="text-(--color-accent) hover:underline">Download</a>
                                            <button type="button" @click="removeFile('clear_venue_confirmation_document')" class="text-red-400 hover:underline">Remove</button>
                                        </div>
                                    </div>
                                @endif
                                <input id="draft-venue-evidence" type="file" class="form-input"
                                    accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
                                    @change="uploadFile($event.target, 'venue_confirmation_document')">
                                <p class="text-xs text-(--color-text-tertiary)">Accepted: PDF, DOC, DOCX, JPG, JPEG, PNG up to 10 MB. Evidence remains private to university approvers.</p>
                            </div>
                        </div>
                    </div>

                    <!-- Online Branch -->
                    <div x-show="locationType === 'online'" class="space-y-4 rounded-lg border border-(--color-border) p-5 bg-(--color-surface-raised)">
                        <h3 class="text-sm font-semibold text-(--color-text-primary)">Online location</h3>
                        <p class="text-xs text-(--color-text-secondary)">Provide platform and meeting connection details for virtual activities.</p>

                        <div>
                            <label for="draft-location-details" class="form-label">
                                Platform or meeting link <span class="text-red-500">*</span>
                            </label>
                            <input id="draft-location-details" name="location_details" type="text" class="form-input"
                                value="{{ $event->location_details }}" placeholder="e.g. Zoom (Meeting ID: 123 456 7890) / Google Meet"
                                @input="queueSave('location_details', $event.target.value)" @change="queueSave('location_details', $event.target.value)">
                        </div>
                    </div>
                </section>

                <!-- ════════ SECTION 3: PROGRAM AND BENEFICIARIES ════════ -->
                <section x-show="activeSection === 3" class="space-y-6" aria-labelledby="program-heading">
                    <div>
                        <h2 id="program-heading" class="text-xl font-bold text-(--color-text-primary)">Program and beneficiaries</h2>
                        <p class="mt-1 text-sm text-(--color-text-secondary)">Describe the rationale, objectives, methodology, program flow, and intended beneficiaries.</p>
                    </div>

                    <div class="space-y-5">
                        <div>
                            <label for="draft-rationale" class="form-label">
                                Rationale / Significance <span class="text-red-500">*</span>
                            </label>
                            <textarea id="draft-rationale" rows="3" class="form-input"
                                placeholder="Why is this activity being conducted?"
                                @input="queueSave('canonical_packet', { rationale: $event.target.value })"
                                @change="queueSave('canonical_packet', { rationale: $event.target.value })">{{ $packet?->rationale }}</textarea>
                        </div>

                        <div>
                            <label for="draft-general-objective" class="form-label">
                                General objective <span class="text-red-500">*</span>
                            </label>
                            <textarea id="draft-general-objective" rows="2" class="form-input"
                                placeholder="Primary overall objective of the program"
                                @input="queueSave('canonical_packet', { general_objective: $event.target.value })"
                                @change="queueSave('canonical_packet', { general_objective: $event.target.value })">{{ $packet?->general_objective }}</textarea>
                        </div>

                        <div>
                            <label for="draft-specific-objectives" class="form-label">
                                Specific objectives <span class="text-red-500">*</span>
                            </label>
                            <textarea id="draft-specific-objectives" rows="3" class="form-input"
                                placeholder="Enter one specific objective per line"
                                @input="queueSave('canonical_packet', { specific_objectives: $event.target.value })"
                                @change="queueSave('canonical_packet', { specific_objectives: $event.target.value })">{{ $specificObjectivesText }}</textarea>
                            <p class="text-xs text-(--color-text-tertiary) mt-1">Separate each objective on a new line.</p>
                        </div>

                        <div>
                            <label for="draft-methodology" class="form-label">
                                Methodology / Mechanics and guidelines <span class="text-red-500">*</span>
                            </label>
                            <textarea id="draft-methodology" rows="3" class="form-input"
                                placeholder="How will the activity be carried out?"
                                @input="queueSave('canonical_packet', { methodology: $event.target.value })"
                                @change="queueSave('canonical_packet', { methodology: $event.target.value })">{{ $packet?->methodology }}</textarea>
                        </div>

                        <!-- Activities (Adaptive: Program activities table if 'activity', Major activities list otherwise) -->
                        <div id="draft-activities" tabindex="-1">
                            @if($event->proposal_category === 'activity')
                                <div class="space-y-3">
                                    <div class="flex items-center justify-between">
                                        <label class="form-label mb-0">Program of activities <span class="text-red-500">*</span></label>
                                        <button type="button" @click="addActivityRow()" class="btn btn-secondary text-xs py-1 px-2.5">+ Add time slot</button>
                                    </div>
                                    <div class="table-responsive border border-(--color-border) rounded-lg">
                                        <table class="data-table text-xs">
                                            <thead>
                                                <tr>
                                                    <th>Time</th>
                                                    <th>Activity / Topic</th>
                                                    <th>Person in charge</th>
                                                    <th class="w-12 text-center">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <template x-for="(row, index) in programActivities" :key="index">
                                                    <tr>
                                                        <td>
                                                            <input type="text" x-model="row.time" @input="saveProgramActivities()" class="form-input py-1 text-xs" placeholder="08:00 AM">
                                                        </td>
                                                        <td>
                                                            <input type="text" x-model="row.activity" @input="saveProgramActivities()" class="form-input py-1 text-xs" placeholder="Opening Ceremony">
                                                        </td>
                                                        <td>
                                                            <input type="text" x-model="row.person_in_charge" @input="saveProgramActivities()" class="form-input py-1 text-xs" placeholder="Program Head">
                                                        </td>
                                                        <td class="text-center">
                                                            <button type="button" @click="removeActivityRow(index)" class="text-red-400 hover:text-red-300 font-bold">×</button>
                                                        </td>
                                                    </tr>
                                                </template>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @else
                                <div>
                                    <label class="form-label">Major activities <span class="text-red-500">*</span></label>
                                    <textarea rows="3" class="form-input"
                                        placeholder="Enter major activity milestones (one per line)"
                                        @input="queueSave('canonical_packet', { major_activities: $event.target.value })"
                                        @change="queueSave('canonical_packet', { major_activities: $event.target.value })">{{ $majorActivitiesText }}</textarea>
                                    <p class="text-xs text-(--color-text-tertiary) mt-1">One major activity milestone per line.</p>
                                </div>
                            @endif
                        </div>

                        <div>
                            <label for="draft-expected-output" class="form-label">
                                Expected output <span class="text-red-500">*</span>
                            </label>
                            <textarea id="draft-expected-output" rows="2" class="form-input"
                                placeholder="Tangible outcomes and outputs"
                                @input="queueSave('canonical_packet', { expected_output: $event.target.value })"
                                @change="queueSave('canonical_packet', { expected_output: $event.target.value })">{{ $packet?->expected_output }}</textarea>
                        </div>

                        <div class="grid gap-5 sm:grid-cols-2">
                            <div>
                                <label for="draft-beneficiaries" class="form-label">
                                    Target beneficiaries / participants <span class="text-red-500">*</span>
                                </label>
                                <input id="draft-beneficiaries" type="text" class="form-input"
                                    value="{{ $packet?->beneficiaries }}" placeholder="e.g. All BS Information Systems students"
                                    @input="queueSave('canonical_packet', { beneficiaries: $event.target.value })"
                                    @change="queueSave('canonical_packet', { beneficiaries: $event.target.value })">
                            </div>

                            <div>
                                <label for="draft-delegate-count" class="form-label">Estimated delegate / participant count</label>
                                <input id="draft-delegate-count" type="number" min="0" class="form-input"
                                    value="{{ $packet?->delegate_count }}" placeholder="e.g. 150"
                                    @input="queueSave('canonical_packet', { delegate_count: $event.target.value })"
                                    @change="queueSave('canonical_packet', { delegate_count: $event.target.value })">
                            </div>
                        </div>
                    </div>
                </section>

                <!-- ════════ SECTION 4: BUDGET ════════ -->
                <section x-show="activeSection === 4" class="space-y-6" aria-labelledby="budget-heading">
                    <div>
                        <h2 id="budget-heading" class="text-xl font-bold text-(--color-text-primary)">Budget</h2>
                        <p class="mt-1 text-sm text-(--color-text-secondary)">Record funding sources and an itemized expense plan.</p>
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="draft-source-of-fund" class="form-label">
                                Source of fund <span class="text-red-500">*</span>
                            </label>
                            <input id="draft-source-of-fund" type="text" class="form-input"
                                value="{{ $packet?->source_of_fund }}" placeholder="e.g. Organization Funds / Registration Fee"
                                @input="queueSave('canonical_packet', { source_of_fund: $event.target.value })"
                                @change="queueSave('canonical_packet', { source_of_fund: $event.target.value })">
                        </div>

                        <div>
                            <label for="draft-budget-cost" class="form-label">
                                Total estimated budget cost (PHP) <span class="text-red-500">*</span>
                            </label>
                            <input id="draft-budget-cost" type="number" step="0.01" min="0" class="form-input"
                                value="{{ $packet?->budget_cost }}" placeholder="0.00" x-model="budgetCost"
                                aria-describedby="draft-budget-item-total"
                                @input="queueSave('canonical_packet', { budget_cost: $event.target.value })"
                                @change="queueSave('canonical_packet', { budget_cost: $event.target.value })">
                            <div id="draft-budget-item-total" class="mt-1 text-sm text-(--color-text-secondary)">
                                <p>Item total <span x-text="(budgetItemCents / 100).toLocaleString('en-PH', { style: 'currency', currency: 'PHP' })"></span></p>
                                <p x-cloak x-show="budgetMismatch" class="text-(--color-text-primary)">Item amounts must add up to the total budget cost.</p>
                            </div>
                        </div>

                        <div class="sm:col-span-2">
                            <label for="draft-resolution-number" class="form-label">Organization resolution number (optional)</label>
                            <input id="draft-resolution-number" type="text" class="form-input"
                                value="{{ $event->resolution_number }}" placeholder="e.g. RES-2026-004"
                                @input="queueSave('resolution_number', $event.target.value)"
                                @change="queueSave('resolution_number', $event.target.value)">
                        </div>
                    </div>

                    <!-- Itemized Budget Breakdown Table -->
                    <div id="draft-budget-breakdown" tabindex="-1" class="space-y-3 pt-2">
                        <div class="flex items-center justify-between">
                            <label class="form-label mb-0">Itemized budget breakdown <span class="text-red-500">*</span></label>
                            <button type="button" @click="addBudgetRow()" class="btn btn-secondary text-xs py-1 px-2.5">+ Add expense item</button>
                        </div>
                        <div class="table-responsive border border-(--color-border) rounded-lg">
                            <table class="data-table text-xs">
                                <thead>
                                    <tr>
                                        <th>Item description</th>
                                        <th class="w-36">Amount (PHP)</th>
                                        <th>Notes / remarks</th>
                                        <th class="w-12 text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="(row, index) in budgetBreakdown" :key="index">
                                        <tr>
                                            <td>
                                                <input type="text" x-model="row.item" @input="saveBudgetBreakdown()" class="form-input py-1 text-xs" placeholder="e.g. Certificates & Medals">
                                            </td>
                                            <td>
                                                <input type="number" step="0.01" min="0" x-model="row.amount" @input="saveBudgetBreakdown()" class="form-input py-1 text-xs" placeholder="0.00">
                                            </td>
                                            <td>
                                                <input type="text" x-model="row.notes" @input="saveBudgetBreakdown()" class="form-input py-1 text-xs" placeholder="Optional notes">
                                            </td>
                                            <td class="text-center">
                                                <button type="button" @click="removeBudgetRow(index)" class="text-red-400 hover:text-red-300 font-bold">×</button>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <!-- ════════ SECTION 5: EVALUATION AND SUPPORTING FILES ════════ -->
                <section x-show="activeSection === 5" class="space-y-6" aria-labelledby="files-heading">
                    <div>
                        <h2 id="files-heading" class="text-xl font-bold text-(--color-text-primary)">Evaluation and supporting files</h2>
                        <p class="mt-1 text-sm text-(--color-text-secondary)">Write the evaluation questions and attach only the evidence required for this packet.</p>
                    </div>

                    <!-- Evaluation Questions Editor -->
                    <div id="draft-evaluation-questions" tabindex="-1" role="group" aria-labelledby="evaluation-questions-heading" class="rounded-lg border border-(--color-border) bg-(--color-surface-raised) p-4 space-y-4">
                        <h3 id="evaluation-questions-heading" class="text-sm font-semibold text-(--color-text-primary)">Activity evaluation questions</h3>
                        <p class="text-xs text-(--color-text-secondary)">
                            Combine rating and written questions to suit this activity. An optional comment field always follows them.
                        </p>
                        <x-evaluation-question-builder :questions="$evaluationQuestions"
                            @evaluation-questions-changed="queueSave('evaluation_questions', $event.detail)" />
                    </div>

                    <!-- Supporting Documents -->
                    <div class="space-y-5 pt-2">
                        <!-- External Proposal Document (Softcopy) -->
                        <div id="draft-proposal-document" class="space-y-2 rounded-lg border border-(--color-border) p-4">
                            <div class="flex items-center justify-between">
                                <label for="input-proposal-document" class="form-label mb-0">
                                    External proposal document (optional supporting evidence)
                                </label>
                                <span class="badge badge-neutral text-[10px]">Optional</span>
                            </div>
                            <p class="text-xs text-(--color-text-secondary)">
                                The Canonical PPA Packet is the official source of truth. An external proposal document remains optional supporting evidence.
                            </p>
                            @if($event->proposal_document_path)
                                <div class="flex items-center justify-between p-3 rounded-lg border border-(--color-border) bg-(--color-surface-raised) text-xs">
                                    <div class="flex items-center gap-2">
                                        <span class="text-(--color-success)">✓ Attached:</span>
                                        <span class="font-medium text-(--color-text-primary)">{{ $event->proposal_document_original_name ?: 'Proposal softcopy' }}</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <a href="{{ route('dashboard.events.proposal-document', $event) }}" target="_blank" class="text-(--color-accent) hover:underline">Download</a>
                                        <button type="button" @click="removeFile('clear_proposal_document')" class="text-red-400 hover:underline">Remove</button>
                                    </div>
                                </div>
                            @endif
                            <input id="input-proposal-document" type="file" class="form-input"
                                accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
                                @change="uploadFile($event.target, 'proposal_document')">
                            <p class="text-xs text-(--color-text-tertiary)">PDF, DOC, DOCX, JPG, JPEG, or PNG up to 10 MB.</p>
                        </div>

                        <!-- Supporting Checklist Evidence -->
                        <div id="draft-supporting-document" class="space-y-2 rounded-lg border border-(--color-border) p-4">
                            <div class="flex items-center justify-between">
                                <label for="input-supporting-document" class="form-label mb-0">
                                    Additional supporting evidence / checklist file (optional)
                                </label>
                                <span class="badge badge-neutral text-[10px]">Optional</span>
                            </div>
                            @if($packet?->supporting_document_path)
                                <div class="flex items-center justify-between p-3 rounded-lg border border-(--color-border) bg-(--color-surface-raised) text-xs">
                                    <div class="flex items-center gap-2">
                                        <span class="text-(--color-success)">✓ Attached:</span>
                                        <span class="font-medium text-(--color-text-primary)">{{ $packet->supporting_document_original_name ?: 'Supporting document' }}</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <button type="button" @click="removeFile('clear_supporting_document')" class="text-red-400 hover:underline">Remove</button>
                                    </div>
                                </div>
                            @endif
                            <input id="input-supporting-document" type="file" class="form-input"
                                accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
                                @change="uploadFile($event.target, 'supporting_document')">
                            <p class="text-xs text-(--color-text-tertiary)">Any additional approvals, budget quotations, or invitation endorsements.</p>
                        </div>
                    </div>
                </section>

                <!-- ════════ SECTION 6: REVIEW AND SUBMIT ════════ -->
                <section x-show="activeSection === 6" class="space-y-6" aria-labelledby="review-heading">
                    <div>
                        <h2 id="review-heading" class="text-xl font-bold text-(--color-text-primary)">Review and submit</h2>
                        <p class="mt-1 text-sm text-(--color-text-secondary)">Resolve anything still missing, then send the proposal for review.</p>
                    </div>

                    <!-- Authoritative Readiness Card -->
                    <div class="p-5 rounded-lg border border-(--color-border) bg-(--color-surface-raised) space-y-4">
                        <div class="flex items-center justify-between">
                            <h3 class="text-base font-semibold text-(--color-text-primary)">Completion</h3>
                            <span class="text-2xl font-black text-(--color-accent)" x-text="score + '%'">{{ $readiness['score'] }}%</span>
                        </div>

                        <div x-show="missingCount > 0" class="space-y-3">
                            <p class="text-xs font-semibold text-amber-400 ">
                                <span x-text="missingCount"></span> <span x-text="missingCount === 1 ? 'item' : 'items'">items</span> to resolve before submission
                            </p>
                            <div class="space-y-2">
                                <template x-for="(issue, idx) in issues" :key="idx">
                                    <div class="flex items-center justify-between p-2.5 rounded bg-(--color-surface-raised) border border-(--color-border) text-xs">
                                        <div class="space-y-0.5">
                                            <span class="font-semibold text-(--color-text-primary)" x-text="issue.label"></span>
                                            <p class="text-(--color-text-tertiary)" x-text="issue.message"></p>
                                        </div>
                                    <button type="button" @click="jumpTo(issue)" :aria-label="'Fix ' + issue.label + ': ' + issue.message" class="text-xs text-(--color-accent) font-semibold hover:underline shrink-0 ml-3">
                                            Fix in <span x-text="issue.section_title"></span>
                                        </button>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <div x-show="missingCount === 0" class="p-4 rounded bg-(--color-surface-raised) border border-(--color-border) text-xs text-(--color-success) flex items-center gap-2">
                            <span class="text-base">✓</span>
                            <span>Everything required is filled in. Ready to submit.</span>
                        </div>
                    </div>

                    <div class="rounded-lg border border-(--color-border) p-4 bg-(--color-surface-raised) text-sm text-(--color-text-secondary) space-y-2">
                        <h3 class="font-semibold text-(--color-text-primary) text-sm">What happens after you submit</h3>
                        <p>Your proposal goes to its reviewers and can no longer be edited unless one of them returns it for corrections.</p>
                        <p><a class="text-link" href="{{ route('dashboard.events.checklist', $event) }}" @click.prevent="flushPendingBefore($el.href)">See the reviewers and submission summary</a></p>
                    </div>

                    <!-- Submit Action Button -->
                    <div class="pt-2">
                        <form method="POST" action="{{ route('dashboard.events.submit', $event) }}" @submit.prevent="submitAfterFlushing($event)">
                            @csrf
                            <button type="submit" class="btn btn-primary w-full py-3 text-base font-semibold"
                                :disabled="missingCount > 0">
                                <span x-show="missingCount > 0">Resolve missing requirements before submission</span>
                                <span x-show="missingCount === 0">Submit for review</span>
                            </button>
                        </form>
                    </div>
                </section>

                <div class="packet-footer">
                    <button type="button" @click="setSection(activeSection - 1)" :disabled="activeSection === 1" class="btn btn-secondary">Previous section</button>
                    <span>Section <span x-text="activeSection">1</span> of 6</span>
                    <button type="button" x-show="activeSection < 6" @click="setSection(activeSection + 1)" class="btn btn-primary">Next section</button>
                </div>
            </article>

            
        </div>
    </div>
</x-layouts.app>

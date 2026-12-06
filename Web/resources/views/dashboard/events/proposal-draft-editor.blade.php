<x-layouts.app :title="($event->title ?: 'Draft proposal') . ' - Eventia'">
    @php
        $packet = $event->canonicalPpaPacket;
        $specificObjectivesText = is_array($packet?->specific_objectives)
            ? implode("\n", $packet->specific_objectives)
            : ($packet?->specific_objectives ?? '');
        $majorActivitiesText = is_array($packet?->major_activities)
            ? implode("\n", $packet->major_activities)
            : ($packet?->major_activities ?? '');
        $currentLocationType = $event->location_type ?? '';
        $targetSection = fn ($key) => match ($key) {
            'proponent' => [1, 'basics-heading'],
            'schedule' => [2, 'schedule-heading'],
            'venue', 'venue_confirmation' => [2, 'venue-heading'],
            'objectives' => [3, 'program-purpose-heading'],
            'activities' => [3, 'program-approach-heading'],
            'beneficiaries' => [3, 'program-reach-heading'],
            'budget' => [4, 'budget-heading'],
            default => [5, 'files-heading'],
        };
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
        initialProposalCategory: @js($event->proposal_category),
        isRevision: @js($isRevision),
        submissionFailed: @js(session()->has('error') || $errors->any()),
    })">
        <p class="sr-only" role="alert" aria-live="assertive" x-text="focusedIssue"></p>
        <header class="page-header packet-header">
            <div>
                <h1>{{ $event->title ?: 'Untitled Proposal Draft' }}</h1>
                @if($isRevision)
                    <p>Correct the returned items, then resubmit the proposal for review.</p>
                @else
                    <p>Proposal draft{{ $event->title ? '' : ', unsaved' }} for SY {{ $event->schoolYear?->label ?? 'Active' }}. You can exit at any time; your draft remains available from Events.</p>
                @endif
            </div>
            <div class="page-header-actions">
                <button type="button" @click="flushPendingBefore('{{ route('dashboard.events.proposal-preview', $event) }}')" class="btn btn-secondary">Proposal preview</button>
                <button type="button" @click="flushPendingBefore('{{ route('dashboard.events.permit-preview', $event) }}')" class="btn btn-secondary">Permit preview</button>
                <a href="{{ route('dashboard.events') }}" class="btn btn-ghost">Back to Events</a>
            </div>
        </header>

        @if($errors->any())
            <ul class="card p-4 space-y-1 text-(--color-destructive)" role="alert">
                @foreach($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif

        @if($isRevision)
            <section class="card border-(--color-warning) bg-(--color-warning-light) p-5 space-y-3" aria-labelledby="returned-proposal-heading">
                <h2 id="returned-proposal-heading" class="font-semibold">Revision requested</h2>
                @forelse($returnedTasks as $task)
                    <article id="returned-task-{{ $task->id }}" class="space-y-1">
                        <h3 class="font-medium">{{ $task->title }} · {{ $task->decidedBy?->name ?? $task->assignedUser?->name ?? 'Recorded reviewer' }}</h3>
                        <p>{{ $task->remarks ?: ($revisionCycle?->opened_by_task_id === $task->id ? $revisionCycle->overall_remarks : null) }}</p>
                        <ul class="space-y-1">
                            @foreach($revisionCycle?->items->where('workflow_task_id', $task->id) ?? [] as $item)
                                @php([$section, $heading] = $targetSection($item->target_key))
                                <li>
                                    <a class="text-link" href="?section={{ $section }}#{{ $heading }}" @click.prevent="jumpTo({ section_index: {{ $section }}, target_id: @js($heading), message: @js($item->target_label) })">{{ $item->target_label }}</a>
                                    @if($item->item_note)<span> · {{ $item->item_note }}</span>@endif
                                </li>
                            @endforeach
                            @if(! $revisionCycle && ($target = data_get($task->metadata, 'revision.target')))
                                @php([$section, $heading] = $targetSection($target['key'] ?? null))
                                <li><a class="text-link" href="?section={{ $section }}#{{ $heading }}" @click.prevent="jumpTo({ section_index: {{ $section }}, target_id: @js($heading), message: @js($target['label']) })">{{ $target['label'] }}</a></li>
                            @endif
                        </ul>
                    </article>
                @empty
                    @if($event->organizerParticipationScope?->review_remarks)
                        <p>{{ $event->organizerParticipationScope->review_remarks }}</p>
                    @endif
                @endforelse
            </section>
        @endif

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
                                @change="updateProposalCategory($event.target.value)">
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
                <section x-show="activeSection === 2" class="packet-section" aria-labelledby="schedule-heading">
                    <div>
                        <h2 id="schedule-heading" class="text-xl font-bold text-(--color-text-primary)">Schedule and venue</h2>
                        <p class="mt-1 text-sm text-(--color-text-secondary)">Set when the activity runs, day by day, and where it takes place.</p>
                    </div>

                    <div class="packet-group" role="group" aria-labelledby="schedule-dates-heading">
                        <h3 id="schedule-dates-heading" class="packet-group-title">When</h3>
                        <div class="schedule-dates">
                            <div>
                                <label for="draft-start-date" class="form-label">
                                    Start date <span class="text-red-500">*</span>
                                </label>
                                <input id="draft-start-date" name="start_date" type="date" class="form-input"
                                    value="{{ $event->start_date?->toDateString() }}"
                                    :aria-invalid="Boolean(scheduleDateError).toString()" aria-describedby="draft-dates-error"
                                    @change="updateScheduleDate('start_date', $event.target.value)">
                            </div>
                            <span class="schedule-dates-sep" aria-hidden="true">to</span>
                            <div>
                                <label for="draft-end-date" class="form-label">
                                    End date <span class="text-red-500">*</span>
                                </label>
                                <input id="draft-end-date" name="end_date" type="date" class="form-input"
                                    value="{{ $event->end_date?->toDateString() }}" :min="startDate || null"
                                    :aria-invalid="Boolean(scheduleDateError).toString()" aria-describedby="draft-dates-error"
                                    @change="updateScheduleDate('end_date', $event.target.value)">
                            </div>
                            <p class="schedule-dates-summary" x-show="hasScheduleRange" x-text="scheduleRangeLabel" aria-live="polite"></p>
                        </div>
                        <p id="draft-dates-error" class="form-error" role="alert" x-cloak x-show="scheduleDateError" x-text="scheduleDateError"></p>

                        <div id="draft-event-schedule" tabindex="-1" class="agenda agenda--schedule" role="group"
                            aria-labelledby="draft-schedule-heading" aria-describedby="draft-schedule-help" @input="saveEventDays()">
                            <div class="agenda-head">
                                <div>
                                    <h4 id="draft-schedule-heading" class="form-label">Daily schedule <span class="text-red-500">*</span></h4>
                                    <p id="draft-schedule-help" class="form-helper">Give each day its hours, then split it into sessions. Attendance is taken per session, and the program of activities is planned inside them.</p>
                                </div>
                                <div class="agenda-tools" x-show="scheduleDays.length > 2">
                                    <button type="button" class="btn btn-ghost btn-sm" @click="setAllScheduleDays(true)">Expand all</button>
                                    <button type="button" class="btn btn-ghost btn-sm" @click="setAllScheduleDays(false)">Collapse all</button>
                                </div>
                            </div>

                            <div class="agenda-empty" x-show="!hasScheduleRange">
                                <p>Choose a start and end date. A schedule card appears for every day of the activity.</p>
                            </div>

                            <template x-if="hasScheduleRange">
                                <ol class="agenda-days">
                                    <template x-for="entry in scheduleDays" :key="entry.day.date">
                                        <li class="agenda-day" :class="{ 'is-open': isScheduleDayOpen(entry), 'is-static': scheduleDays.length === 1 }">
                                            <h5 class="agenda-day-heading">
                                                <button type="button" class="agenda-day-toggle"
                                                    @click="scheduleDays.length > 1 && toggleScheduleDay(entry)"
                                                    :aria-expanded="scheduleDays.length > 1 ? isScheduleDayOpen(entry).toString() : null"
                                                    :aria-controls="'schedule-day-' + entry.day.date">
                                                    <span class="agenda-date" aria-hidden="true">
                                                        <span x-text="formatAgendaDate(entry.day.date, { month: 'short' })"></span>
                                                        <strong x-text="formatAgendaDate(entry.day.date, { day: 'numeric' })"></strong>
                                                    </span>
                                                    <span class="agenda-day-title">
                                                        <strong x-text="formatAgendaDate(entry.day.date, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })"></strong>
                                                        <span x-text="(scheduleDays.length > 1 ? 'Day ' + entry.number + ' of ' + scheduleDays.length + ', ' : '') + scheduleDaySummary(entry)"></span>
                                                    </span>
                                                    <span class="badge" :class="entry.problems ? 'badge-warning' : 'badge-success'"
                                                        x-text="entry.problems ? entry.problems + ' to finish' : 'Complete'"></span>
                                                </button>
                                            </h5>

                                            <div class="agenda-day-body" :id="'schedule-day-' + entry.day.date" x-show="isScheduleDayOpen(entry)">
                                                <div class="schedule-hours">
                                                    <span class="schedule-hours-label" :id="'schedule-hours-' + entry.day.date">Day hours</span>
                                                    <div class="agenda-time" role="group" :aria-labelledby="'schedule-hours-' + entry.day.date">
                                                        <label class="agenda-field">
                                                            <span class="agenda-field-label">Day starts</span>
                                                            <input type="time" class="form-input" x-model="entry.day.start_time"
                                                                @click="openTimePicker($event)"
                                                                :aria-invalid="Boolean(dayTimeError(entry.day)).toString()"
                                                                :aria-describedby="'schedule-hours-error-' + entry.day.date">
                                                        </label>
                                                        <span class="agenda-time-sep" aria-hidden="true">–</span>
                                                        <label class="agenda-field">
                                                            <span class="agenda-field-label">Day ends</span>
                                                            <input type="time" class="form-input" x-model="entry.day.end_time"
                                                                @click="openTimePicker($event)"
                                                                :aria-invalid="Boolean(dayTimeError(entry.day)).toString()"
                                                                :aria-describedby="'schedule-hours-error-' + entry.day.date">
                                                        </label>
                                                    </div>
                                                    <span class="schedule-hours-help">Sessions must fit inside these hours.</span>
                                                    <p class="form-error agenda-message" role="alert" :id="'schedule-hours-error-' + entry.day.date"
                                                        x-show="dayTimeError(entry.day)" x-text="dayTimeError(entry.day)"></p>
                                                </div>

                                                <div class="agenda-session">
                                                    <div class="agenda-columns" aria-hidden="true">
                                                        <span>Session time</span><span>Session name</span>
                                                    </div>
                                                    <p class="agenda-note" x-show="sessionsOutOfOrder(entry.day)">
                                                        These sessions are not in time order.
                                                        <button type="button" class="agenda-link" @click="sortDaySessions(entry.day)">Sort by start time</button>
                                                    </p>
                                                    <ol class="agenda-items">
                                                        <template x-for="(session, index) in entry.day.sessions" :key="index">
                                                            <li class="agenda-item" :class="{
                                                                    'is-complete': session.start_time && session.end_time && !sessionTimeError(entry.day, session),
                                                                    'has-error': sessionTimeError(entry.day, session),
                                                                }">
                                                                <div class="agenda-time">
                                                                    <label class="agenda-field">
                                                                        <span class="agenda-field-label">Start</span>
                                                                        <input type="time" class="form-input" x-model="session.start_time"
                                                                            @click="openTimePicker($event)"
                                                                            :min="entry.day.start_time || null" :max="entry.day.end_time || null"
                                                                            :aria-label="'Start time, session ' + (index + 1)"
                                                                            :aria-invalid="Boolean(sessionTimeError(entry.day, session)).toString()"
                                                                            :aria-describedby="'schedule-session-error-' + entry.day.date + '-' + index">
                                                                    </label>
                                                                    <span class="agenda-time-sep" aria-hidden="true">–</span>
                                                                    <label class="agenda-field">
                                                                        <span class="agenda-field-label">End</span>
                                                                        <input type="time" class="form-input" x-model="session.end_time"
                                                                            @click="openTimePicker($event)"
                                                                            :min="session.start_time || entry.day.start_time || null" :max="entry.day.end_time || null"
                                                                            :aria-label="'End time, session ' + (index + 1)"
                                                                            :aria-invalid="Boolean(sessionTimeError(entry.day, session)).toString()"
                                                                            :aria-describedby="'schedule-session-error-' + entry.day.date + '-' + index">
                                                                    </label>
                                                                </div>
                                                                <label class="agenda-field agenda-activity">
                                                                    <span class="agenda-field-label">Session name (optional)</span>
                                                                    <input type="text" maxlength="80" class="form-input" x-model="session.name"
                                                                        :id="'schedule-session-' + entry.day.date + '-' + index + '-name'"
                                                                        :aria-label="'Name of session ' + (index + 1) + ', optional'"
                                                                        :placeholder="'Session ' + (index + 1) + ' (optional name)'">
                                                                </label>
                                                                <button type="button" class="btn btn-ghost btn-icon agenda-remove" x-show="entry.day.sessions.length > 1"
                                                                    :aria-label="'Remove ' + (session.name?.trim() || 'session ' + (index + 1))"
                                                                    @click="removeEventSession(entry.day, index)">
                                                                    <svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg>
                                                                </button>
                                                                <p class="form-error agenda-message" role="alert" :id="'schedule-session-error-' + entry.day.date + '-' + index"
                                                                    x-show="sessionTimeError(entry.day, session)" x-text="sessionTimeError(entry.day, session)"></p>
                                                            </li>
                                                        </template>
                                                    </ol>
                                                    <button type="button" class="agenda-add" @click="addEventSession(entry.day)">
                                                        <svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><path d="M10 4v12M4 10h12" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg>
                                                        Add session
                                                    </button>
                                                </div>

                                                <div class="schedule-copy" x-show="entry.number === 1 && scheduleDays.length > 1">
                                                    <button type="button" class="btn btn-secondary btn-sm" @click="copyFirstDaySchedule()" x-text="copyFirstDayLabel()"
                                                        aria-describedby="schedule-copy-help"></button>
                                                    <p id="schedule-copy-help" class="form-helper">This replaces the hours and sessions already set on those days.</p>
                                                </div>
                                            </div>
                                        </li>
                                    </template>
                                </ol>
                            </template>
                        </div>
                    </div>

                    <div class="packet-group" role="group" aria-labelledby="venue-heading">
                        <h3 id="venue-heading" class="packet-group-title">Where</h3>
                        <fieldset id="draft-location-type" tabindex="-1" class="venue-types" aria-describedby="draft-location-type-help">
                            <legend class="form-label">Venue type <span class="text-red-500">*</span></legend>
                            <div class="venue-type-options">
                                @foreach([
                                    'on-campus' => ['On campus', 'A venue from the university catalog'],
                                    'off-campus' => ['Off campus', 'An outside venue, with proof it was confirmed'],
                                    'online' => ['Online', 'A virtual platform or meeting link'],
                                ] as $value => [$typeLabel, $typeHint])
                                    <label class="venue-type" :class="{ 'is-selected': locationType === '{{ $value }}' }">
                                        <input type="radio" name="location_type" value="{{ $value }}" :checked="locationType === '{{ $value }}'"
                                            @change="updateLocationType($event.target.value)">
                                        <span><strong>{{ $typeLabel }}</strong><span>{{ $typeHint }}</span></span>
                                    </label>
                                @endforeach
                            </div>
                            <p id="draft-location-type-help" class="form-helper">Changing the type clears details that only apply to the previous one.</p>
                        </fieldset>

                        <div class="venue-panel" x-show="locationType" x-cloak>
                            <div x-show="locationType === 'on-campus'">
                                <label for="draft-venue-id" class="form-label">Campus venue <span class="text-red-500">*</span></label>
                                <select id="draft-venue-id" name="venue_id" class="form-input form-select" x-ref="venueSelect" aria-describedby="draft-venue-id-help"
                                    @change="queueSave('venue_id', $event.target.value)">
                                    <option value="">Select a campus venue</option>
                                    @foreach($venues as $venue)
                                        <option value="{{ $venue->id }}" @selected($event->venue_id === $venue->id)>
                                            {{ $venue->displayName() }}
                                        </option>
                                    @endforeach
                                </select>
                                <p id="draft-venue-id-help" class="form-helper">Only active venues are listed. The venue’s custodian reviews this proposal; book the venue itself with its office as usual.</p>
                            </div>

                            <div>
                                <label for="draft-location-details" class="form-label">
                                    <span x-show="locationType === 'on-campus'">Room or area <span class="venue-optional">(optional)</span></span>
                                    <span x-show="locationType === 'off-campus'">Venue name and full address <span class="text-red-500">*</span></span>
                                    <span x-show="locationType === 'online'">Platform or meeting link <span class="text-red-500">*</span></span>
                                </label>
                                <input id="draft-location-details" name="location_details" type="text" class="form-input"
                                    value="{{ $event->location_details }}"
                                    :placeholder="{ 'on-campus': 'e.g. Room 204, IT Building', 'off-campus': 'e.g. Southpoint Convention Center, Kabacan, Cotabato', 'online': 'e.g. Zoom, meeting ID 123 456 7890' }[locationType] || ''"
                                    @input="queueSave('location_details', $event.target.value)" @change="queueSave('location_details', $event.target.value)">
                            </div>

                            <div class="venue-confirmation" x-show="locationType === 'off-campus'" role="group" aria-labelledby="venue-confirmation-heading">
                                <div>
                                    <h4 id="venue-confirmation-heading" class="venue-confirmation-title">Venue confirmation</h4>
                                    <p class="form-helper">Record who confirmed the booking and attach the proof. The file is visible only to university approvers.</p>
                                </div>
                                <div class="venue-confirmation-grid">
                                    <div>
                                        <label for="draft-confirmation-office" class="form-label">
                                            Confirming office <span class="text-red-500">*</span>
                                        </label>
                                        <input id="draft-confirmation-office" name="venue_confirmation_office" type="text" class="form-input"
                                            value="{{ $event->venue_confirmation_office }}" placeholder="e.g. Municipal Tourism Office"
                                            @input="queueSave('venue_confirmation_office', $event.target.value)" @change="queueSave('venue_confirmation_office', $event.target.value)">
                                    </div>
                                    <div x-data="{ futureDate: false }">
                                        <label for="draft-confirmation-date" class="form-label">
                                            Date confirmed <span class="text-red-500">*</span>
                                        </label>
                                        <input id="draft-confirmation-date" name="venue_confirmation_date" type="date" class="form-input"
                                            value="{{ $event->venue_confirmation_date?->toDateString() }}" max="{{ today()->toDateString() }}"
                                            :aria-invalid="futureDate.toString()" aria-describedby="draft-confirmation-date-error"
                                            @input="futureDate = $event.target.value > '{{ today()->toDateString() }}'; queueSave('venue_confirmation_date', $event.target.value)"
                                            @change="queueSave('venue_confirmation_date', $event.target.value)">
                                        <p id="draft-confirmation-date-error" class="form-error" role="alert" x-cloak x-show="futureDate">The confirmation date can’t be in the future.</p>
                                    </div>
                                    <div>
                                        <label for="draft-confirmation-reference" class="form-label">Reference number <span class="venue-optional">(optional)</span></label>
                                        <input id="draft-confirmation-reference" name="venue_confirmation_reference_number" type="text" class="form-input"
                                            value="{{ $event->venue_confirmation_reference_number }}" placeholder="e.g. MTO-2026-CONF-044"
                                            @input="queueSave('venue_confirmation_reference_number', $event.target.value)" @change="queueSave('venue_confirmation_reference_number', $event.target.value)">
                                    </div>
                                </div>

                                <div>
                                    <label for="draft-venue-evidence" class="form-label">
                                        Confirmation evidence <span class="text-red-500">*</span>
                                    </label>
                                    @if($event->venue_confirmation_document_path)
                                        <div class="venue-file">
                                            <span><span class="venue-file-state">Attached</span> {{ $event->venue_confirmation_document_original_name ?: 'Venue evidence' }}</span>
                                            <span class="venue-file-actions">
                                                <a href="{{ route('dashboard.events.venue-evidence', $event) }}" target="_blank" class="btn btn-ghost btn-sm">Download</a>
                                                <button type="button" @click="removeFile('clear_venue_confirmation_document')" class="btn btn-ghost btn-sm venue-file-remove">Remove</button>
                                            </span>
                                        </div>
                                    @endif
                                    <input id="draft-venue-evidence" type="file" class="form-input venue-file-input"
                                        accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" aria-describedby="draft-venue-evidence-help"
                                        @change="uploadFile($event.target, 'venue_confirmation_document')">
                                    <p id="draft-venue-evidence-help" class="form-helper">PDF, DOC, DOCX, JPG, or PNG, up to 10 MB.{{ $event->venue_confirmation_document_path ? ' Choosing a new file replaces the attached one.' : '' }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- ════════ SECTION 3: PROGRAM AND BENEFICIARIES ════════ -->
                <section x-show="activeSection === 3" class="packet-section" aria-labelledby="program-heading">
                    <div>
                        <h2 id="program-heading" class="text-xl font-bold text-(--color-text-primary)">Program and beneficiaries</h2>
                        <p class="mt-1 text-sm text-(--color-text-secondary)">Explain why the activity matters, how it will run, and who it is for.</p>
                    </div>

                    <div class="packet-group" role="group" aria-labelledby="program-purpose-heading">
                        <h3 id="program-purpose-heading" class="packet-group-title">Purpose</h3>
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
                            <textarea id="draft-specific-objectives" rows="3" class="form-input" aria-describedby="draft-specific-objectives-help"
                                placeholder="Enter one specific objective per line"
                                @input="queueSave('canonical_packet', { specific_objectives: $event.target.value })"
                                @change="queueSave('canonical_packet', { specific_objectives: $event.target.value })">{{ $specificObjectivesText }}</textarea>
                            <p id="draft-specific-objectives-help" class="form-helper">Put each objective on its own line.</p>
                        </div>
                    </div>

                    <div class="packet-group" role="group" aria-labelledby="program-approach-heading">
                        <h3 id="program-approach-heading" class="packet-group-title">How it will run</h3>
                        <div>
                            <label for="draft-methodology" class="form-label">
                                Methodology / Mechanics and guidelines <span class="text-red-500">*</span>
                            </label>
                            <textarea id="draft-methodology" rows="3" class="form-input"
                                placeholder="How will the activity be carried out?"
                                @input="queueSave('canonical_packet', { methodology: $event.target.value })"
                                @change="queueSave('canonical_packet', { methodology: $event.target.value })">{{ $packet?->methodology }}</textarea>
                        </div>

                        <div id="draft-activities" tabindex="-1">
                            <template x-if="proposalCategory === 'activity'">
                                <div class="agenda" role="group" aria-labelledby="draft-program-heading" aria-describedby="draft-program-help">
                                    <div class="agenda-head">
                                        <div>
                                            <p class="form-label" id="draft-program-heading">Program of activities <span class="text-red-500">*</span></p>
                                            <p id="draft-program-help" class="form-helper">List what happens in each session, in time order. Every session needs at least one item with a time, an activity, and a person in charge.</p>
                                        </div>
                                        <div class="agenda-tools" x-show="programDays.length">
                                            <template x-if="programDays.length > 2">
                                                <span class="agenda-tools-group">
                                                    <button type="button" class="btn btn-ghost btn-sm" @click="setAllProgramDays(true)">Expand all</button>
                                                    <button type="button" class="btn btn-ghost btn-sm" @click="setAllProgramDays(false)">Collapse all</button>
                                                </span>
                                            </template>
                                            <button type="button" class="btn btn-secondary btn-sm" @click="setSection(2)">Edit days and sessions</button>
                                        </div>
                                    </div>

                                    <div class="agenda-empty" x-show="!programDays.length">
                                        <p>The program follows your daily schedule. Set the event dates and session hours first.</p>
                                        <button type="button" @click="setSection(2)" class="btn btn-secondary btn-sm">Go to Schedule &amp; venue</button>
                                    </div>

                                    <ol class="agenda-days" x-show="programDays.length">
                                        <template x-for="day in programDays" :key="day.date">
                                            <li class="agenda-day" :class="{ 'is-open': isProgramDayOpen(day), 'is-static': programDays.length === 1 }">
                                                <h4 class="agenda-day-heading">
                                                    <button type="button" class="agenda-day-toggle"
                                                        @click="programDays.length > 1 && toggleProgramDay(day)"
                                                        :aria-expanded="programDays.length > 1 ? isProgramDayOpen(day).toString() : null"
                                                        :aria-controls="'agenda-day-' + day.date">
                                                        <span class="agenda-date" aria-hidden="true">
                                                            <span x-text="formatAgendaDate(day.date, { month: 'short' })"></span>
                                                            <strong x-text="formatAgendaDate(day.date, { day: 'numeric' })"></strong>
                                                        </span>
                                                        <span class="agenda-day-title">
                                                            <strong x-text="formatAgendaDate(day.date, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })"></strong>
                                                            <span x-text="(programDays.length > 1 ? 'Day ' + day.number + ' of ' + programDays.length + ', ' : '')
                                                                + formatClockRange(day.start_time, day.end_time) + ', '
                                                                + day.itemCount + (day.itemCount === 1 ? ' item' : ' items')"></span>
                                                        </span>
                                                        <span class="badge" :class="day.openCount ? 'badge-warning' : 'badge-success'"
                                                            x-text="day.openCount ? day.openCount + ' to finish' : 'Complete'"></span>
                                                    </button>
                                                </h4>

                                                <div class="agenda-day-body" :id="'agenda-day-' + day.date" x-show="isProgramDayOpen(day)">
                                                    <div class="agenda-columns" aria-hidden="true">
                                                        <span>Time</span><span>Activity or topic</span><span>Person in charge</span>
                                                    </div>

                                                    <template x-for="session in day.sessions" :key="session.key">
                                                        <section class="agenda-session" :aria-label="programSessionLabel(session) + ', ' + formatAgendaDate(day.date)">
                                                            <div class="agenda-session-head">
                                                                <strong x-text="programSessionLabel(session)"></strong>
                                                                <span x-text="formatClockRange(session.session_start, session.session_end)"></span>
                                                            </div>
                                                            <p class="agenda-note is-error" x-show="!programSessionHoursValid(session)">
                                                                This session has no valid hours yet.
                                                                <button type="button" class="agenda-link" @click="setSection(2)">Set them in Schedule &amp; venue</button>
                                                            </p>
                                                            <p class="agenda-note" x-show="programItemsOutOfOrder(session)">
                                                                These items are not in time order.
                                                                <button type="button" class="agenda-link" @click="sortProgramItems(session)">Sort by start time</button>
                                                            </p>

                                                            <ol class="agenda-items">
                                                                <template x-for="(item, index) in session.items" :key="item.uid">
                                                                    <li class="agenda-item" :class="{
                                                                            'is-complete': !programItemNeedsWork(session, item),
                                                                            'has-error': programItemTimeError(session, item),
                                                                            'has-warning': programItemOverlap(session, item),
                                                                        }">
                                                                        <div class="agenda-time">
                                                                            <label class="agenda-field">
                                                                                <span class="agenda-field-label">Start</span>
                                                                                <input type="time" class="form-input" @click="openTimePicker($event)" :value="item.start_time ?? ''"
                                                                                    :min="session.session_start || null" :max="session.session_end || null"
                                                                                    :aria-label="'Start time, item ' + (index + 1) + ', ' + programSessionLabel(session)"
                                                                                    @input="item.start_time = $event.target.value; saveProgramActivities()"
                                                                                    :aria-invalid="Boolean(programItemTimeError(session, item)).toString()"
                                                                                    :aria-describedby="'program-item-error-' + session.key + '-' + index">
                                                                            </label>
                                                                            <span class="agenda-time-sep" aria-hidden="true">–</span>
                                                                            <label class="agenda-field">
                                                                                <span class="agenda-field-label">End</span>
                                                                                <input type="time" class="form-input" @click="openTimePicker($event)" :value="item.end_time ?? ''"
                                                                                    :min="item.start_time || session.session_start || null" :max="session.session_end || null"
                                                                                    :aria-label="'End time, item ' + (index + 1) + ', ' + programSessionLabel(session)"
                                                                                    @input="item.end_time = $event.target.value; saveProgramActivities()"
                                                                                    :aria-invalid="Boolean(programItemTimeError(session, item)).toString()"
                                                                                    :aria-describedby="'program-item-error-' + session.key + '-' + index">
                                                                            </label>
                                                                        </div>
                                                                        <label class="agenda-field agenda-activity">
                                                                            <span class="agenda-field-label">Activity or topic</span>
                                                                            <input type="text" class="form-input" :value="item.activity ?? session.session_name"
                                                                                :id="'program-item-' + session.key + '-' + index + '-activity'"
                                                                                :aria-label="'Activity or topic, item ' + (index + 1) + ', ' + programSessionLabel(session)"
                                                                                placeholder="e.g. Opening remarks"
                                                                                @input="item.activity = $event.target.value; saveProgramActivities()">
                                                                        </label>
                                                                        <label class="agenda-field agenda-person">
                                                                            <span class="agenda-field-label">Person in charge</span>
                                                                            <input type="text" class="form-input" :value="item.person_in_charge ?? ''"
                                                                                :aria-label="'Person in charge, item ' + (index + 1) + ', ' + programSessionLabel(session)"
                                                                                placeholder="Name or committee"
                                                                                @input="item.person_in_charge = $event.target.value; saveProgramActivities()">
                                                                        </label>
                                                                        <button type="button" class="btn btn-ghost btn-icon agenda-remove" x-show="session.items.length > 1"
                                                                            :aria-label="'Remove item ' + (index + 1) + ' from ' + programSessionLabel(session)"
                                                                            @click="removeProgramItem(session, index)">
                                                                            <svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg>
                                                                        </button>
                                                                        <p class="form-error agenda-message" role="alert" :id="'program-item-error-' + session.key + '-' + index"
                                                                            x-show="programItemTimeError(session, item)" x-text="programItemTimeError(session, item)"></p>
                                                                        <p class="agenda-message agenda-warning" x-show="!programItemTimeError(session, item) && programItemOverlap(session, item)"
                                                                            x-text="programItemOverlap(session, item)"></p>
                                                                    </li>
                                                                </template>
                                                            </ol>

                                                            <button type="button" class="agenda-add" @click="addProgramItem(session)">
                                                                <svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><path d="M10 4v12M4 10h12" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg>
                                                                <span x-text="'Add item to ' + programSessionLabel(session)"></span>
                                                            </button>
                                                        </section>
                                                    </template>
                                                </div>
                                            </li>
                                        </template>
                                    </ol>
                                </div>
                            </template>
                            <div x-show="proposalCategory !== 'activity'" x-cloak>
                                <label for="draft-major-activities" class="form-label">Major activities <span class="text-red-500">*</span></label>
                                <textarea id="draft-major-activities" rows="3" class="form-input" aria-describedby="draft-major-activities-help"
                                    placeholder="Enter major activity milestones (one per line)"
                                    @input="queueSave('canonical_packet', { major_activities: $event.target.value })"
                                    @change="queueSave('canonical_packet', { major_activities: $event.target.value })">{{ $majorActivitiesText }}</textarea>
                                <p id="draft-major-activities-help" class="form-helper">Put each milestone on its own line.</p>
                            </div>
                        </div>
                    </div>

                    <div class="packet-group" role="group" aria-labelledby="program-reach-heading">
                        <h3 id="program-reach-heading" class="packet-group-title">Outcome and reach</h3>
                        <div>
                            <label for="draft-expected-output" class="form-label">
                                Expected output <span class="text-red-500">*</span>
                            </label>
                            <textarea id="draft-expected-output" rows="2" class="form-input"
                                placeholder="Tangible outcomes and outputs"
                                @input="queueSave('canonical_packet', { expected_output: $event.target.value })"
                                @change="queueSave('canonical_packet', { expected_output: $event.target.value })">{{ $packet?->expected_output }}</textarea>
                        </div>

                        <div class="packet-reach-grid">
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
                                <input id="draft-delegate-count" type="number" min="0" inputmode="numeric" class="form-input"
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
                                <p>Item total <span x-text="formatPeso(budgetItemCents)"></span></p>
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
                                <tfoot>
                                    <tr>
                                        <th scope="row" class="text-right">Item total</th>
                                        <td class="font-semibold" x-text="formatPeso(budgetItemCents)"></td>
                                        <td colspan="2" class="text-(--color-text-secondary)">
                                            Total budget cost <span x-text="formatPeso(budgetTotalCents)"></span>
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        <div role="status" aria-live="polite">
                            <div x-cloak x-show="budgetMismatch"
                                class="flex items-start gap-3 rounded-lg border border-(--color-warning) bg-(--color-warning-light) p-3 text-sm text-(--color-text-primary)">
                                <svg class="mt-0.5 h-5 w-5 shrink-0 text-(--color-warning)" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                                <p>
                                    <strong>Items don’t match the total budget cost.</strong>
                                    <span x-text="budgetDifferenceCents > 0
                                        ? formatPeso(budgetDifferenceCents) + ' of the total is not itemized yet.'
                                        : 'Items exceed the total by ' + formatPeso(-budgetDifferenceCents) + '.'"></span>
                                    Adjust the items or the total before submitting.
                                </p>
                            </div>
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
                        <h2 id="review-heading" class="text-xl font-bold text-(--color-text-primary)">{{ $isRevision ? 'Review and resubmit' : 'Review and submit' }}</h2>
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
                        <h3 class="font-semibold text-(--color-text-primary) text-sm">{{ $isRevision ? 'What happens after you resubmit' : 'What happens after you submit' }}</h3>
                        <p>{{ $isRevision ? 'Your updated packet continues through the same approval process.' : 'Your proposal goes to its reviewers and can no longer be edited unless one of them returns it for corrections.' }}</p>
                        <p><a class="text-link" href="{{ route('dashboard.events.checklist', $event) }}" @click.prevent="flushPendingBefore($el.href)">See the reviewers and submission summary</a></p>
                    </div>

                    <!-- Submit Action Button -->
                    <div class="pt-2">
                        @if(session('error'))
                            <p class="mb-4 rounded-lg border border-(--color-destructive) p-3 text-sm text-(--color-destructive)">{{ session('error') }}</p>
                        @endif
                        <form method="POST" action="{{ route('dashboard.events.submit', $event) }}" @submit.prevent="submitAfterFlushing($event)" class="space-y-4">
                            @csrf
                            @foreach($revisionCycle?->items ?? [] as $item)
                                @php($response = old('revision_responses.'.$item->id))
                                <div>
                                    <label class="form-label" for="revision-response-{{ $item->id }}">{{ $item->target_label }} · What did you change? (optional)</label>
                                    <textarea id="revision-response-{{ $item->id }}" name="revision_responses[{{ $item->id }}]" class="form-input" rows="2" maxlength="2000">{{ is_string($response) ? $response : '' }}</textarea>
                                </div>
                            @endforeach
                            @if($isRevision && !$revisionCycle && $returnedTasks->isNotEmpty())
                                <label class="flex items-center gap-2">
                                    <input type="checkbox" name="returned_tasks_addressed" value="1" @checked(old('returned_tasks_addressed')) required>
                                    I addressed the returned tasks and corrected the proposal packet.
                                </label>
                            @endif
                            <button type="submit" class="btn btn-primary w-full py-3 text-base font-semibold"
                                :disabled="missingCount > 0">
                                <span x-show="missingCount > 0">Resolve missing requirements before submission</span>
                                <span x-show="missingCount === 0">{{ $isRevision ? 'Resubmit' : 'Submit for review' }}</span>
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

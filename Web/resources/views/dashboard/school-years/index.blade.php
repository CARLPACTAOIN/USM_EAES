<x-layouts.app :title="'School years — Eventia'">
    @php
        $draftYears = $schoolYears->where('status', \App\Models\SchoolYear::STATUS_DRAFT);
        $failedEditYear = $errors->any()
            ? $draftYears->first(fn ($year) => old('school_year_form') === 'edit-'.$year->id)
            : null;
        $editData = fn ($year) => [
            'action' => route('dashboard.school-years.workspace.update', $year),
            'formId' => 'edit-'.$year->id,
            'subject' => $year->label,
            'label' => $year->label,
            'startsOn' => $year->starts_on->toDateString(),
            'endsOn' => $year->ends_on->toDateString(),
        ];
        $initialEdit = $failedEditYear ? array_replace($editData($failedEditYear), [
            'label' => old('label'),
            'startsOn' => old('starts_on'),
            'endsOn' => old('ends_on'),
        ]) : [];
    @endphp

    <div x-data="{ edit: @js((object) $initialEdit), showEditErrors: @js((bool) $failedEditYear), activation: {}, confirmation: '' }">
        <div class="admin-access-page">
            <x-page-header title="School years" description="Set the active school year and manage officer transition periods.">
                <x-slot:actions>
                    <button type="button" class="btn btn-primary" data-modal-open="create">New school year</button>
                </x-slot:actions>
            </x-page-header>

            <x-error-summary title="That change was not made." :when="!old('school_year_form')" />

            @if($unfilledCount)
                <x-proposal-notice tone="plain" :title="$unfilledCount.' '.Str::plural('approver role', $unfilledCount).' not filled for '.$activeYear->label">
                    <p>Proposals that need these approvers cannot be submitted. <a class="text-link" href="{{ route('dashboard.school-years.workspace.setup', $activeYear) }}">Review and fill roles</a></p>
                </x-proposal-notice>
            @endif

            <section class="card admin-access-table-card" aria-label="School years">
                <div class="admin-access-record-list">
                    @forelse($schoolYears as $year)
                        <article class="admin-access-record-row">
                            <div class="admin-access-record-main">
                                <h2 class="font-semibold">{{ $year->label }}</h2>
                                <span class="admin-access-type-pill">{{ ucfirst($year->status) }}</span>
                            </div>
                            <div class="admin-access-record-detail">
                                <div>
                                    <span class="admin-access-detail-label">Dates</span>
                                    <span class="admin-access-muted-line">{{ $year->starts_on->format('M j, Y') }} – {{ $year->ends_on->format('M j, Y') }}</span>
                                </div>
                                <div>
                                    <span class="admin-access-detail-label">Transition</span>
                                    <span class="admin-access-muted-line">{{ $year->isTransitionOpen() ? 'Open' : ($year->transition_closed_at ? 'Closed' : 'Not opened') }}</span>
                                    @if($year->isTransitionOpen() && $year->transition_ends_at)
                                        <span class="admin-access-muted-line">Planned end {{ $year->transition_ends_at->format('M j, Y') }}</span>
                                    @endif
                                </div>
                            </div>
                            <div class="admin-access-record-actions">
                                @if($year->status === \App\Models\SchoolYear::STATUS_DRAFT)
                                    <div class="admin-access-action-row flex-wrap">
                                        <button type="button" class="btn btn-primary btn-sm" data-year="{{ json_encode([
                                                    'action' => route('dashboard.school-years.workspace.activate', $year),
                                                    'label' => $year->label,
                                                    'outsideDates' => $today->lt($year->starts_on) || $today->gt($year->ends_on),
                                                ], JSON_THROW_ON_ERROR) }}"
                                                x-on:click="activation = JSON.parse($el.dataset.year); confirmation = ''; $nextTick(() => $dispatch('open-modal', { id: 'activate-school-year' }))">Activate</button>
                                        <button type="button" class="btn btn-secondary btn-sm" data-year="{{ json_encode($editData($year), JSON_THROW_ON_ERROR) }}"
                                                x-on:click="edit = JSON.parse($el.dataset.year); showEditErrors = false; $nextTick(() => $dispatch('open-modal', { id: 'edit-school-year' }))">Edit</button>
                                        <form method="POST" action="{{ route('dashboard.school-years.workspace.destroy', $year) }}" data-confirm="{{ $year->label }} is still a draft. Deleting it cannot be undone." data-confirm-title="Delete this draft school year?" data-confirm-action="Delete" data-confirm-destructive>
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-destructive btn-sm">Delete</button>
                                        </form>
                                    </div>
                                @elseif($year->status === \App\Models\SchoolYear::STATUS_ACTIVE)
                                    <a class="btn btn-ghost btn-sm" href="{{ route('dashboard.school-years.workspace.setup', $year) }}">Approver setup</a>
                                    <button type="button" class="btn btn-secondary btn-sm" data-modal-open="transition-{{ $year->id }}">
                                        {{ $year->isTransitionOpen() ? 'Close transition' : 'Open transition' }}
                                    </button>
                                @endif
                            </div>
                        </article>
                    @empty
                        <div class="empty-state py-8">
                            <p class="empty-state-title">No school years yet</p>
                            <p class="empty-state-description">School years appear here when you create them.</p>
                        </div>
                    @endforelse
                </div>
            </section>
        </div>

        @include('dashboard.school-years.form', ['editing' => false])

        @if($draftYears->isNotEmpty())
            @include('dashboard.school-years.form', ['editing' => true])

            <x-modal id="activate-school-year"
                     title="Activate school year"
                     :form="['x-bind:action' => 'activation.action']">
                <x-slot:subtitle><span x-text="activation.label"></span></x-slot:subtitle>
                <input type="hidden" name="previous_active_id" value="{{ $activeYear?->id }}">
                @if($activeYear)
                    <p>Activating <strong x-text="activation.label"></strong> will close <strong>{{ $activeYear->label }}</strong>.</p>
                @else
                    <p><span x-text="activation.label"></span> will become the active School year.</p>
                @endif
                <p x-show="activation.outsideDates" class="font-semibold">Today is outside this school year’s dates. You can still activate it.</p>
                <div>
                    <label class="form-label" for="activate-school-year-confirmation">Type <span x-text="activation.label"></span> to confirm</label>
                    <input id="activate-school-year-confirmation" class="form-input w-full" name="confirmation_label"
                           x-bind:pattern="activation.label" x-model="confirmation" autocomplete="off" required autofocus>
                </div>
                <x-slot:footer>
                    <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
                    <button type="submit" class="btn btn-primary">Activate school year</button>
                </x-slot:footer>
            </x-modal>
        @endif

        @if($activeYear)
            @php($opening = ! $activeYear->isTransitionOpen())
            <x-modal :id="'transition-'.$activeYear->id"
                     :title="$opening ? 'Open transition' : 'Close transition'"
                     :subtitle="$activeYear->label"
                     :form="['action' => route($opening ? 'dashboard.school-years.workspace.transition.open' : 'dashboard.school-years.workspace.transition.close', $activeYear)]">
                @if($opening)
                    <p class="text-sm mb-3">During a transition, outgoing Presidents and Secretaries keep officer authority and prepare the next School Year's roster. When the Adviser verifies the incoming roster, the incoming officers take over. Activating the next School Year closes this one and ends the transition.</p>
                    <label for="transition-end" class="form-label">Planned end date (optional)</label>
                    <input id="transition-end" type="date" name="transition_ends_at" class="form-input w-full">
                @else
                    <label for="transition-reason" class="form-label">Reason (optional)</label>
                    <textarea id="transition-reason" name="reason" minlength="5" maxlength="1000" class="form-input w-full"></textarea>
                @endif
                <x-slot:footer>
                    <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
                    <button type="submit" class="btn btn-primary">{{ $opening ? 'Open transition' : 'Close transition' }}</button>
                </x-slot:footer>
            </x-modal>
        @endif
    </div>
</x-layouts.app>

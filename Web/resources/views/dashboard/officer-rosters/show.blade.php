<x-layouts.app :title="$organization->name.' officer roster — Eventia'">
    @php
        $activeOfficers = $roster?->officers->where('status', 'active') ?? collect();
        $status = $locked ? 'locked' : ($roster?->status ?? 'none');
        $requests = $roster?->changeRequests->sortByDesc('requested_at') ?? collect();
    @endphp

    <div class="admin-access-page">
        <x-breadcrumb :items="[
            ['label' => $organization->name, 'url' => route('dashboard.organizations.show', $organization)],
            ['label' => 'Officer roster'],
        ]" />
        <x-page-header :title="$organization->name" :description="'Officer roster · '.$schoolYear->label" />
        @include('dashboard.officer-rosters.partials.year-switch', ['routeName' => 'dashboard.officer-roster-workspace.show', 'routeParams' => [$organization]])

        @if(session('success'))
            <p class="card p-4" role="status">{{ session('success') }}</p>
        @endif
        @if($errors->any())
            <div class="card p-4" role="alert">
                <ul class="list-disc pl-5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="card admin-access-table-card" aria-labelledby="current-roster">
            <div class="admin-access-section-header flex-wrap">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 id="current-roster" class="font-semibold">Current roster</h2>
                    <span class="admin-access-type-pill">{{ str($status)->headline() }}</span>
                </div>
                @if($canPrepare && $adviser)
                    <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('prepare-roster').showModal()">{{ $roster ? 'Edit draft' : 'Prepare roster' }}</button>
                @elseif($canDecide && $roster?->isSubmitted())
                    <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('review-roster').showModal()">Review roster</button>
                @endif
            </div>

            <div class="space-y-2 p-4">
                @if(! $adviser && auth()->user()->hasRole(\App\Services\AdminAssignmentService::OSA_ROLE))
                    <div class="font-semibold">No Adviser is designated for this school year. <a class="text-[var(--color-primary,#0a3d25)] underline" href="{{ route('dashboard.admin-users', ['tab' => 'approvers']) }}">Appoint one in Access and appointments</a>.</div>
                @elseif(! $adviser)
                    <p class="font-semibold">Ask OSA to designate an Adviser for this organization and school year.</p>
                @else
                    <p>Designated Adviser <strong>{{ $adviser->name }}</strong></p>
                @endif
                @if($roster?->evidence_file_name)
                    <p><a class="underline" href="{{ route('dashboard.officer-roster-workspace.evidence', [$organization, ...($schoolYear->status === \App\Models\SchoolYear::STATUS_ACTIVE ? [] : ['school_year' => $schoolYear->id])]) }}">Download {{ $roster->evidence_file_name }}</a></p>
                @endif
                @if($roster?->attestation_text)
                    <p class="whitespace-pre-wrap break-words">{{ $roster->attestation_text }}</p>
                @endif
                @if($roster?->rejection_remarks && ! $roster->isVerified())
                    <p class="break-words"><strong>Requested changes</strong> {{ $roster->rejection_remarks }}</p>
                @endif
                @if($roster?->verification_remarks)
                    <p class="break-words"><strong>Verification remarks</strong> {{ $roster->verification_remarks }}</p>
                @endif
            </div>

            <div class="admin-access-record-list">
                @forelse($activeOfficers as $officer)
                    <article class="admin-access-record-row">
                        <div class="admin-access-record-main">
                            <h3 class="font-semibold">{{ $officer->position_title }}</h3>
                            <span class="admin-access-muted-line">{{ $officer->user->name }}</span>
                        </div>
                        <span class="admin-access-type-pill justify-self-start">{{ ucfirst($officer->status) }}</span>
                    </article>
                @empty
                    <p class="px-4 pb-4">No current officers listed.</p>
                @endforelse
            </div>
        </section>

        @include('dashboard.officer-rosters.change-requests')

        <section class="card admin-access-table-card" aria-labelledby="officer-history">
            <div class="admin-access-section-header">
                <h2 id="officer-history" class="font-semibold">Officer history</h2>
            </div>
            <div class="admin-access-record-list">
                @forelse($history as $officer)
                    <article class="admin-access-record-row">
                        <div class="admin-access-record-main">
                            <h3 class="font-semibold">{{ $officer->user->name }}</h3>
                            <span class="admin-access-muted-line">{{ $officer->position_title }} · {{ $officer->roster->schoolYear->label }}</span>
                        </div>
                        <div>
                            <span class="admin-access-type-pill">{{ ucfirst($officer->status) }}</span>
                            @if($officer->effective_end)
                                <span class="admin-access-muted-line">{{ $officer->effective_end->format('M j, Y') }}</span>
                            @endif
                            @if($officer->replacementOfficer)
                                <span class="admin-access-muted-line">Successor {{ $officer->replacementOfficer->user->name }}</span>
                            @endif
                        </div>
                    </article>
                @empty
                    <p class="p-4">No replaced, revoked, or expired officers.</p>
                @endforelse
            </div>
        </section>
    </div>

    @if($canPrepare && $adviser)
        @include('dashboard.officer-rosters.draft')
    @endif

    @if($canDecide && $roster?->isSubmitted())
        @include('dashboard.officer-rosters.decision', [
            'dialogId' => 'review-roster',
            'title' => 'Review roster',
            'approveUrl' => route('dashboard.officer-rosters.verify', [$organization, $roster]),
            'approveLabel' => 'Verify roster',
            'rejectUrl' => route('dashboard.officer-rosters.request-changes', [$organization, $roster]),
            'rejectLabel' => 'Request changes',
        ])
    @endif
</x-layouts.app>

<x-layouts.app :title="'School Years - Eventia'">
    <div class="admin-access-page">
        <x-page-header title="School Years" description="Set the active School Year and manage officer transition periods.">
            <x-slot:actions>
                <button type="button" class="btn btn-primary" onclick="document.getElementById('create').showModal()">New School Year</button>
            </x-slot:actions>
        </x-page-header>

        @if($errors->any())
            <div class="card p-4" role="alert">
                <ul class="list-disc pl-5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="card admin-access-table-card" aria-label="School Years">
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
                                    <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('activate-{{ $year->id }}').showModal()">Activate</button>
                                    <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('edit-{{ $year->id }}').showModal()">Edit</button>
                                    <form method="POST" action="{{ route('dashboard.school-years.workspace.destroy', $year) }}" onsubmit="return confirm('Delete this draft School Year?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-destructive btn-sm">Delete</button>
                                    </form>
                                </div>
                            @elseif($year->status === \App\Models\SchoolYear::STATUS_ACTIVE)
                                <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('transition-{{ $year->id }}').showModal()">
                                    {{ $year->isTransitionOpen() ? 'Close transition' : 'Open transition' }}
                                </button>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="empty-state py-8">
                        <p class="empty-state-title">No School Years yet</p>
                    </div>
                @endforelse
            </div>
        </section>
    </div>

    @include('dashboard.school-years.form', ['year' => null])

    @foreach($schoolYears as $year)
        @if($year->status === \App\Models\SchoolYear::STATUS_DRAFT)
            @include('dashboard.school-years.form', ['year' => $year])
            <dialog id="activate-{{ $year->id }}" class="proposal-modal modal-sm" aria-labelledby="activate-title-{{ $year->id }}"
                    onclick="if (event.target === this) this.close()">
                <form method="POST" action="{{ route('dashboard.school-years.workspace.activate', $year) }}">
                    @csrf
                    <input type="hidden" name="previous_active_id" value="{{ $activeYear?->id }}">
                    <div class="proposal-modal-header">
                        <h2 id="activate-title-{{ $year->id }}" class="proposal-modal-title">Activate {{ $year->label }}</h2>
                    </div>
                    <div class="proposal-modal-body space-y-4">
                        @if($activeYear)
                            <p>Activating <strong>{{ $year->label }}</strong> will close <strong>{{ $activeYear->label }}</strong>.</p>
                        @else
                            <p>{{ $year->label }} will become the active School Year.</p>
                        @endif
                        @if($today->lt($year->starts_on) || $today->gt($year->ends_on))
                            <p class="font-semibold">Today is outside this School Year’s dates. You can still activate it.</p>
                        @endif
                        <div>
                            <label class="form-label" for="confirmation-{{ $year->id }}">Type {{ $year->label }} to confirm</label>
                            <input id="confirmation-{{ $year->id }}" class="form-input w-full" name="confirmation_label" pattern="{{ $year->label }}" autocomplete="off" required autofocus>
                        </div>
                    </div>
                    <div class="proposal-modal-footer">
                        <button type="button" class="btn btn-secondary" onclick="this.closest('dialog').close()">Cancel</button>
                        <button type="submit" class="btn btn-primary">Activate School Year</button>
                    </div>
                </form>
            </dialog>
        @elseif($year->status === \App\Models\SchoolYear::STATUS_ACTIVE)
            @php($opening = ! $year->isTransitionOpen())
            <dialog id="transition-{{ $year->id }}" class="proposal-modal modal-sm" aria-labelledby="transition-title-{{ $year->id }}"
                    onclick="if (event.target === this) this.close()">
                <form method="POST" action="{{ route($opening ? 'dashboard.school-years.workspace.transition.open' : 'dashboard.school-years.workspace.transition.close', $year) }}">
                    @csrf
                    <div class="proposal-modal-header">
                        <h2 id="transition-title-{{ $year->id }}" class="proposal-modal-title">{{ $opening ? 'Open transition' : 'Close transition' }} for {{ $year->label }}</h2>
                    </div>
                    <div class="proposal-modal-body">
                        @if($opening)
                            <label for="transition-end" class="form-label">Planned end date (optional)</label>
                            <input id="transition-end" type="date" name="transition_ends_at" class="form-input w-full">
                        @else
                            <label for="transition-reason" class="form-label">Reason (optional)</label>
                            <textarea id="transition-reason" name="reason" minlength="5" maxlength="1000" class="form-input w-full"></textarea>
                        @endif
                    </div>
                    <div class="proposal-modal-footer">
                        <button type="button" class="btn btn-secondary" onclick="this.closest('dialog').close()">Cancel</button>
                        <button type="submit" class="btn btn-primary">{{ $opening ? 'Open transition' : 'Close transition' }}</button>
                    </div>
                </form>
            </dialog>
        @endif
    @endforeach
</x-layouts.app>

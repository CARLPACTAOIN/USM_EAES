<x-layouts.app :title="'Approver setup — Eventia'">
    @php($carryable = $groups->flatten(1)->filter(fn ($gap) => $gap['previous']->isNotEmpty())->count())

    <div class="admin-access-page">
        <x-page-header title="Approver setup" :description="'Roles and buildings with nobody assigned for '.$schoolYear->label.'. Proposals that need them cannot be submitted.'">
            <x-slot:actions>
                <a class="btn btn-ghost" href="{{ route('dashboard.school-years.workspace.index') }}">Back to school years</a>
            </x-slot:actions>
        </x-page-header>

        <x-error-summary title="Some roles were not carried over." />

        @if($groups->isEmpty())
            <section class="card">
                <div class="empty-state py-8">
                    <p class="empty-state-title">Every approver role is filled</p>
                    <p class="empty-state-description">All departments, colleges, organizations, and buildings have someone assigned for {{ $schoolYear->label }}.</p>
                </div>
            </section>
        @else
            <form method="POST" action="{{ route('dashboard.school-years.workspace.carry-over', $schoolYear) }}" class="space-y-5">
                @csrf

                @if($carryable)
                    <div class="card p-4 flex flex-wrap items-center justify-between gap-3">
                        <p class="text-sm text-(--color-text-secondary)">Untick anyone who has changed. The rest keep the same role for {{ $schoolYear->label }}.</p>
                        <button type="submit" class="btn btn-primary">Carry over selected</button>
                    </div>
                @endif

                @foreach($groups as $role => $gaps)
                    <section class="card p-5" aria-labelledby="setup-{{ Str::slug($role) }}">
                        <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                            <h2 id="setup-{{ Str::slug($role) }}" class="font-semibold">{{ $role }} <span class="font-normal text-(--color-text-secondary)">({{ $gaps->count() }})</span></h2>
                            @if($role === 'Venue Custodian')
                                <a class="text-link text-sm" href="{{ route('dashboard.venues') }}">Assign on the Venues page</a>
                            @else
                                <a class="text-link text-sm" href="{{ route('dashboard.admin-users', ['tab' => 'approvers']) }}">Appoint someone else</a>
                            @endif
                        </div>
                        <ul role="list" class="divide-y divide-(--color-border)">
                            @foreach($gaps as $gap)
                                @php($id = 'carry-'.Str::slug($gap['key']))
                                <li class="flex items-start gap-3 py-3">
                                    @if($gap['previous']->isNotEmpty())
                                        <input type="checkbox" id="{{ $id }}" name="keys[]" value="{{ $gap['key'] }}" class="mt-1" checked>
                                        <label for="{{ $id }}" class="min-w-0">
                                            <span class="block font-medium">{{ $gap['scope'] }}</span>
                                            <span class="block text-sm text-(--color-text-secondary)">Last held by {{ $gap['previous']->pluck('user.name')->join(', ', ' and ') }} ({{ $gap['previous']->first()->schoolYear->label }})</span>
                                        </label>
                                    @else
                                        <div class="min-w-0 pl-7">
                                            <span class="block font-medium">{{ $gap['scope'] }}</span>
                                            <span class="block text-sm text-(--color-text-secondary)">Nobody to carry over</span>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </form>
        @endif
    </div>
</x-layouts.app>

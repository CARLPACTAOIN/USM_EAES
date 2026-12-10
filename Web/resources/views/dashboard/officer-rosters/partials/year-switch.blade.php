@if(count($yearOptions ?? []) > 1)
    {{-- During an open transition, switch between the current and incoming School Year (walkthrough F-085). --}}
    <nav class="flex flex-wrap items-center gap-x-4 gap-y-1" aria-label="School year">
        <span class="text-sm text-(--color-text-secondary)">School year</span>
        @foreach($yearOptions as $option)
            @php($isCurrent = $option['year']->is($schoolYear))
            <a href="{{ route($routeName, [...($routeParams ?? []), ...($option['year']->status === \App\Models\SchoolYear::STATUS_ACTIVE ? [] : ['school_year' => $option['year']->id])]) }}"
               @class(['view-tab', 'is-current' => $isCurrent])
               @if($isCurrent) aria-current="page" @endif>{{ $option['label'] }}</a>
        @endforeach
    </nav>
    @if($schoolYear?->status !== \App\Models\SchoolYear::STATUS_ACTIVE)
        <p class="card p-4 text-sm" role="note">Transition period: prepare the {{ $schoolYear->label }} roster here. Once the Adviser verifies it, the incoming President and Secretary take over officer authority.</p>
    @endif
@endif

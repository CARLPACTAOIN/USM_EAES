<x-layouts.app :title="$label.'s - Eventia'">
    <div class="admin-access-page">
        <x-page-header :title="$label.'s'" :description="'Manage '.strtolower($label).'s by '.strtolower($parentLabel).'.'">
            <x-slot:actions>
                <button type="button" class="btn btn-primary" onclick="document.getElementById('master-data-create').showModal()">New {{ $label }}</button>
            </x-slot:actions>
        </x-page-header>

        <nav class="flex flex-wrap gap-2" aria-label="Master data">
            @foreach(['departments' => 'Departments', 'programs' => 'Programs'] as $key => $title)
                <a href="{{ route("dashboard.$key.workspace.index") }}" class="btn {{ $resource === $key ? 'btn-primary' : 'btn-secondary' }}" @if($resource === $key) aria-current="page" @endif>{{ $title }}</a>
            @endforeach
        </nav>

        <section class="card admin-access-table-card" aria-label="{{ $label }} list">
            <div class="admin-access-record-list">
                @forelse($records as $record)
                    <article class="admin-access-record-row">
                        <div class="grid min-w-0 grid-cols-[minmax(0,1fr)_4.5rem] items-start gap-x-3">
                            <div class="min-w-0">
                                <h2 class="break-words font-semibold">{{ $record->name }}</h2>
                                <span class="admin-access-muted-line">{{ $record->code }}</span>
                            </div>
                            <span class="admin-access-type-pill justify-self-start">{{ ucfirst($record->status) }}</span>
                        </div>
                        <div class="admin-access-record-detail">
                            <div>
                                <span class="admin-access-detail-label">{{ $parentLabel }}</span>
                                <span class="admin-access-muted-line">{{ $record->$parentRelation?->name }}</span>
                            </div>
                        </div>
                        <div class="admin-access-record-actions">
                            <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('master-data-{{ $record->id }}').showModal()">Edit</button>
                        </div>
                    </article>
                @empty
                    <div class="empty-state py-8">
                        <p class="empty-state-title">No {{ strtolower($label) }}s yet</p>
                    </div>
                @endforelse
            </div>
        </section>

        @include('dashboard.master-data.form', ['record' => null])
        @foreach($records as $record)
            @include('dashboard.master-data.form')
        @endforeach
    </div>
</x-layouts.app>

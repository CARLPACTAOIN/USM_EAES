<x-layouts.app :title="'Academic structure — Eventia'">
    @php
        $failedEditRecord = $errors->any()
            ? $records->first(fn ($record) => old('form_id') === 'master-data-'.$record->id)
            : null;
        $editData = fn ($record) => [
            'action' => route("dashboard.$resource.workspace.update", $record),
            'formId' => 'master-data-'.$record->id,
            'subject' => $record->name,
            'name' => $record->name,
            'code' => $record->code,
            'parent' => $record->$parentKey,
            'parentName' => $record->$parentRelation?->name,
            'status' => $record->status,
        ];
        $initialEdit = $failedEditRecord ? array_replace($editData($failedEditRecord), [
            'name' => old('name'),
            'code' => old('code'),
            'parent' => $resource === 'programs' ? $failedEditRecord->$parentKey : old($parentKey),
            'status' => old('status'),
        ]) : [];
    @endphp

    <div class="admin-access-page" x-data="{ edit: @js((object) $initialEdit), showEditErrors: @js((bool) $failedEditRecord) }">
        <x-page-header title="Academic structure" :description="'Manage '.strtolower($label).'s by '.strtolower($parentLabel).'.'">
            <x-slot:actions>
                <button type="button" class="btn btn-primary" data-modal-open="master-data-create">New {{ strtolower($label) }}</button>
            </x-slot:actions>
        </x-page-header>

        <nav class="flex flex-wrap gap-2" aria-label="Academic structure">
            @foreach(['departments' => 'Departments', 'programs' => 'Programs'] as $key => $title)
                <a href="{{ route("dashboard.$key.workspace.index") }}" class="view-tab {{ $resource === $key ? 'is-current' : '' }}" @if($resource === $key) aria-current="page" @endif>{{ $title }}</a>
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
                            <button type="button" class="btn btn-secondary btn-sm"
                                    data-record="{{ json_encode($editData($record), JSON_THROW_ON_ERROR) }}"
                                    x-on:click="
                                        edit = JSON.parse($el.dataset.record);
                                        showEditErrors = false;
                                        $nextTick(() => {
                                            $refs.editParent?.dispatchEvent(new Event('change', { bubbles: true }));
                                            $dispatch('open-modal', { id: 'master-data-edit' });
                                        });
                                    ">Edit</button>
                        </div>
                    </article>
                @empty
                    <div class="empty-state py-8">
                        <p class="empty-state-title">No {{ strtolower($label) }}s yet</p>
                        <p class="empty-state-description">Records appear here when you add a {{ strtolower($label) }}.</p>
                    </div>
                @endforelse
            </div>
        </section>

        @include('dashboard.master-data.form', ['editing' => false])
        @if($records->isNotEmpty())
            @include('dashboard.master-data.form', ['editing' => true])
        @endif
    </div>
</x-layouts.app>

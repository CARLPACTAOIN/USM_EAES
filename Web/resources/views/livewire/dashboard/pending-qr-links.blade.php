<div>
    @if($notice)
        <div class="mb-4 rounded-lg border px-4 py-3 text-sm font-medium" style="background-color: var(--color-success-light); border-color: var(--color-success); color: var(--color-success);" role="status">
            {{ $notice }}
        </div>
    @endif

    @if($errorNotice)
        <div class="mb-4 rounded-lg border px-4 py-3 text-sm font-medium" style="background-color: var(--color-destructive-light); border-color: var(--color-destructive); color: var(--color-destructive);" role="alert">
            {{ $errorNotice }}
        </div>
    @endif

    <div class="card overflow-hidden">
        <div class="p-4 border-b border-(--color-border) bg-(--color-surface-raised)">
            <div class="flex flex-wrap gap-2 mb-4" role="group" aria-label="Link status">
                @foreach($statusLabels as $value => $label)
                    <button type="button"
                            wire:click="$set('status', '{{ $value }}')"
                            aria-pressed="{{ $selectedStatus === $value ? 'true' : 'false' }}"
                            @class(['view-tab', 'is-current' => $selectedStatus === $value])>{{ $label }}</button>
                @endforeach
            </div>
            <form wire:submit.prevent="$refresh">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <div class="md:col-span-2">
                        <label for="pending-qr-search" class="sr-only">Search unlinked scans by QR value, event, or organization</label>
                        <input id="pending-qr-search"
                               type="search"
                               wire:model.live.debounce.400ms="search"
                               class="form-input"
                               placeholder="QR value, event, or org">
                    </div>
                    <div>
                        <label for="pending-qr-source" class="sr-only">Scan source</label>
                        <select id="pending-qr-source" wire:model.live="source" class="form-input form-select">
                            <option value="">All sources</option>
                            <option value="scan">QR scans</option>
                            <option value="manual">Manual IDs</option>
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        @if($selectedStatus !== 'pending' || $search !== '' || $source !== '')
                            <button type="button" wire:click="clearFilters" wire:loading.attr="disabled" class="btn btn-secondary btn-sm">Clear filters</button>
                        @endif
                        <button type="submit" wire:loading.attr="disabled" class="btn btn-primary btn-sm">
                            <span wire:loading.remove wire:target="search,source,clearFilters">Filter</span>
                            <span wire:loading wire:target="search,source,clearFilters">Filtering...</span>
                        </button>
                    </div>
                </div>
                @if($selectedStatus === 'pending' && $pendingLinks->total() > 0)
                    <div class="flex flex-wrap items-end gap-3 mt-3">
                        <button type="button" wire:click="matchRegistered" wire:loading.attr="disabled" wire:target="matchRegistered" class="btn btn-secondary btn-sm">Match registered students</button>
                        @if($selectedLinks !== [])
                            <div>
                                <label for="bulk-flag-notes" class="form-label text-xs">Reason for flagging (optional)</label>
                                <input id="bulk-flag-notes" type="text" maxlength="1000" wire:model="bulkFlagNotes" class="form-input text-sm">
                            </div>
                            <button type="button" wire:click="flagSelected" wire:loading.attr="disabled" wire:target="flagSelected" class="btn btn-destructive btn-sm">Flag {{ count($selectedLinks) }} selected</button>
                        @endif
                    </div>
                    @error('selectedLinks') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                    @error('bulkFlagNotes') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                @endif
                <div class="flex flex-wrap items-center justify-between gap-3 mt-3">
                    <p class="text-xs text-(--color-text-tertiary) font-data">
                        Showing {{ $pendingLinks->firstItem() ?? 0 }}-{{ $pendingLinks->lastItem() ?? 0 }} of {{ $pendingLinks->total() }}
                    </p>
                    @if($selectedStatus === 'pending')
                        <p class="text-xs text-(--color-text-secondary)">
                            An event is completed once its unlinked scans are resolved or flagged, or {{ $reviewDays }} days after it ends. Scans still pending then can be resolved later.
                        </p>
                    @elseif($selectedStatus === 'flagged')
                        <p class="text-xs text-(--color-text-secondary)">
                            Flagged scans are not counted as attendance. Unflag a scan to return it to Pending.
                        </p>
                    @endif
                </div>
            </form>
        </div>

        <div class="overflow-x-auto" wire:loading.delay.class="opacity-60" wire:target="status,search,source,clearFilters,resolveLink,flagLink,unflagLink">
            <table class="data-table">
                <thead>
                    <tr>
                        @if($selectedStatus === 'pending')
                            <th><span class="sr-only">Select</span></th>
                        @endif
                        <th>QR code value</th>
                        <th>Source</th>
                        <th>Event</th>
                        <th>Organization</th>
                        <th>Scans</th>
                        <th>Status</th>
                        @if($selectedStatus !== 'linked')
                            <th class="text-right">Actions</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($pendingLinks as $link)
                        <tr x-data="{ showResolve: false, showFlag: false }"
                            x-on:pending-qr-link-resolved.window="if ($event.detail.id === '{{ $link->id }}') showResolve = false"
                            x-on:pending-qr-link-flagged.window="if ($event.detail.id === '{{ $link->id }}') showFlag = false"
                            wire:key="pending-qr-row-{{ $link->id }}">
                            @if($selectedStatus === 'pending')
                                <td><input type="checkbox" value="{{ $link->id }}" wire:model.live="selectedLinks" aria-label="Select {{ $link->qr_code_value }}"></td>
                            @endif
                            <td>
                                <code class="font-data text-sm px-2 py-0.5 rounded" style="background-color: var(--color-surface-overlay);">
                                    {{ Str::limit($link->qr_code_value, 24) }}
                                </code>
                            </td>
                            <td class="text-sm text-(--color-text-secondary)">
                                @if($link->rawScan?->manual_entry)
                                    <span class="badge badge-pending">Manual ID</span>
                                @else
                                    <span class="badge badge-approved">QR scan</span>
                                @endif
                            </td>
                            <td class="text-sm text-(--color-text-secondary)">{{ $link->event?->title ?? 'Unknown' }}</td>
                            <td class="text-sm text-(--color-text-secondary)">{{ $link->organization?->acronym ?? 'N/A' }}</td>
                            <td class="text-sm text-(--color-text-secondary)">
                                {{ $link->scan_count }}
                                @if($link->first_scanned_at)
                                    <span class="block text-xs">First: <time datetime="{{ $link->first_scanned_at->toIso8601String() }}">{{ $link->first_scanned_at->format('M j, Y g:i:s A') }}</time></span>
                                    <span class="block text-xs">Last: <time datetime="{{ $link->last_scanned_at->toIso8601String() }}">{{ $link->last_scanned_at->format('M j, Y g:i:s A') }}</time></span>
                                @endif
                            </td>
                            <td><span class="badge badge-{{ $link->status === 'resolved' ? 'approved' : 'pending' }}">{{ $statusLabels[$selectedStatus] }}</span></td>
                            @if($link->status === 'pending')
                            <td class="text-right min-w-80">
                                <div class="flex items-center justify-end gap-2">
                                    <button type="button"
                                            @click="showResolve = !showResolve; showFlag = false"
                                            class="btn btn-sm btn-primary"
                                            wire:loading.attr="disabled"
                                            wire:target="resolveLink('{{ $link->id }}')">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                        Resolve
                                    </button>
                                    <button type="button"
                                            @click="showFlag = !showFlag; showResolve = false"
                                            class="btn btn-sm btn-destructive"
                                            wire:loading.attr="disabled"
                                            wire:target="flagLink('{{ $link->id }}')">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 21v-4m0 0V5a2 2 0 012-2h6.5l1 1H21l-3 6 3 6h-8.5l-1-1H5a2 2 0 00-2 2zm9-13.5V9"/></svg>
                                        Flag
                                    </button>
                                </div>

                                <div x-show="showResolve" x-cloak x-transition.opacity.duration.150ms
                                     class="mt-3 p-3 rounded-lg text-left" style="background-color: var(--color-surface-raised); border: 1px solid var(--color-border);">
                                    <form wire:submit.prevent="resolveLink('{{ $link->id }}')">
                                        <div class="mb-2">
                                            <label for="resolve-student-{{ $link->id }}" class="form-label text-xs">Student</label>
                                            <div class="flex gap-2">
                                                <input id="resolve-student-{{ $link->id }}"
                                                       type="search"
                                                       autocomplete="off"
                                                       wire:model.live.debounce.300ms="studentSearch.{{ $link->id }}"
                                                       @if(filled($resolveStudentIds[$link->id] ?? null)) readonly @endif
                                                       class="form-input text-sm @error('resolveStudentIds.' . $link->id) form-input-error @enderror"
                                                       placeholder="Search name, student ID, or email"
                                                       aria-describedby="resolve-student-help-{{ $link->id }}"
                                                       @error('resolveStudentIds.' . $link->id) aria-invalid="true" @enderror>
                                                @if(filled($resolveStudentIds[$link->id] ?? null))
                                                    <button type="button" class="btn btn-sm btn-secondary" wire:click="clearStudent('{{ $link->id }}')">Change</button>
                                                @endif
                                            </div>
                                            @php($studentOptions = $this->studentOptions($link->id))
                                            @if($studentOptions !== [])
                                                <ul class="mt-1 rounded border text-sm" style="border-color: var(--color-border);" aria-label="Matching students">
                                                    @foreach($studentOptions as $option)
                                                        <li><button type="button" class="w-full px-2 py-1.5 text-left hover:bg-(--color-surface-muted)" wire:click="selectStudent('{{ $link->id }}', '{{ $option['id'] }}')">{{ $option['label'] }}</button></li>
                                                    @endforeach
                                                </ul>
                                            @elseif(mb_strlen(trim($studentSearch[$link->id] ?? '')) >= 2 && blank($resolveStudentIds[$link->id] ?? null))
                                                <p class="form-helper">No matching student in this event's audience.</p>
                                            @endif
                                            @error('resolveStudentIds.' . $link->id) <p class="form-error" role="alert">{{ $message }}</p> @enderror
                                            <p id="resolve-student-help-{{ $link->id }}" class="form-helper">Only students in this event's audience are listed.</p>
                                        </div>
                                        <div class="mb-3">
                                            <label for="resolve-notes-{{ $link->id }}" class="form-label text-xs">Notes</label>
                                            <input id="resolve-notes-{{ $link->id }}"
                                                   type="text"
                                                   wire:model="resolveNotes.{{ $link->id }}"
                                                   class="form-input text-sm @error('resolveNotes.' . $link->id) form-input-error @enderror"
                                                   placeholder="Optional resolution notes"
                                                   maxlength="1000">
                                            @error('resolveNotes.' . $link->id) <p class="form-error" role="alert">{{ $message }}</p> @enderror
                                        </div>
                                        <div class="flex flex-wrap gap-2">
                                            <button type="submit"
                                                    wire:loading.attr="disabled"
                                                    wire:target="resolveLink('{{ $link->id }}')"
                                                    class="btn btn-sm btn-primary">
                                                <span wire:loading.remove wire:target="resolveLink('{{ $link->id }}')">Confirm resolve</span>
                                                <span wire:loading wire:target="resolveLink('{{ $link->id }}')">Resolving...</span>
                                            </button>
                                            <button type="button" @click="showResolve = false" class="btn btn-sm btn-secondary">Cancel</button>
                                        </div>
                                    </form>
                                </div>

                                <div x-show="showFlag" x-cloak x-transition.opacity.duration.150ms
                                     class="mt-3 p-3 rounded-lg text-left" style="background-color: var(--color-surface-raised); border: 1px solid var(--color-border);">
                                    <form wire:submit.prevent="flagLink('{{ $link->id }}')">
                                        <div class="mb-3">
                                            <label for="flag-notes-{{ $link->id }}" class="form-label text-xs">Reason</label>
                                            <input id="flag-notes-{{ $link->id }}"
                                                   type="text"
                                                   wire:model="flagNotes.{{ $link->id }}"
                                                   class="form-input text-sm @error('flagNotes.' . $link->id) form-input-error @enderror"
                                                   placeholder="Optional reason"
                                                   maxlength="1000">
                                            @error('flagNotes.' . $link->id) <p class="form-error" role="alert">{{ $message }}</p> @enderror
                                            <p class="form-helper">Flag only when the QR value does not belong to an accredited participant.</p>
                                        </div>
                                        <div class="flex flex-wrap gap-2">
                                            <button type="submit"
                                                    wire:loading.attr="disabled"
                                                    wire:target="flagLink('{{ $link->id }}')"
                                                    class="btn btn-sm btn-destructive">
                                                <span wire:loading.remove wire:target="flagLink('{{ $link->id }}')">Confirm flag</span>
                                                <span wire:loading wire:target="flagLink('{{ $link->id }}')">Flagging...</span>
                                            </button>
                                            <button type="button" @click="showFlag = false" class="btn btn-sm btn-secondary">Cancel</button>
                                        </div>
                                    </form>
                                </div>
                            </td>
                            @elseif($link->status === 'flagged')
                            <td class="text-right">
                                <button type="button"
                                        wire:click="unflagLink('{{ $link->id }}')"
                                        wire:loading.attr="disabled"
                                        wire:target="unflagLink('{{ $link->id }}')"
                                        class="btn btn-sm btn-secondary">
                                    <span wire:loading.remove wire:target="unflagLink('{{ $link->id }}')">Unflag</span>
                                    <span wire:loading wire:target="unflagLink('{{ $link->id }}')">Unflagging...</span>
                                </button>
                            </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ ['linked' => 6, 'flagged' => 7, 'pending' => 8][$selectedStatus] }}">
                                <div class="empty-state py-8">
                                    <svg class="empty-state-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    <p class="empty-state-title">No {{ strtolower($statusLabels[$selectedStatus]) }} scans</p>
                                    @if($search !== '' || $source !== '')
                                        <p class="empty-state-description">No scans match the current filters.</p>
                                    @endif
                                    <p class="empty-state-description">{{ match ($selectedStatus) {
                                        'linked' => 'Scans appear here after an administrator links them to a student.',
                                        'flagged' => 'Scans appear here after an administrator flags them as not belonging to a participant.',
                                        default => 'Scans appear here when Eventia cannot link them to a student.',
                                    } }}</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($pendingLinks->hasPages())
            <div class="card-footer">
                {{ $pendingLinks->links() }}
            </div>
        @endif
    </div>
</div>

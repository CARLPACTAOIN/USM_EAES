<div @if($live) wire:poll.60s.visible @endif>
    @if($live)
        <section class="mb-6" aria-labelledby="event-today-{{ $event->id }}">
            <h4 id="event-today-{{ $event->id }}" class="mb-2 font-semibold">Scanning today</h4>
            <dl class="metric-strip">
                <div>
                    <dt class="stat-label">Phones in contact</dt>
                    <dd class="stat-value">{{ $live['recent'] }} of {{ $live['phones'] }}</dd>
                    <dd class="text-sm text-(--color-text-secondary)">In the last {{ $this::RECENT_CONTACT_MINUTES }} minutes</dd>
                </div>
                <div>
                    <dt class="stat-label">Last contact</dt>
                    <dd class="stat-value">{{ $live['last_contact']?->format('g:i A') ?? 'None yet' }}</dd>
                    @if($live['last_contact'])<dd class="text-sm text-(--color-text-secondary)">{{ $live['last_contact']->format('M j') }}</dd>@endif
                </div>
                <div>
                    <dt class="stat-label">Scans processing</dt>
                    <dd class="stat-value">{{ number_format($live['processing']) }}</dd>
                    <dd class="text-sm text-(--color-text-secondary)">Received, not yet recorded</dd>
                </div>
                <div>
                    <dt class="stat-label">Unlinked codes</dt>
                    <dd class="stat-value">{{ number_format($live['unlinked']) }}</dd>
                    <dd class="text-sm text-(--color-text-secondary)">Not matched to a person</dd>
                </div>
            </dl>
            <p class="mt-2 text-sm text-(--color-text-secondary)">Updates every minute. Scans still on a phone appear here after it uploads them.</p>
        </section>
    @endif
    @if($readiness)
        <section class="mb-6" aria-labelledby="event-ready-{{ $event->id }}">
            <h4 id="event-ready-{{ $event->id }}" class="mb-2 font-semibold">Ready to scan</h4>
            <dl class="metric-strip">
                <div>
                    <dt class="stat-label">Scanners assigned</dt>
                    <dd class="stat-value">{{ $readiness['scanners'] }}</dd>
                    @if($readiness['scanners'] === 0)<dd class="text-sm text-(--color-warning)">Assign at least one below</dd>@endif
                </div>
                <div>
                    <dt class="stat-label">Phones with the roster</dt>
                    <dd class="stat-value">{{ $readiness['phones'] }} of {{ $readiness['scanners'] }}</dd>
                    @if($readiness['phones'] < $readiness['scanners'])<dd class="text-sm text-(--color-warning)">Ask each scanner to open the event in the app while online</dd>@endif
                </div>
                @if($readiness['registered'] !== null)
                    <div>
                        <dt class="stat-label">Members who can be scanned</dt>
                        <dd class="stat-value">{{ number_format($readiness['registered']) }}</dd>
                        <dd class="text-sm text-(--color-text-secondary)">Compare with your member list. Students without a completed profile are not counted.</dd>
                    </div>
                @endif
            </dl>
        </section>
    @endif
    <div class="proposal-modal-body min-w-0 grid-cols-1 space-y-4">
        <section class="proposal-modal-section min-w-0">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h3 class="font-semibold text-sm text-(--color-text-primary)">Assigned scanners</h3>
                    <p class="text-xs text-(--color-text-tertiary)">Only active assignments can activate scanner mode in the mobile app.</p>
                </div>
                <div wire:loading class="rounded-full border border-(--color-border) px-3 py-1 text-xs font-semibold text-(--color-text-tertiary)">
                    Updating...
                </div>
            </div>

            @if($event->pending_venue_amendment_reason)
                <p class="text-sm text-(--color-warning)">Scanning stays locked until OSA approves the replacement permit.</p>
            @endif

            @if($notice)
                <div class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm font-medium text-emerald-800" role="status">
                    {{ $notice }}
                </div>
            @endif

            @if($errorNotice)
                <div class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm font-medium text-red-700" role="alert">
                    {{ $errorNotice }}
                </div>
            @endif

            @if($canAssignScanners && $event->status === 'approved')
                <form wire:submit="assignScanners" class="scanner-form">
                    @unless($event->isInternal())
                    <div>
                        <label for="scanner-scope-{{ $event->id }}" class="form-label">Participating organization</label>
                        <select
                            id="scanner-scope-{{ $event->id }}"
                            class="form-input form-select text-sm"
                            required
                            wire:model.live="scopeId"
                            wire:change="setScope($event.target.value)"
                        >
                            <option value="">Participating organization</option>
                            @foreach($scannerScopes as $scope)
                                <option value="{{ $scope->id }}">{{ $scope->displayName() }} · {{ ucwords(str_replace('_', ' ', $scope->capture_mode)) }}</option>
                            @endforeach
                        </select>
                        @error('scopeId') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    @endunless
                    <div class="relative" x-data="{ scannerSearchFocused: false }">
                        <label for="scanner-search-{{ $event->id }}" class="form-label">Search eligible scanner</label>
                        <input
                            id="scanner-search-{{ $event->id }}"
                            type="search"
                            class="form-input text-sm"
                            placeholder="Search and add scanners"
                            autocomplete="off"
                            wire:model.live.debounce.300ms="scannerQuery"
                            x-on:focus="scannerSearchFocused = true"
                            x-on:blur="setTimeout(() => scannerSearchFocused = false, 150)"
                            x-on:keydown.escape="scannerSearchFocused = false"
                            @disabled(!$scopeId)
                        >
                        @if($scopeId && $eligibleScannerUsers->isNotEmpty())
                            <div x-show="scannerSearchFocused"
                                 x-cloak
                                 class="absolute z-30 mt-1 max-h-56 w-full overflow-auto rounded-lg border border-(--color-border) bg-(--color-surface) shadow-lg">
                                @foreach($eligibleScannerUsers as $scanner)
                                    <button
                                        wire:key="eligible-scanner-{{ $scanner->id }}"
                                        type="button"
                                        class="block w-full px-3 py-2 text-left text-sm hover:bg-(--color-surface-muted) focus:bg-(--color-surface-muted) focus:outline-none"
                                        wire:click="addScanner('{{ $scanner->id }}')"
                                        wire:loading.attr="disabled"
                                    >
                                        <span class="block font-medium text-(--color-text-primary)">{{ $scanner->name }}</span>
                                        <span class="block text-xs text-(--color-text-tertiary)">
                                            {{ $scanner->student_id_number ?: $scanner->employeeRosterEntry?->employee_id ?: $scanner->email }}
                                            · {{ $scanner->email }}
                                            · {{ $scanner->organization?->acronym ?: $scanner->organization?->name ?: $scanner->activeOrganizationMemberships->map(fn ($membership) => $membership->organization?->acronym ?: $membership->organization?->name)->filter()->unique()->join(', ') ?: 'No scope' }}
                                        </span>
                                    </button>
                                @endforeach
                            </div>
                        @elseif($scopeId && strlen(trim($scannerQuery)) > 0)
                            <p x-show="scannerSearchFocused" x-cloak class="mt-1 text-xs text-(--color-text-tertiary)">No eligible scanner matches your search.</p>
                        @endif
                        <p wire:loading wire:target="scannerQuery" class="mt-1 text-xs text-(--color-text-tertiary)">Searching eligible scanners...</p>
                        @error('scannerQuery') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        @error('selectedScannerIds') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div><label for="scanner-label-{{ $event->id }}" class="form-label">Post or gate</label>
<input id="scanner-label-{{ $event->id }}" type="text" wire:model="label" class="form-input text-sm" placeholder="Main Gate, Gym Entrance"></div>

                    <button type="submit" class="btn btn-primary whitespace-nowrap" wire:loading.attr="disabled" wire:target="assignScanners">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        <span wire:loading.remove wire:target="assignScanners">{{ count($selectedScannerIds) > 1 ? 'Assign ' . count($selectedScannerIds) : 'Assign' }}</span>
                        <span wire:loading wire:target="assignScanners">Assigning...</span>
                    </button>

                    @if($selectedScanners->isNotEmpty())
                        <div class="rounded-lg border border-(--color-border) bg-(--color-surface-muted) p-3 scanner-selected">
                            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p class="text-xs font-semibold text-(--color-text-tertiary)">Selected scanners</p>
                                    <p class="text-sm font-medium text-(--color-text-primary)">{{ $selectedScanners->count() }} {{ $selectedScanners->count() === 1 ? 'account ready to assign' : 'accounts ready to assign' }}</p>
                                </div>
                                <button type="button" class="text-xs font-medium text-(--color-text-tertiary) hover:text-red-600 focus:outline-none" wire:click="clearSelected">
                                    Clear selection
                                </button>
                            </div>
                            <div class="mt-3 grid max-h-36 gap-2 overflow-auto pr-1 sm:grid-cols-2 xl:grid-cols-3">
                                @foreach($selectedScanners as $scanner)
                                    <div class="flex min-w-0 items-center justify-between gap-3 rounded-md border border-(--color-border) bg-(--color-surface) px-3 py-2" wire:key="selected-scanner-{{ $scanner->id }}">
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-medium text-(--color-text-primary)">{{ $scanner->name }}</p>
                                            <p class="truncate text-xs text-(--color-text-tertiary)">{{ $scanner->student_id_number ?: $scanner->email }} · {{ $scanner->organization?->acronym ?: $scanner->organization?->name ?: 'No scope' }}</p>
                                        </div>
                                        <button type="button" class="grid h-7 w-7 shrink-0 place-items-center rounded-full text-(--color-text-tertiary) hover:bg-red-50 hover:text-red-600 focus:outline-none focus:ring-2 focus:ring-red-200" wire:click="removeScanner('{{ $scanner->id }}')" aria-label="Remove {{ $scanner->name }}">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </form>

                @if($scannerScopes->isEmpty())
                    <p class="mt-2 text-xs text-(--color-warning)">No approved participating organization is available for scanner assignment.</p>
                @endif
            @endif

            <div class="mt-4 space-y-3">
                @forelse($event->scannerAssignments as $assignment)
                    <div class="rounded-lg border border-(--color-border) bg-(--color-surface-raised) p-3" wire:key="assignment-{{ $assignment->id }}">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <p class="text-sm font-semibold text-(--color-text-primary)">{{ $assignment->scannerUser?->name ?? 'Unknown scanner' }}</p>
                                <p class="text-xs text-(--color-text-tertiary)">
                                    {{ $assignment->label ?: 'Event scanner' }} · {{ $assignment->scannerUser?->email }}
                                </p>
                                <div class="mt-2 grid gap-1 text-xs text-(--color-text-secondary)">
                                    <span>Organization: {{ $assignment->participationScope?->displayName() ?? 'N/A' }}</span>
                                    <span>Assigned by: {{ $assignment->assignedBy?->name ?? 'Unknown admin' }}</span>
                                    <span>Last activated: {{ $assignment->last_activated_at?->diffForHumans() ?? 'Never' }}</span>
                                    <span>Expires: {{ $assignment->expires_at?->format('M d, Y g:i A') ?? 'Not set' }}</span>
                                </div>
                            </div>
                            <div class="text-left sm:text-right">
                                @if($event->pending_venue_amendment_reason && $assignment->status === 'active')
                                    <span class="badge badge-pending">Scanning locked</span>
                                @else
                                    <span class="badge badge-{{ str_replace('_', '-', $assignment->status) }}">{{ match ($assignment->closure_kind) {
                                        'routine' => 'Closed for new scans',
                                        'security' => 'Security revoked',
                                        'legacy_unresolved' => 'Review required',
                                        default => ucfirst($assignment->status),
                                    } }}</span>
                                @endif
                                <div class="mt-2 text-xs text-(--color-text-tertiary)">
                                    {{ $assignment->active_sessions_count }} {{ Str::plural('active session', $assignment->active_sessions_count) }}
                                </div>
                                @if($assignment->closure_kind === 'legacy_unresolved' && $canAssignScanners)
                                    <div class="mt-3 space-y-2 text-left">
                                        <p class="text-xs text-(--color-warning)">Upload blocked until this historical closure is reviewed.</p>
                                        <label class="text-xs" for="assignment-review-{{ $assignment->id }}">Review reason</label>
                                        <input id="assignment-review-{{ $assignment->id }}" type="text" maxlength="500" wire:model="reviewReason" class="w-full rounded border p-2 text-sm">
                                        @error('reviewReason') <p class="text-xs text-(--color-error)">{{ $message }}</p> @enderror
                                        <button type="button" class="btn btn-sm" wire:click="reviewLegacyAssignment('{{ $assignment->id }}', 'routine')">Mark routine closure</button>
                                        <button type="button" class="btn btn-sm btn-destructive" wire:click="reviewLegacyAssignment('{{ $assignment->id }}', 'security')">Mark security revocation</button>
                                    </div>
                                @endif
                                @if($assignment->status === 'active' && $canAssignScanners)
                                    <button type="button" class="btn btn-sm mt-3" x-on:click="eventiaConfirm({ title: 'Close this assignment for new scans?', message: 'This ends new captures for this assignment. Eligible scans captured before closure can still upload.', action: 'Close for new scans' }).then((ok) => ok && $wire.closeAssignment('{{ $assignment->id }}'))" wire:loading.attr="disabled" wire:target="closeAssignment">
                                        Close for new scans
                                    </button>
                                @endif
                                @if($assignment->closure_kind !== 'security' && $canAssignScanners)
                                    <button type="button" class="btn btn-sm btn-destructive mt-3" wire:click="revokeAssignment('{{ $assignment->id }}')" wire:loading.attr="disabled" wire:target="revokeAssignment">
                                        <span wire:loading.remove wire:target="revokeAssignment">Revoke assignment</span>
                                        <span wire:loading wire:target="revokeAssignment">Revoking...</span>
                                    </button>
                                @elseif($assignment->status !== 'active')
                                    <p class="mt-2 text-xs text-(--color-text-tertiary)">New activation is blocked for this assignment.</p>
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="rounded-lg border border-dashed border-(--color-border) bg-(--color-surface-muted) p-4">
                        <p class="text-sm font-medium text-(--color-text-primary)">No assigned scanners yet</p>
                        <p class="mt-1 text-xs text-(--color-text-tertiary)">Assign a completed institutional student profile to let them log in and activate this event in the mobile scanner app.</p>
                    </div>
                @endforelse
            </div>
        </section>

        <section class="proposal-modal-section min-w-0">
            <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h3 class="text-sm font-semibold text-(--color-text-primary)">Scanner activity</h3>
                    <p class="text-xs text-(--color-text-secondary)">Scans waiting to upload are visible in the scanner app.</p>
                </div>
                <button type="button" class="btn btn-sm btn-secondary" wire:click="$refresh" wire:loading.attr="disabled">Refresh activity</button>
            </div>
            <p class="mb-3 text-sm text-(--color-text-secondary)">
                <strong>Sync deadline</strong>
                @if($syncDeadline)
                    <time datetime="{{ $syncDeadline->toIso8601String() }}">{{ $syncDeadline->format('M j, Y g:i A') }} (UTC{{ $syncDeadline->format('P') }})</time>
                @else
                    <span>Waiting for a scheduled session</span>
                @endif
            </p>
            <div class="space-y-3">
                @forelse($event->scannerSessions as $session)
                    <div class="rounded-lg border border-(--color-border) bg-(--color-surface-raised) p-3" wire:key="session-{{ $session->id }}">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <p class="text-sm font-semibold text-(--color-text-primary)">{{ $session->label ?: 'Scanner session' }}</p>
                                <p class="text-xs text-(--color-text-tertiary)">
                                    {{ $session->scannerUser?->name ?? 'Unassigned scanner' }}
                                    @if($session->assignment_id)
                                        · Assignment-backed
                                    @endif
                                </p>
                                <div class="mt-2 grid gap-1 text-xs text-(--color-text-secondary)">
                                    <span>Organization: {{ ($session->participationScope ?? $session->assignment?->participationScope)?->displayName() ?? 'Event' }}</span>
                                    <span>
                                        Last server contact
                                        @if($session->last_seen_at)
                                            <time datetime="{{ $session->last_seen_at->toIso8601String() }}">{{ $session->last_seen_at->format('M j, Y g:i A') }}</time>
                                        @else
                                            <span>Unknown</span>
                                        @endif
                                    </span>
                                    <span class="font-semibold">{{ $session->received_scans_count }} {{ Str::plural('scan', $session->received_scans_count) }} received</span>
                                    @if($session->processing_scans_count)
                                        <span>{{ $session->processing_scans_count }} awaiting server processing</span>
                                    @endif
                                    @if($session->unlinked_codes_count)
                                        <span>{{ $session->unlinked_codes_count }} awaiting QR link</span>
                                    @endif
                                </div>
                            </div>
                            <div class="text-left sm:text-right">
                                <span class="text-sm font-semibold text-(--color-text-primary)">{{ $uploadStates[$session->id][0] }}</span>
                                @if($uploadStates[$session->id][1])
                                    <p class="mt-1 max-w-xs text-xs text-(--color-text-secondary)">{{ $uploadStates[$session->id][1] }}</p>
                                @endif
                                <button type="button" class="btn btn-sm btn-secondary mt-3" aria-expanded="{{ $receiptSessionId === $session->id ? 'true' : 'false' }}" aria-controls="scanner-receipts-{{ $session->id }}" wire:click="showSessionReceipts('{{ $session->id }}')">
                                    {{ $receiptSessionId === $session->id ? 'Hide receipts' : 'Review confirmed receipts' }}
                                </button>
                                @if($session->status === 'active' && $canAssignScanners)
                                    <button type="button" class="btn btn-sm mt-3" x-on:click="eventiaConfirm({ title: 'Close this session for new scans?', message: 'This ends new captures for this session. Eligible scans captured before closure can still upload.', action: 'Close for new scans' }).then((ok) => ok && $wire.closeSession('{{ $session->id }}'))" wire:loading.attr="disabled" wire:target="closeSession">Close for new scans</button>
                                @endif
                                @if($session->closure_kind === 'legacy_unresolved' && $canAssignScanners)
                                    <div class="mt-3 space-y-2 text-left">
                                        <p class="text-xs text-(--color-warning)">Upload blocked until this historical session is reviewed. Review its assignment first.</p>
                                        <label class="text-xs" for="session-review-{{ $session->id }}">Review reason</label>
                                        <input id="session-review-{{ $session->id }}" type="text" maxlength="500" wire:model="reviewReason" class="w-full rounded border p-2 text-sm">
                                        @error('reviewReason') <p class="text-xs text-(--color-error)">{{ $message }}</p> @enderror
                                        <button type="button" class="btn btn-sm" wire:click="reviewLegacySession('{{ $session->id }}', 'routine')">Mark routine closure</button>
                                        <button type="button" class="btn btn-sm btn-destructive" wire:click="reviewLegacySession('{{ $session->id }}', 'security')">Mark security revocation</button>
                                    </div>
                                @endif
                                @if($session->closure_kind !== 'security' && $canAssignScanners)
                                    <button type="button" class="btn btn-sm btn-destructive mt-3" wire:click="revokeSession('{{ $session->id }}')" wire:loading.attr="disabled" wire:target="revokeSession">
                                        <span wire:loading.remove wire:target="revokeSession">Revoke</span>
                                        <span wire:loading wire:target="revokeSession">Revoking...</span>
                                    </button>
                                @endif
                            </div>
                        </div>
                        @if($receiptSessionId === $session->id && $receipts)
                            <div id="scanner-receipts-{{ $session->id }}" class="mt-3 space-y-2 border-t border-(--color-border) pt-3">
                                <h4 class="text-sm font-semibold text-(--color-text-primary)">Confirmed receipts</h4>
                                @if($receipts->isEmpty())
                                    <p class="text-xs text-(--color-text-secondary)">No scans were received for this device.</p>
                                @else
                                    <div class="overflow-x-auto">
                                        <table class="w-full text-left text-xs text-(--color-text-secondary)">
                                            <thead>
                                                <tr class="border-b border-(--color-border)">
                                                    <th scope="col" class="p-2">Scan key</th>
                                                    <th scope="col" class="p-2">Student</th>
                                                    <th scope="col" class="p-2">Type</th>
                                                    <th scope="col" class="p-2">Captured</th>
                                                    <th scope="col" class="p-2">Received</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($receipts as $receipt)
                                                    <tr class="border-b border-(--color-border)" wire:key="receipt-{{ $receipt->id }}">
                                                        <td class="max-w-48 break-all p-2 tabular-nums">{{ $receipt->dedup_key }}</td>
                                                        <td class="p-2">{{ $receipt->student?->name ?? 'Unlinked' }}</td>
                                                        <td class="whitespace-nowrap p-2">{{ $receipt->scan_type === 'time_in' ? 'Time-In' : 'Time-Out' }}</td>
                                                        <td class="whitespace-nowrap p-2">{{ $receipt->scanned_at->format('M j, g:i:s A') }}</td>
                                                        <td class="whitespace-nowrap p-2">{{ $receipt->server_received_at?->format('M j, g:i:s A') ?? 'Unknown' }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                    {{ $receipts->links() }}
                                @endif
                                @if($session->deviceLossIncident)
                                    <div class="rounded-lg bg-(--color-surface-muted) p-3 text-sm text-(--color-text-secondary)">
                                        <p class="font-semibold text-(--color-text-primary)">Device loss incident</p>
                                        <p>{{ $incidentOutcomes[$session->deviceLossIncident->details['outcome']] }}</p>
                                        <p>{{ $session->deviceLossIncident->details['confirmed_receipts_count'] }} confirmed at revocation · {{ $session->deviceLossIncident->created_at->format('M j, Y g:i A') }}</p>
                                    </div>
                                @elseif($session->assignment && ($session->event_participation_scope_id || $session->assignment->event_participation_scope_id) && $canAssignScanners)
                                    <form class="space-y-2 rounded-lg bg-(--color-surface-muted) p-3" wire:submit="reportLostDevice('{{ $session->id }}')">
                                        <h5 class="text-sm font-semibold text-(--color-text-primary)">Report device loss</h5>
                                        <p class="text-xs text-(--color-text-secondary)">Reporting device loss immediately blocks uploads from this session and preserves its confirmed receipts.</p>
                                        <label for="device-loss-outcome-{{ $session->id }}" class="block text-sm text-(--color-text-primary)">Incident outcome</label>
                                        <select id="device-loss-outcome-{{ $session->id }}" wire:model="incidentOutcome" class="form-input form-select text-sm" required>
                                            <option value="">Choose an outcome</option>
                                            @foreach($incidentOutcomes as $outcome => $label)
                                                <option value="{{ $outcome }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        @error('incidentOutcome') <p class="text-xs text-(--color-error)" role="alert">{{ $message }}</p> @enderror
                                        @if($event->event_domain === 'student_affairs')
                                            <p class="text-xs text-(--color-text-secondary)">Refer student-affairs disputes about missing evidence to OSA.</p>
                                        @endif
                                        <button type="submit" class="btn btn-sm btn-destructive" wire:loading.attr="disabled" wire:target="reportLostDevice">
                                            {{ $session->closure_kind === 'security' ? 'Record incident' : 'Revoke and record incident' }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-(--color-text-secondary)">No devices have activated for the organizations you manage.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>

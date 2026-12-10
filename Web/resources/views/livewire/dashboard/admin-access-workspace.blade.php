<div>
    @if($notice)
        <div class="callout callout-success" role="status">
            {{ $notice }}
        </div>
    @endif

    @if($errorNotice)
        <div class="callout callout-error" role="alert">
            {{ $errorNotice }}
        </div>
    @endif

    <div class="events-nav-row flex-wrap" role="group" aria-label="Access and appointments views">
        @foreach($tabs as $tab => $label)
            <button type="button" wire:key="access-tab-{{ $tab }}" wire:click="setTab('{{ $tab }}')" wire:loading.attr="disabled" wire:target="setTab"
                    aria-pressed="{{ $activeTab === $tab ? 'true' : 'false' }}" @class(['view-tab', 'is-current' => $activeTab === $tab])>{{ $label }}</button>
        @endforeach
    </div>

    <div class="card admin-access-table-card overflow-hidden relative">
        <div wire:loading.delay.class="opacity-60" wire:target="setTab,clearAssignmentFilters,clearOverrideFilters,clearAuditFilters,expireAssignment,revokeAssignment,assignSearch,assignRole,assignStatus,assignTerm,overrideSearch,overrideAction,overrideStatus,auditSearch,auditAction,auditFrom,auditTo">
            @if(in_array($activeTab, ['organization-admins', 'approvers', 'osa-staff'], true))
                <div>
                    <div class="admin-access-section-header flex-wrap">
                        <div>
                            <h2 class="font-semibold text-(--color-text-primary)">{{ $tabs[$activeTab] }}</h2>
                            <p class="text-sm text-(--color-text-secondary) mt-0.5">
                                @switch($activeTab)
                                    @case('organization-admins') Organization admins manage events and related operations within their assigned scope. @break
                                    @case('approvers') Approvers review proposals or venues when assigned to the relevant approval task. @break
                                    @case('osa-staff') OSA staff oversee university-wide event governance, assignments, and approval decisions. @break
                                @endswitch
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @switch($activeTab)
                                @case('organization-admins')
                                    <button type="button" x-data @click="$dispatch('assignment-mode', false)" data-modal-open="assign-admin-modal" class="btn btn-primary">Assign admin</button>
                                    @break
                                @case('approvers')
                                    <button type="button" data-modal-open="appointment-modal" class="btn btn-primary">Appoint approver</button>
                                    <button type="button" x-data @click="$dispatch('assignment-mode', true)" data-modal-open="assign-admin-modal" class="btn btn-secondary">Assign venue custodian</button>
                                    @break
                                @case('osa-staff')
                                    <button type="button" data-modal-open="osa-appointment-modal" class="btn btn-primary">Add OSA staff</button>
                                    @break
                            @endswitch
                        </div>
                    </div>

                    <form wire:submit.prevent="$refresh" class="p-4 border-b border-(--color-border) bg-(--color-surface-raised)">
                        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                            <div class="sm:col-span-2">
                                <label for="assign-search" class="sr-only">Search people or scope</label>
                                <input type="search"
                                       id="assign-search"
                                       wire:model.live.debounce.400ms="assignSearch"
                                       placeholder="Search name, email, or scope"
                                       class="form-input">
                            </div>
                            @if($activeTab !== 'osa-staff')
                                <div>
                                    <label for="assign-role" class="sr-only">Role</label>
                                    <select id="assign-role" wire:model.live="assignRole" class="form-input form-select">
                                        <option value="">All roles</option>
                                        @foreach($adminRoles as $roleOption)
                                            <option value="{{ $roleOption }}">{{ $roleOption }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            <div>
                                <label for="assign-status" class="sr-only">Status</label>
                                <select id="assign-status" wire:model.live="assignStatus" class="form-input form-select">
                                    <option value="">All statuses</option>
                                    <option value="active">Active</option>
                                    <option value="expired">Expired</option>
                                    <option value="revoked">Revoked</option>
                                </select>
                            </div>
                            <div>
                                <label for="assign-term" class="sr-only">Term</label>
                                <select id="assign-term" wire:model.live="assignTerm" class="form-input form-select">
                                    <option value="">All terms</option>
                                    <option value="current">Current term</option>
                                    <option value="previous">Previous terms</option>
                                </select>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3 mt-3">
                            <p class="text-xs text-(--color-text-tertiary) font-data">
                                Showing {{ $assignments->firstItem() ?? 0 }}-{{ $assignments->lastItem() ?? 0 }} of {{ $assignments->total() }}
                            </p>
                            <div class="flex items-center gap-2">
                                @if($assignSearch !== '' || $assignRole !== '' || $assignStatus !== '' || $assignTerm !== '')
                                    <button type="button" wire:click="clearAssignmentFilters" class="btn btn-secondary btn-sm">Clear filters</button>
                                @endif
                                <span class="loading-note" wire:loading.delay role="status">Updating</span>
                            </div>
                        </div>
                    </form>

                    <div class="admin-access-record-list">
                        @forelse($assignments as $assignment)
                            @include('dashboard.admin-users.partials.assignment-row')
                        @empty
                            <div class="empty-state py-8">
                                <p class="empty-state-title">No assignments found</p>
                                <p class="empty-state-description">Clear the filters or use the action above to add an assignment.</p>
                            </div>
                        @endforelse
                    </div>

                    @if($assignments->hasPages())
                        <div class="card-footer">{{ $assignments->links() }}</div>
                    @endif

                </div>
            @elseif($activeTab === 'overrides')
                <div>
                    <div class="admin-access-section-header flex-wrap">
                        <div>
                            <h2 class="font-semibold text-(--color-text-primary)">Overrides</h2>
                            <p class="text-xs text-(--color-text-secondary) mt-0.5">OSA can record an override to grant, replace, or revoke a role or lock a roster.</p>
                        </div>
                        <button type="button" data-modal-open="authority-override-modal" class="btn btn-primary">New override</button>
                    </div>

                    <form wire:submit.prevent="$refresh" class="p-4 border-b border-(--color-border) bg-(--color-surface-raised)">
                        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                            <div class="sm:col-span-2">
                                <label for="override-search" class="sr-only">Search overrides</label>
                                <input type="search"
                                       id="override-search"
                                       wire:model.live.debounce.400ms="overrideSearch"
                                       placeholder="Search action, user, role, scope, or reason"
                                       class="form-input">
                            </div>
                            <div>
                                <label for="override-action" class="sr-only">Override action</label>
                                <select id="override-action" wire:model.live="overrideAction" class="form-input form-select">
                                    <option value="">All actions</option>
                                    @foreach($overrideActions as $action)
                                        <option value="{{ $action }}">{{ str($action)->headline() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="override-status" class="sr-only">Override status</label>
                                <select id="override-status" wire:model.live="overrideStatus" class="form-input form-select">
                                    <option value="">All statuses</option>
                                    <option value="active">Active</option>
                                </select>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3 mt-3">
                            <p class="text-xs text-(--color-text-tertiary) font-data">
                                Showing {{ $overrides->firstItem() ?? 0 }}-{{ $overrides->lastItem() ?? 0 }} of {{ $overrides->total() }}
                            </p>
                            <div class="flex items-center gap-2">
                                @if($overrideSearch !== '' || $overrideAction !== '' || $overrideStatus !== '')
                                    <button type="button" wire:click="clearOverrideFilters" class="btn btn-secondary btn-sm">Clear filters</button>
                                @endif
                                <span class="loading-note" wire:loading.delay role="status">Updating</span>
                            </div>
                        </div>
                    </form>

                    <div class="admin-access-record-list">
                        @forelse($overrides as $override)
                            <article class="admin-access-record-row admin-access-audit-row" wire:key="override-row-{{ $override->id }}">
                                <div class="admin-access-record-main">
                                    <div class="admin-access-entity">
                                        <span class="admin-access-entity-mark">{{ str($override->action)->substr(0, 1)->upper() }}</span>
                                        <span class="min-w-0">
                                            <span class="block font-medium text-(--color-text-primary) truncate">{{ str($override->action)->headline() }} Override</span>
                                            <span class="block text-xs text-(--color-text-secondary) font-data truncate">{{ $override->acted_at?->format('M d, Y g:i A') ?? 'Timestamp unavailable' }}</span>
                                        </span>
                                    </div>
                                    <div class="admin-access-record-meta">
                                        <span class="admin-access-type-pill">{{ strtoupper($override->action) }}</span>
                                        <span class="badge badge-{{ $override->status === 'active' ? 'approved' : 'pending' }}">{{ ucfirst($override->status) }}</span>
                                    </div>
                                </div>
                                <div class="admin-access-record-detail admin-access-audit-detail">
                                    @if($override->targetUser)
                                        <span class="admin-access-detail-label">Account</span>
                                        <span>{{ $override->targetUser->name }}</span>
                                        <span class="text-xs text-(--color-text-tertiary) font-data">{{ $override->targetUser->email }}</span>
                                    @endif

                                    @if($override->role_name)
                                        <span class="admin-access-detail-label">Role</span>
                                        <span>{{ $override->role_name }}</span>
                                    @endif

                                    <span class="admin-access-detail-label">Scope</span>
                                    <span>{{ $override->organization?->acronym ?? $override->college?->code ?? 'University-wide' }}</span>

                                    @if($override->schoolYear)
                                        <span class="admin-access-detail-label">SY</span>
                                        <span class="font-data">{{ $override->schoolYear->label }}</span>
                                    @elseif($override->academic_year)
                                        <span class="admin-access-detail-label">AY</span>
                                        <span class="font-data">{{ $override->academic_year }}</span>
                                    @endif

                                    <span class="admin-access-detail-label">Reason</span>
                                    <span>{{ $override->reason }}</span>
                                </div>
                                <div class="admin-access-record-actions">
                                    <span class="text-xs text-(--color-text-tertiary) font-data">{{ str($override->id)->substr(0, 8) }}</span>
                                </div>
                            </article>
                        @empty
                            <div class="empty-state py-8">
                                <p class="empty-state-title">No OSA overrides found</p>
                                <p class="empty-state-description">Overrides appear here after OSA records them.</p>
                            </div>
                        @endforelse
                    </div>

                    @if($overrides->hasPages())
                        <div class="card-footer">{{ $overrides->links() }}</div>
                    @endif
                </div>
            @else
                <div>
                    <div class="admin-access-section-header">
                        <div>
                            <h2 class="font-semibold text-(--color-text-primary)">Audit history</h2>
                            <p class="text-xs text-(--color-text-secondary) mt-0.5">Review who changed access, appointments, and other governance records.</p>
                        </div>
                    </div>

                    <form wire:submit.prevent="$refresh" class="p-4 border-b border-(--color-border) bg-(--color-surface-raised)">
                        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-3">
                            <div class="sm:col-span-2">
                                <label for="audit-search" class="sr-only">Search audit history</label>
                                <input type="search"
                                       id="audit-search"
                                       wire:model.live.debounce.400ms="auditSearch"
                                       placeholder="Search actor, action, role, scope, or reason"
                                       class="form-input">
                            </div>
                            <div>
                                <label for="audit-action" class="sr-only">Audit action</label>
                                <select id="audit-action" wire:model.live="auditAction" class="form-input form-select">
                                    <option value="">All actions</option>
                                    @foreach($auditActions as $action)
                                        <option value="{{ $action }}">{{ $auditActionLabels[$action] ?? str($action)->headline() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="audit-from" class="sr-only">From date</label>
                                <input type="date" id="audit-from" wire:model.live="auditFrom" class="form-input">
                            </div>
                            <div>
                                <label for="audit-to" class="sr-only">To date</label>
                                <input type="date" id="audit-to" wire:model.live="auditTo" class="form-input">
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3 mt-3">
                            <p class="text-xs text-(--color-text-tertiary) font-data">
                                Showing {{ $auditLogs->firstItem() ?? 0 }}-{{ $auditLogs->lastItem() ?? 0 }} of {{ $auditLogs->total() }}
                            </p>
                            <div class="flex items-center gap-2">
                                @if($auditSearch !== '' || $auditAction !== '' || $auditFrom !== '' || $auditTo !== '')
                                    <button type="button" wire:click="clearAuditFilters" class="btn btn-secondary btn-sm">Clear filters</button>
                                @endif
                                <span class="loading-note" wire:loading.delay role="status">Updating</span>
                            </div>
                        </div>
                    </form>

                    <div class="admin-access-record-list">
                        @forelse($auditLogs as $auditLog)
                            @php
                                $details = $auditLog->details ?? [];
                                $label = $auditActionLabels[$auditLog->action] ?? str($auditLog->action)->headline();
                                $affectedUser = !empty($details['user_id']) ? $auditUsers->get($details['user_id']) : null;
                                $organization = !empty($details['organization_id']) ? $auditOrganizations->get($details['organization_id']) : null;
                                $college = !empty($details['college_id']) ? $auditColleges->get($details['college_id']) : null;
                                $organizationName = $organization?->acronym ?? $details['acronym'] ?? $details['name'] ?? null;
                                $scopeLabel = $organizationName ?? $college?->code ?? (!empty($details['college_id']) ? str($details['college_id'])->substr(0, 8) : 'University-wide');
                                $initials = str($label)->explode(' ')->filter()->map(fn ($part) => str($part)->substr(0, 1))->take(2)->join('');
                            @endphp
                            <article class="admin-access-record-row admin-access-audit-row" wire:key="audit-row-{{ $auditLog->id }}">
                                <div class="admin-access-record-main">
                                    <div class="admin-access-entity">
                                        <span class="admin-access-entity-mark">{{ $initials }}</span>
                                        <span class="min-w-0">
                                            <span class="block font-medium text-(--color-text-primary) truncate">{{ $label }}</span>
                                            <span class="block text-xs text-(--color-text-secondary) font-data truncate">
                                                {{ $auditLog->created_at?->format('M d, Y g:i A') ?? 'Timestamp unavailable' }}
                                            </span>
                                        </span>
                                    </div>
                                    <div class="admin-access-record-meta">
                                        <span class="admin-access-type-pill">{{ str($auditLog->action)->replace('-', ' ')->upper() }}</span>
                                        <span class="admin-access-meta-chip">{{ $auditLog->admin?->name ?? 'Unknown actor' }}</span>
                                    </div>
                                </div>
                                <div class="admin-access-record-detail admin-access-audit-detail">
                                    @if($affectedUser)
                                        <span class="admin-access-detail-label">Account</span>
                                        <span>{{ $affectedUser->name }}</span>
                                        <span class="text-xs text-(--color-text-tertiary) font-data">{{ $affectedUser->email }}</span>
                                    @elseif(!empty($details['user_id']))
                                        <span class="admin-access-detail-label">Account</span>
                                        <span class="font-data">{{ str($details['user_id'])->substr(0, 8) }}</span>
                                    @endif

                                    @if(!empty($details['role_name']))
                                        <span class="admin-access-detail-label">Role</span>
                                        <span>{{ $details['role_name'] }}</span>
                                    @endif

                                    @if($organizationName || $college || !empty($details['college_id']))
                                        <span class="admin-access-detail-label">Scope</span>
                                        <span>{{ $scopeLabel }}</span>
                                    @endif

                                    @if(!empty($details['academic_year']))
                                        <span class="admin-access-detail-label">AY</span>
                                        <span class="font-data">{{ $details['academic_year'] }}</span>
                                    @endif

                                    @if(array_key_exists('status', $details))
                                        <span class="admin-access-detail-label">Status</span>
                                        <span>{{ ucfirst((string) $details['status']) }}</span>
                                    @endif

                                    @if(!empty($details['reason']))
                                        <span class="admin-access-detail-label">Reason</span>
                                        <span>{{ $details['reason'] }}</span>
                                    @endif

                                    @if(empty($details))
                                        <span class="text-(--color-text-tertiary)">No structured details were stored for this older audit record.</span>
                                    @endif
                                </div>
                                <div class="admin-access-record-actions">
                                    <span class="text-xs text-(--color-text-tertiary) font-data">{{ str($auditLog->target_id)->substr(0, 8) }}</span>
                                </div>
                            </article>
                        @empty
                            <div class="empty-state py-8">
                                <p class="empty-state-title">No audit history found</p>
                                <p class="empty-state-description">Governance records appear here after OSA creates, updates, revokes, or expires them.</p>
                            </div>
                        @endforelse
                    </div>

                    @if($auditLogs->hasPages())
                        <div class="card-footer">{{ $auditLogs->links() }}</div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    {{-- One revoke dialog, filled for the assignment chosen in the list (P2-06). --}}
    @if($revokingAssignment)
        @php
            $isOsa = $revokingAssignment->role_name === \App\Services\AdminAssignmentService::OSA_ROLE;
            $revokeRoute = match (true) {
                $isOsa => 'dashboard.admin-users.osa.revoke',
                $revokingAssignment->source_type === \App\Models\AdminAssignment::SOURCE_OSA_DESIGNATION => 'dashboard.institutional-appointments.revoke',
                default => null,
            };
        @endphp
        <x-modal class="access-workspace-modal" id="revoke-assignment-modal"
                 title="Revoke assignment?"
                 :subtitle="($revokingAssignment->user?->name ?? 'This person').' will lose '.$revokingAssignment->role_name.' access.'.($isOsa ? ' At least one OSA assignment must stay active.' : '')"
                 :form="$revokeRoute ? ['action' => route($revokeRoute, $revokingAssignment)] : ['wire:submit.prevent' => 'revokeAssignment(\''.$revokingAssignment->id.'\')']"
                 wire:key="revoke-assignment-modal-{{ $revokingAssignment->id }}">
            <div>
                <label class="form-label" for="revoke-reason">Reason</label>
                <input id="revoke-reason"
                       type="text"
                       @if($revokeRoute) name="reason" @else wire:model="revokeReasons.{{ $revokingAssignment->id }}" @endif
                       class="form-input @error('revokeReasons.' . $revokingAssignment->id) form-input-error @enderror"
                       placeholder="Revoked by OSA"
                       maxlength="1000"
                       @error('revokeReasons.' . $revokingAssignment->id) aria-invalid="true" aria-describedby="revoke-reason-error" @enderror>
                @error('revokeReasons.' . $revokingAssignment->id) <p id="revoke-reason-error" class="form-error" role="alert">{{ $message }}</p> @enderror
            </div>
            <x-slot:footer>
                <button type="button" data-modal-close class="btn btn-secondary">Cancel</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="revokeAssignment" class="btn btn-destructive">
                    <span wire:loading.remove wire:target="revokeAssignment">Revoke assignment</span>
                    <span wire:loading wire:target="revokeAssignment">Revoking…</span>
                </button>
            </x-slot:footer>
        </x-modal>
    @endif
</div>

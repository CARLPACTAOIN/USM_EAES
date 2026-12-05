<section id="institutional-appointments" class="card p-5 space-y-4" aria-labelledby="institutional-appointments-title">
    <div>
        <h2 id="institutional-appointments-title" class="text-lg font-semibold">Institutional appointments</h2>
        <p class="text-sm text-(--color-text-secondary)">Appoint an existing Faculty account for a School Year. Chief Security can also use an existing Chief Security account. Saving a new appointment for the same role and scope replaces the current appointee.</p>
    </div>

    @if($errors->appointment->any())
        <div role="alert" class="form-error">
            @foreach($errors->appointment->all() as $message)
                <p>{{ $message }}</p>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('dashboard.institutional-appointments.store') }}" class="flex flex-wrap items-end gap-3"
          x-data="{ role: @js(old('appointment_role', 'Organization Adviser')), scope: @js(old('appointment_scope', '')) }">
        @csrf
        <div class="w-full sm:max-w-xs">
            <label for="appointment-email" class="form-label">Account email</label>
            <input id="appointment-email" type="email" name="appointment_email" value="{{ old('appointment_email') }}" class="form-input w-full" required>
        </div>
        <div>
            <label for="appointment-role" class="form-label">Role</label>
            <select id="appointment-role" name="appointment_role" class="form-input form-select" x-model="role" @change="scope = ''" required>
                @foreach(array_keys(\App\Services\AdminAssignmentService::INSTITUTIONAL_APPOINTMENTS) as $role)
                    <option value="{{ $role }}">{{ $role }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="appointment-year" class="form-label">School Year</label>
            <select id="appointment-year" name="appointment_year" class="form-input form-select" required>
                <option value="">Select School Year</option>
                @foreach($schoolYears->where('status', '!=', 'closed') as $year)
                    <option value="{{ $year->id }}" @selected(old('appointment_year', $schoolYears->firstWhere('status', 'active')?->id) === $year->id)>{{ $year->label }}{{ $year->status === 'draft' ? ' (Draft)' : '' }}</option>
                @endforeach
            </select>
        </div>
        @foreach([
            'Organization Adviser' => ['Organization', $activeOrganizations, fn ($item) => $item->name],
            'Department Chairperson' => ['Department', $colleges->flatMap->departments, fn ($item) => $item->name.' ('.$item->college->code.')'],
            'College Dean' => ['College', $colleges, fn ($item) => $item->name],
        ] as $appointmentRole => [$scopeLabel, $scopes, $scopeName])
            <div x-show="role === @js($appointmentRole)" x-cloak>
                <label for="appointment-{{ strtolower($scopeLabel) }}" class="form-label">{{ $scopeLabel }}</label>
                <select id="appointment-{{ strtolower($scopeLabel) }}" name="appointment_scope" class="form-input form-select"
                        x-model="scope" :disabled="role !== @js($appointmentRole)" :required="role === @js($appointmentRole)">
                    <option value="">Select {{ strtolower($scopeLabel) }}</option>
                    @foreach($scopes as $item)
                        <option value="{{ $item->id }}">{{ $scopeName($item) }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
        <p class="text-sm text-(--color-text-secondary)" x-show="role === 'Chief Security'" x-cloak>University-wide</p>
        <button type="submit" class="btn btn-secondary">Save appointment</button>
    </form>

    <div class="admin-access-record-list">
        @forelse($institutionalAppointments as $appointment)
            <article class="flex flex-wrap items-center justify-between gap-3 border-t border-(--color-border) py-3">
                <div>
                    <h3 class="font-semibold">{{ $appointment->role_name }} Â· {{ $appointment->user?->name }}</h3>
                    <p class="text-sm text-(--color-text-secondary)">
                        {{ $appointment->organization?->name ?? $appointment->department?->name ?? $appointment->college?->name ?? 'University-wide' }}
                        Â· {{ $appointment->schoolYear?->label ?? $appointment->academic_year }}
                        Â· {{ ucfirst($appointment->status) }}
                    </p>
                </div>
                @if($appointment->status === \App\Models\AdminAssignment::STATUS_ACTIVE)
                    <form method="POST" action="{{ route('dashboard.institutional-appointments.revoke', $appointment) }}" onsubmit="return confirm('Revoke this institutional appointment?')">
                        @csrf
                        <button type="submit" class="btn btn-destructive btn-sm">Revoke</button>
                    </form>
                @endif
            </article>
        @empty
            <p class="text-sm text-(--color-text-secondary)">No institutional appointments have been recorded.</p>
        @endforelse
    </div>
    {{ $institutionalAppointments->fragment('institutional-appointments')->links() }}
</section>

<section id="osa-staff" class="card p-5 space-y-4" aria-labelledby="osa-staff-title">
    <div class="admin-access-section-header">
        <div>
            <h2 id="osa-staff-title" class="text-lg font-semibold">OSA Staff</h2>
            <p class="text-sm text-(--color-text-secondary)">Appoint an existing Eventia account. At least one OSA assignment must stay active.</p>
        </div>
    </div>

    @if($errors->osa->any())
        <div role="alert" class="form-error">
            @foreach($errors->osa->all() as $message)
                <p>{{ $message }}</p>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('dashboard.admin-users.osa.appoint') }}" class="flex flex-wrap items-end gap-3">
        @csrf
        <div class="w-full sm:max-w-xs">
            <label for="osa-email" class="form-label">Account email</label>
            <input id="osa-email" type="email" name="osa_email" value="{{ old('osa_email') }}" class="form-input w-full" required @error('osa_email', 'osa') aria-invalid="true" @enderror>
        </div>
        <button type="submit" class="btn btn-secondary">Appoint OSA</button>
    </form>

    <div class="admin-access-record-list">
        @forelse($osaAssignments as $assignment)
            <article class="flex flex-wrap items-center justify-between gap-3 border-t border-(--color-border) py-3">
                <div>
                    <h3 class="font-semibold">{{ $assignment->user->name }}</h3>
                    <p class="text-sm text-(--color-text-secondary)">{{ $assignment->user->email }}</p>
                </div>
                <form method="POST" action="{{ route('dashboard.admin-users.osa.revoke', $assignment) }}" onsubmit="return confirm('Revoke OSA access for this account?')">
                    @csrf
                    <button type="submit" class="btn btn-destructive btn-sm" @disabled($osaAssignments->count() === 1)>Revoke OSA</button>
                </form>
            </article>
        @empty
            <p class="text-sm text-(--color-text-secondary)">No active OSA assignments are recorded.</p>
        @endforelse
    </div>
</section>

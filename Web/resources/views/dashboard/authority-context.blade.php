<x-layouts.app title="Select authority context — Eventia">
    <div class="max-w-2xl">
        <x-page-header title="Choose your organization context" description="Your permissions apply only to the organization and School Year you select." />
        <section class="card">
            <div class="card-body space-y-4">
                @if($authorityContexts->isEmpty())
                    <p class="text-sm text-(--color-text-secondary)">No active administrative authority is assigned to this account.</p>
                @else
                    <form method="POST" action="{{ route('authority-context.store') }}" class="space-y-4">
                        @csrf
                        <div>
                            <fieldset class="choice-list">
                                <legend class="form-label">Active authority</legend>
                                @foreach($authorityContexts as $assignment)
                                    <label>
                                        <input type="radio" name="assignment_id" value="{{ $assignment->id }}" required @checked(old('assignment_id') === $assignment->id) @if($loop->first) autofocus @endif>
                                        <span><strong>{{ $assignment->organization?->name ?? $assignment->role_name }}</strong>
                                        <small>{{ $assignment->position_title ?? $assignment->role_name }}, {{ $assignment->schoolYear?->label ?? $assignment->academic_year }}</small></span>
                                    </label>
                                @endforeach
                            </fieldset>
                            @error('assignment_id')
                                <p class="form-error mt-2" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <button type="submit" class="btn btn-primary">Continue to dashboard</button>
                    </form>
                @endif
            </div>
        </section>
    </div>
</x-layouts.app>

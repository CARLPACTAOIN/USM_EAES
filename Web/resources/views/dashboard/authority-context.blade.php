<x-layouts.app title="Choose a role — Eventia">
    <div class="max-w-2xl">
        <x-page-header title="Choose a role" description="Your permissions apply only to the organization and school year you select." />
        <section class="card">
            <div class="card-body space-y-4">
                @if($authorityContexts->isEmpty())
                    <p class="text-sm text-(--color-text-secondary)">No active administrative role is assigned to this account.</p>
                    @if(auth()->user()?->hasRole('Student'))
                        <a class="btn btn-secondary" href="{{ route('portal') }}">Go to student portal</a>
                    @endif
                @else
                    <form method="POST" action="{{ route('authority-context.store') }}" class="space-y-4">
                        @csrf
                        <div>
                            <fieldset class="choice-list">
                                <legend class="form-label">Acting as</legend>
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

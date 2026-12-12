<section class="card mt-6" id="other-organizations" aria-labelledby="other-organizations-heading">
    <div class="card-body flex flex-col gap-4">
        <div>
            <h2 id="other-organizations-heading" class="text-lg font-semibold text-(--color-text-primary)">Other organizations</h2>
            @if ($membershipSchoolYear)
                <p class="text-sm text-(--color-text-secondary)">School Year {{ $membershipSchoolYear->label }}</p>
            @endif
        </div>

        @error('remove_membership', 'otherOrganizations')
            <p class="form-error" role="alert">{{ $message }}</p>
        @enderror

        @if ($otherMemberships->isNotEmpty())
            <ul class="flex flex-col gap-2" role="list">
                @foreach ($otherMemberships as $membership)
                    <li class="flex flex-wrap items-center justify-between gap-2 border-b border-(--color-border) py-2">
                        <span class="min-w-0 break-words text-sm text-(--color-text-primary)">{{ $membership->organization->name }}</span>
                        <form method="POST" action="{{ route('portal.profile.organizations.destroy', $membership) }}"
                              data-confirm-title="Remove this organization?"
                              data-confirm="Your membership in {{ $membership->organization->name }} will become inactive for this School Year."
                              data-confirm-action="Remove" data-confirm-destructive>
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-secondary min-h-11" aria-label="Remove {{ $membership->organization->name }}">Remove</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @elseif ($membershipSchoolYear)
            <p class="text-sm text-(--color-text-secondary)">You have no other organizations for this School Year.</p>
        @endif

        @if ($availableOtherOrganizations->isNotEmpty())
            <form method="POST" action="{{ route('portal.profile.organizations.store') }}" class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto]">
                @csrf
                <div class="min-w-0">
                    <label class="form-label" for="other-organization-id">Organization to add</label>
                    <select id="other-organization-id" name="other_organization_id" class="form-input min-h-11 w-full" required
                            @error('other_organization_id', 'otherOrganizations') aria-invalid="true" aria-describedby="other-organization-error" @enderror>
                        <option value="">Select an organization</option>
                        @foreach ($availableOtherOrganizations as $organization)
                            <option value="{{ $organization->id }}" @selected(old('other_organization_id') === $organization->id)>{{ $organization->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn btn-primary min-h-11 sm:self-end">Add</button>
            </form>
        @elseif (! $membershipSchoolYear)
            <p class="text-sm text-(--color-text-secondary)">You can add organizations when a School Year is active.</p>
        @elseif (! $canAddOtherMemberships)
            <p class="text-sm text-(--color-text-secondary)">Save your academic profile for this School Year to add organizations.</p>
        @else
            <p class="text-sm text-(--color-text-secondary)">There are no more organizations available to add.</p>
        @endif

        @error('other_organization_id', 'otherOrganizations')
            <p id="other-organization-error" class="form-error" role="alert">{{ $message }}</p>
        @enderror
    </div>
</section>

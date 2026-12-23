{{-- Spaces of one building. $canMove adds the OSA-only move action. --}}
<div class="table-wrapper">
    <table class="data-table">
        <thead><tr><th>Space</th><th>Inquiry instructions</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
        <tbody>
            @forelse($building->spaces as $space)
                <tr wire:key="space-{{ $space->id }}">
                    <td class="font-medium text-(--color-text-primary)">{{ $space->name }}</td>
                    <td>{{ Str::limit($space->inquiry_instructions, 90) ?: 'Same as the building' }}</td>
                    <td><span class="badge {{ $space->is_active ? 'badge-approved' : 'badge-rejected' }}">{{ $space->is_active ? 'Active' : 'Retired' }}</span></td>
                    <td class="text-right">
                        <div class="flex flex-wrap justify-end gap-2">
                            <button type="button" class="btn btn-sm btn-secondary" wire:click="editSpace('{{ $space->id }}')" aria-label="Edit {{ $space->name }}">Edit</button>
                            @if($canMove ?? false)
                                <button type="button" class="btn btn-sm btn-secondary" wire:click="startMove('{{ $space->id }}')" aria-label="Move {{ $space->name }} to another building">Move</button>
                            @endif
                            @if($space->is_active)
                                <button type="button" class="btn btn-sm btn-destructive" wire:click="confirmRetireSpace('{{ $space->id }}')" aria-label="Retire {{ $space->name }}">Retire</button>
                            @else
                                <button type="button" class="btn btn-sm btn-primary" wire:click="reactivateSpace('{{ $space->id }}')" aria-label="Reactivate {{ $space->name }}">Reactivate</button>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4">
                        <div class="empty-state py-8">
                            <p class="empty-state-title">No spaces yet</p>
                            <p class="empty-state-description">Organizers cannot choose this building until it has a space. If the whole building is booked as one, add a space with the building’s name.</p>
                        </div>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

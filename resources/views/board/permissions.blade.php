<x-main-layout :title="'Rechte des Forums »'.$board->name.'«'" css="thread">
    @if ($canCreatePermission)
    <p><x-icon-action icon="create" label="Neues Recht anlegen" :href="route('permission.create_board', $board)" /></p>
    @endif

    @foreach ($effectivePermissions as $row)
    <p>
        Du kannst
        @if ((int) $row['value'] === 0)
        keine
        @endif
        {{ $row['label'] }}.
        <span class="small">({{ $row['permit'] }}: {{ $row['value'] }})</span>
    </p>
    @endforeach

    <h3>Spezifische Rechte</h3>
    @forelse ($specificPermissions as $permission)
    <p>
        {{ $permission->recipientName() }}:
        {{ $permission->permit?->name ?? '#'.$permission->permit_id }}
        ({{ $permission->value }})
        @if ($canCreatePermission)
        <x-icon-action icon="edit" label="bearbeiten" :href="route('permission.edit', $permission)" />
        <x-icon-action icon="delete" label="löschen" :href="route('permission.delete', $permission)" />
        @endif
    </p>
    @empty
    <p>Keine spezifischen Rechte vorhanden.</p>
    @endforelse
</x-main-layout>

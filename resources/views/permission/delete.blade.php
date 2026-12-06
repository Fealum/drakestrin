<x-main-layout :title="'Recht »'.($permission->permit?->name ?? '#'.$permission->permit_id).'« löschen'" alt-title="Recht löschen" css="thread">
    <p>
        Soll das Recht
        {{ $permission->recipientName() }}:
        {{ $permission->permit?->name ?? '#'.$permission->permit_id }}
        ({{ $permission->value }})
        wirklich gelöscht werden?
    </p>

    <form name="deletepermission" action="{{ route('permission.delete', $permission) }}" method="post">
        @csrf
        <input type="hidden" name="delete" value="1">
        <x-confirmation-actions :cancel-href="$cancelHref" label="Recht löschen" />
    </form>
</x-main-layout>

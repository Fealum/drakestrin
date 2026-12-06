<x-main-layout :title="'Recht »'.($permission->permit?->name ?? '#'.$permission->permit_id).'« bearbeiten'" alt-title="Recht bearbeiten" css="thread">
    <div class="post">
        <form class="form-fields" name="editpermission" action="{{ route('permission.edit', $permission) }}" method="post">
            @csrf
            @include('permission._fields')
            <x-button type="submit">Recht bearbeiten</x-button>
        </form>
    </div>
</x-main-layout>

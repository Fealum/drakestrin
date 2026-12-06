<x-main-layout :title="'Neues Recht für »'.$board->name.'« erstellen'" css="thread">
    <div class="post">
        <form class="form-fields" name="createpermission" action="{{ route('permission.create_board', $board) }}" method="post">
            @csrf
            @include('permission._fields', ['permission' => null])
            <x-button type="submit">Neues Recht erstellen</x-button>
        </form>
    </div>
</x-main-layout>

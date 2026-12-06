<x-main-layout :title="'Thema »'.$thread->name.'« bearbeiten'" alt-title="Thema bearbeiten" css="thread">
    <form class="form-fields" name="editthread" action="{{ route('thread.edit', $thread) }}" method="post">
        @csrf
        <x-validation-errors />

        <x-form.field id="board" label="Forum">
            <select {{ $component->controlAttributes() }} name="board" required>
                @foreach ($boards as $option)
                @php($board = $option['board'])
                <option value="{{ $board->id }}" @selected((int) old('board', $thread->board_id) === $board->id) @disabled($option['disabled'])>{!! str_repeat('&mdash;', $option['level']) !!}{{ $board->name }}</option>
                @endforeach
            </select>
        </x-form.field>

        <x-form.field id="name" label="Titel">
            <input {{ $component->controlAttributes() }} type="text" name="name" maxlength="225" value="{{ old('name', $thread->name) }}" required>
        </x-form.field>

        @if ($canMarkAsImportant)
        <x-form.field id="important" label="Wichtiges Thema">
            <input type="hidden" name="important" value="0">
            <input {{ $component->controlAttributes() }} type="checkbox" name="important" value="1" @checked(old('important', $thread->important))>
        </x-form.field>
        @endif

        <x-button type="submit">Thema bearbeiten</x-button>
    </form>
</x-main-layout>

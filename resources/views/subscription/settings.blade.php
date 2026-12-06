<x-main-layout title="Forum-Einstellungen" css="board">
    <form class="form-fields" method="post" action="{{ route('forum.settings') }}">
        @csrf
        <x-validation-errors />
        <x-form.field id="auto_subscribe" label="Themen automatisch abonnieren, wenn ich darin schreibe">
            <input type="hidden" name="auto_subscribe" value="0">
            <input {{ $component->controlAttributes() }} type="checkbox" name="auto_subscribe" value="1" @checked(old('auto_subscribe', $preference->auto_subscribe))>
        </x-form.field>
        <x-form.field id="default_email_frequency" label="E-Mail-Vorgabe für neue Abonnements">
            <select {{ $component->controlAttributes() }} name="default_email_frequency">
                @foreach ($frequencies as $frequency)
                <option value="{{ $frequency->value }}" @selected(old('default_email_frequency', $preference->default_email_frequency->value) === $frequency->value)>{{ $frequency->label() }}</option>
                @endforeach
            </select>
        </x-form.field>
        <x-button type="submit" icon="save">Einstellungen speichern</x-button>
    </form>
</x-main-layout>

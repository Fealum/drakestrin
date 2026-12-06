<x-main-layout title="Neues Wort erstellen">
    <form class="form-fields" name="createdictionary" action="{{ route('dictionary.create') }}" method="post">
        @csrf
        <x-validation-errors />
        @include('dictionary._word-fields', ['word' => null])

        <h3>Erweiterter Modus:</h3>
        <x-form.field id="advanced-language-from" label="Von">
            <select {{ $component->controlAttributes() }} name="advanced-language-from">
                @foreach ($languages as $language)
                <option value="{{ $language->id }}" @selected((int) old('advanced-language-from') === $language->id)>{{ $language->name }} ({{ $language->code }})</option>
                @endforeach
            </select>
        </x-form.field>
        <x-form.field id="advanced-language-to" label="Nach">
            <select {{ $component->controlAttributes() }} name="advanced-language-to">
                @foreach ($languages as $language)
                <option value="{{ $language->id }}" @selected((int) old('advanced-language-to') === $language->id)>{{ $language->name }} ({{ $language->code }})</option>
                @endforeach
            </select>
        </x-form.field>
        <x-form.field id="advanced" label="Wortliste">
            <textarea {{ $component->controlAttributes() }} name="advanced">{{ old('advanced') }}</textarea>
        </x-form.field>
        <x-button type="submit" name="submit" value="Neues Wort erstellen">Neues Wort erstellen</x-button>
    </form>
</x-main-layout>

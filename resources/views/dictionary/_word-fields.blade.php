<x-form.field id="language_id" label="Sprache">
    <select {{ $component->controlAttributes() }} name="language_id">
        @foreach ($languages as $language)
        <option value="{{ $language->id }}" @selected((int) old('language_id', $word?->language_id) === $language->id)>{{ $language->name }} ({{ $language->code }})</option>
        @endforeach
    </select>
</x-form.field>
<x-form.field id="word_type_id" label="Wortart">
    <select {{ $component->controlAttributes() }} name="word_type_id">
        @foreach ($wordTypes as $wordType)
        <option value="{{ $wordType->id }}" @selected((int) old('word_type_id', $word?->word_type_id) === $wordType->id)>{{ $wordType->name }} ({{ $wordType->code }})</option>
        @endforeach
    </select>
</x-form.field>
<x-form.field id="word" label="Wort">
    <input {{ $component->controlAttributes() }} type="text" name="word" value="{{ old('word', $word?->word) }}">
</x-form.field>

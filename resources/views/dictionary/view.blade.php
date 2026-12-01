@php($translations = $word->translationKeysFrom->pluck('toWord.word')->filter()->unique()->take(5))
<x-main-layout :title="'Wort: »'.$word->word.'«'" css="dictionary"
    :description="$translations->isEmpty() ? 'Der Eintrag »'.$word->word.'« im Diktionar von Drachenstein.' : '»'.$word->word.'« im Diktionar von Drachenstein. Übersetzungen: '.$translations->join(', ').'.'"
    :canonical="\App\Support\Seo::url('dictionary.view', $word)">
    <p>
        {{ $word->wordType?->name }}.
        @if ($canEdit)
        <x-icon-action icon="edit" label="Wort bearbeiten" :href="route('dictionary.edit', $word)" />
        @endif
        @if ($canDelete)
        <x-icon-action icon="delete" label="Wort löschen" :href="route('dictionary.delete', $word)" />
        @endif
    </p>

    @if ($word->wordType?->code === 'sw')
    <h3>Derivation</h3>
    <p>Substantivierung: tay:{{ $word->word }}, tay:{{ $word->word }}&middot;{{ in_array(substr($word->word, -1), ['a', 'e', 'o', 'u'], true) ? 'd' : '' }}ae</p>
    <p>Adjektivierung: {{ $word->word }}&middot;is</p>
    <p>Verbisierung: la {{ $word->word }}&middot;la</p>
    @endif

    @if ($word->translationKeysFrom->isNotEmpty() || $canCreate)
    <h3>Übersetzungen</h3>
    <ol>
        @foreach ($word->translationKeysFrom as $key)
        <li>
            <a href="{{ route('dictionary.view', $key->toWord) }}">{{ $key->toWord->word }}</a>,
            <em>{{ $key->toWord->wordType?->name }}</em>.
            @if ($canDelete)
            <x-icon-action icon="delete" label="Verknüpfung löschen" :href="route('dictionary.delete_key', $key)" />
            @endif
        </li>
        @endforeach
        @if ($canCreate)
        <li><x-icon-action icon="create" label="Neue Verknüpfung erstellen" :href="route('dictionary.create_key', $word)" /></li>
        @endif
    </ol>
    @endif
</x-main-layout>

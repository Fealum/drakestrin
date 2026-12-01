@if ($query !== '')
<h3>Suchergebnisse</h3>
<ol class="dictionary-key-results">
    @forelse ($searchResults as $result)
    <li>
        {{ $result->word }},
        <em>{{ $result->wordType?->name }}</em>,
        {{ $result->language?->name ?? $result->language?->code ?? $result->language_id }}.
        <form class="dictionary-key-result-form" action="{{ route('dictionary.create_key', $word) }}" method="post">
            @csrf
            <input type="hidden" name="word" value="{{ $result->id }}" />
            <x-button type="submit" name="bijective" value="0">Einfach verknüpfen</x-button>
            <x-button type="submit" name="bijective" value="1">Bijektiv verknüpfen</x-button>
        </form>
    </li>
    @empty
    <li>Keine Wörter gefunden.</li>
    @endforelse
</ol>
@endif

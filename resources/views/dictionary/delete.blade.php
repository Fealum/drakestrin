<x-main-layout :title="'Wort »'.$word->word.'« löschen'">
    <p>Bist Du Dir sicher, dass Du dieses Wort löschen möchtest?</p>
    <p>Bei einer Löschung werden folgende Verknüpfungen ebenfalls gelöscht:</p>
    <ul>
        @if ($word->translationKeysFrom->isNotEmpty())
        <li>Von &raquo;{{ $word->word }}&laquo; zu &hellip;
            <ul>
                @foreach ($word->translationKeysFrom as $key)
                <li><a href="{{ route('dictionary.view', $key->toWord) }}">{{ $key->toWord->word }}</a></li>
                @endforeach
            </ul>
        </li>
        @endif
        @if ($word->translationKeysTo->isNotEmpty())
        <li>Zu &raquo;{{ $word->word }}&laquo; von &hellip;
            <ul>
                @foreach ($word->translationKeysTo as $key)
                <li><a href="{{ route('dictionary.view', $key->fromWord) }}">{{ $key->fromWord->word }}</a></li>
                @endforeach
            </ul>
        </li>
        @endif
    </ul>
    <form name="deletedictionary" action="{{ route('dictionary.delete', $word) }}" method="post">
        @csrf
        <input type="hidden" name="delete" value="1" />
        <x-confirmation-actions :cancel-href="route('dictionary.view', $word)" label="Wort löschen" name="submit" value="Wort löschen" />
    </form>
</x-main-layout>

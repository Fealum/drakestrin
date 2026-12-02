<x-main-layout :title="$character->name.' ist bereit fürs Spiel.'" :no-breadcrumbs="true">
    <p class="entry-actions">
        @if ($openThreads->isNotEmpty())
            <a class="button button--primary" href="#offene-spiele">In ein offenes Spiel einsteigen</a>
        @endif
        @if ($canCreateThread)
            <a class="button button--primary" href="{{ route('draft.topic', ['character' => $character->id]) }}">Ein eigenes Thema beginnen</a>
        @endif
        @if ($openThreads->isEmpty())
            <a class="button" href="{{ route('board') }}">Im Forum stöbern</a>
        @endif
        <a class="button" href="{{ route('user.edit_character', $character) }}">Charakter weiter ausgestalten</a>
    </p>

    @if ($openThreads->isNotEmpty())
        <h2 id="offene-spiele">Offene Spiele</h2>
        <ul>
            @foreach ($openThreads as $thread)
                <li><a href="{{ route('thread.view', $thread) }}">{{ $thread->name }}</a></li>
            @endforeach
        </ul>
    @endif

    @if ($suggestedBoards->isNotEmpty())
        <h2>Vorgeschlagene Spielorte fürs erste Thema</h2>
        <ul>
            @foreach ($suggestedBoards as $suggestion)
                <li>
                    <a href="{{ route('draft.topic', ['board' => $suggestion->board, 'character' => $character->id]) }}">{{ $suggestion->board->name }}</a>
                    <p>{{ $suggestion->description }}</p>
                </li>
            @endforeach
        </ul>
    @endif
</x-main-layout>

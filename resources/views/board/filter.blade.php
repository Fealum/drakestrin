<x-main-layout :title="$boardTitle" css="board" :description="$boardDescription" :canonical="$boardCanonical">
    <x-slot:js>
        <script>
            window.boardPersonFilter = function ({ endpoint, initialItems, initialIds }) {
                return {
                    endpoint,
                    enhanced: false,
                    idsText: initialIds,
                    items: initialItems,
                    loading: false,
                    query: '',
                    results: [],
                    init() {
                        this.enhanced = true;
                    },
                    add(item) {
                        if (! this.items.some((selected) => selected.id === item.id)) {
                            this.items.push(item);
                        }

                        this.syncIds();
                        this.query = '';
                        this.results = [];
                    },
                    remove(id) {
                        this.items = this.items.filter((item) => item.id !== id);
                        this.syncIds();
                    },
                    search() {
                        if (this.query.trim().length < 1) {
                            this.results = [];
                            this.loading = false;
                            return;
                        }

                        this.loading = true;
                        fetch(this.endpoint + '?q=' + encodeURIComponent(this.query))
                            .then((response) => response.json())
                            .then((results) => this.results = results.filter((result) => ! this.items.some((item) => item.id === result.id)))
                            .catch(() => this.results = [])
                            .finally(() => this.loading = false);
                    },
                    syncIds() {
                        this.idsText = this.items.map((item) => item.id).join(',');
                    },
                };
            };
        </script>
    </x-slot:js>

    <div class="forum-index">
        <form id="filter" role="search" aria-label="Themen suchen" method="post" action="{{ route('board.setfilter') }}">
            @csrf
            <label for="board-search-title">Thementitel</label>
            <input id="board-search-title" type="search" name="title" value="{{ $filters['title'] }}">
            <label for="board-search-message">Beitragstext</label>
            <input id="board-search-message" type="search" name="message" value="{{ $filters['message'] }}">
            <x-button type="submit">Suchen</x-button>
            @guest
                <a href="{{ route('register') }}">Mitspielen</a>
            @endguest

            <details @if ($hasAdvancedFilters) open @endif>
                <summary>Erweiterte Filter</summary>
                @auth
                <fieldset id="scope" aria-label="Themenauswahl">
                    <input type="radio" name="scope" id="scope_all" @checked($filters['scope'] === null) value=""/>
                    <label for="scope_all">Alle</label>
                    <input type="radio" name="scope" id="scope_subscribed" @checked($filters['scope'] === 'subscribed') value="subscribed"/>
                    <label for="scope_subscribed">Abonniert</label>
                    <input type="radio" name="scope" id="scope_participated" @checked($filters['scope'] === 'participated') value="participated"/>
                    <label for="scope_participated">Beteiligt</label>
                </fieldset>
                @endauth
                @include('board._board-filter-tree', ['boards' => $boards, 'selectedBoards' => $filters['board'], 'showSettings' => $showSettings])

                @include('board._person-filter', [
                    'endpoint' => route('board.ajax_get_users'),
                    'label' => 'Nutzer hat Thema eröffnet ...',
                    'lookup' => $filterLookups['users'],
                    'name' => 'user_first',
                    'searchPlaceholder' => 'Nutzer suchen ...',
                    'selectedIds' => $filters['user_first'],
                ])

                @include('board._person-filter', [
                    'endpoint' => route('board.ajax_get_users'),
                    'label' => 'Nutzer hat im Thema geschrieben ...',
                    'lookup' => $filterLookups['users'],
                    'name' => 'user_contains',
                    'searchPlaceholder' => 'Nutzer suchen ...',
                    'selectedIds' => $filters['user_contains'],
                ])

                @include('board._person-filter', [
                    'endpoint' => route('board.ajax_get_users'),
                    'label' => 'Nutzer hat letzten Beitrag geschrieben ...',
                    'lookup' => $filterLookups['users'],
                    'name' => 'user_last',
                    'searchPlaceholder' => 'Nutzer suchen ...',
                    'selectedIds' => $filters['user_last'],
                ])

                @include('board._person-filter', [
                    'endpoint' => route('board.ajax_get_chars'),
                    'label' => 'Charakter hat Thema eröffnet ...',
                    'lookup' => $filterLookups['characters'],
                    'name' => 'char_first',
                    'searchPlaceholder' => 'Charakter suchen ...',
                    'selectedIds' => $filters['char_first'],
                ])

                @include('board._person-filter', [
                    'endpoint' => route('board.ajax_get_chars'),
                    'label' => 'Charakter hat im Thema geschrieben ...',
                    'lookup' => $filterLookups['characters'],
                    'name' => 'char_contains',
                    'searchPlaceholder' => 'Charakter suchen ...',
                    'selectedIds' => $filters['char_contains'],
                ])

                @include('board._person-filter', [
                    'endpoint' => route('board.ajax_get_chars'),
                    'label' => 'Charakter hat letzten Beitrag geschrieben ...',
                    'lookup' => $filterLookups['characters'],
                    'name' => 'char_last',
                    'searchPlaceholder' => 'Charakter suchen ...',
                    'selectedIds' => $filters['char_last'],
                ])

                <label for="date_first">Erstellt am oder seit ...</label>
                <input type="text" id="date_first" name="date_first" placeholder="7d oder 01.01.2026-31.01.2026" value="{{ $filters['date_first'] }}">

                <label for="date_last">Letzter Beitrag am oder seit ...</label>
                <input type="text" id="date_last" name="date_last" placeholder="7d oder 01.01.2026-31.01.2026" value="{{ $filters['date_last'] }}">

                <input type="submit" name="submit" value="Filtern">
            </details>
        </form>

    <section id="threads" aria-label="Themen">
        @if ($canCreateThread)
        <header>
            <form method="post" action="{{ route('board.mark_all_read') }}">
                @csrf
                <x-button type="submit" icon="check">alle Themen gelesen</x-button>
            </form>
            <a href="{{ route('thread.create') }}" class="button"><x-icon name="comments" /> neues Thema</a>
        </header>
        @endif

        @if ($threads->isNotEmpty())
        <p>{{ number_format($threads->total(), 0, ',', '.') }} {{ $threads->total() === 1 ? 'Ergebnis' : 'Ergebnisse' }}</p>
        @include('board._pagination', ['paginator' => $threads, 'label' => 'Themenseiten oberhalb der Liste', 'baseUrl' => route('board.filter', ['filter' => $filter]), 'firstPageUrl' => $filter ? null : route('board')])
        @include('board._thread-list', ['threads' => $threads, 'unreadThreadIds' => $unreadThreadIds, 'firstUnreadPosts' => $firstUnreadPosts])
        @include('board._pagination', ['paginator' => $threads, 'label' => 'Themenseiten unterhalb der Liste', 'baseUrl' => route('board.filter', ['filter' => $filter]), 'firstPageUrl' => $filter ? null : route('board')])
        @else
        <p>Keine Themen gefunden!</p>
        @endif
    </section>
    </div>
</x-main-layout>

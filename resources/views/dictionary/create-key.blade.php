<x-main-layout title="Übersetzung verknüpfen" css="dictionary">
    <div
        class="dictionary-key-search"
        x-data="dictionaryKeySearch(@js(route('dictionary.create_key', $word)))"
    >
        <form class="form-fields" name="searchdictionarykey" action="{{ route('dictionary.create_key', $word) }}" method="get" x-on:submit="submitSearch">
            <x-form.field id="q" label="Wort suchen">
                <input
                    {{ $component->controlAttributes() }}
                    type="search"
                    name="q"
                    value="{{ $query }}"
                    x-ref="query"
                    x-on:input.debounce.300ms="search"
                    autocomplete="off"
                    autofocus
                />
            </x-form.field>
            <x-button class="js-hidden" type="submit">Wort suchen</x-button>
        </form>

        <div x-ref="results">
            @include('dictionary._key-search-results', [
                'query' => $query,
                'searchResults' => $searchResults,
                'word' => $word,
            ])
        </div>
    </div>

    @push('scripts')
    <script>
    document.addEventListener('alpine:init', function () {
        Alpine.data('dictionaryKeySearch', function (searchUrl) {
            return {
                loading: false,

                submitSearch: function (event) {
                    event.preventDefault();
                    this.search();
                },

                search: function () {
                    const query = this.$refs.query.value.trim();

                    if (query.length < 2) {
                        this.$refs.results.innerHTML = '';
                        return;
                    }

                    this.loading = true;

                    fetch(searchUrl + '?q=' + encodeURIComponent(query), {
                        headers: {
                            'X-Dictionary-Search': 'partial',
                        },
                    })
                        .then(function (response) { return response.text(); })
                        .then((html) => {
                            this.$refs.results.innerHTML = html;
                        })
                        .finally(() => {
                            this.loading = false;
                        });
                },
            };
        });
    });
    </script>
    @endpush
</x-main-layout>

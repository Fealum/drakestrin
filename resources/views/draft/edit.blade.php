@pushOnce('feature-scripts')
    <script defer src="{{ \App\Support\PublicAsset::url('js/htmx.min.js') }}"></script>
    <script defer src="{{ \App\Support\PublicAsset::url('js/post-composer.js') }}"></script>
@endPushOnce

@php($selectedCharacter = old('character', $draft->characterSelection() ?? ($characters->isEmpty() && $canCreateCharacter ? 'new' : null)))
@php($selectedCharacterId = is_numeric($selectedCharacter) ? (int) $selectedCharacter : null)
@php($selectedCharacterModel = $characters->firstWhere('id', $selectedCharacterId))
@php($authorName = $selectedCharacter === 'new' ? (old('newcharname', $draft->new_character_name) ?: 'Neuer Charakter') : ($selectedCharacterModel?->name ?? 'Charakter auswählen'))
<section id="newpost" class="post composer" aria-labelledby="composer-heading" x-data="postComposer">
    <h2 class="visually-hidden" id="composer-heading">{{ $thread ? 'Antwort verfassen' : 'Thema verfassen' }}</h2>
    <div id="composer-feedback">
        @if(!$thread || request()->header('HX-Request') === 'true')<x-validation-errors />@endif
    </div>
    <span class="composer-request-status" role="status" aria-live="polite" x-text="busy ? 'Wird verarbeitet ...' : ''"></span>
    <form method="post" action="{{ $thread ? route('draft.reply.update', $thread) : ($draft->exists ? route('draft.update', $draft) : route('draft.topic.update', $draft->board ?: [])) }}" class="post-composer" id="post-composer" x-ref="form" x-on:input="changed" x-on:change="contextChanged" x-on:focusin="rememberSelection" x-on:focusout="leftBlock" x-on:select="rememberSelection" x-on:keyup="rememberSelection" x-on:mouseup="rememberSelection" x-on:submit.prevent="submit" x-on:composer-response="response" x-bind:aria-busy="busy || saving">
        @csrf
        <img class="composer-author-portrait" data-composer-portrait src="{{ $selectedCharacterModel?->avatarThumbUrl() ?? asset('css/img/newchar.png') }}" alt="">
        <div class="composer-main">
        <x-button type="submit" name="intent" value="save" formnovalidate hidden>Entwurf speichern</x-button>
        <input type="hidden" name="version" value="{{ $draft->version }}" id="draft-version">
        <input type="hidden" name="element_index" value="" id="element-index">
        <input type="hidden" name="option_index" value="" id="option-index">
        <input type="hidden" name="target_index" value="" id="target-index">
        @if($thread)
        <input type="hidden" name="thread_page" value="{{ $threadPage ?? 1 }}">
        @endif

        @unless($thread)
        <div class="form-fields">
            <x-form.field id="draft-title" label="Titel" error-key="title">
                <input {{ $component->controlAttributes() }} name="title" maxlength="225" required value="{{ old('title', $draft->title) }}">
            </x-form.field>
            <x-form.field id="draft-board" label="Forum" error-key="board">
                <select {{ $component->controlAttributes() }} name="board" required>
                    <option value="">Forum wählen</option>
                    @foreach($boards as $board)
                        <option value="{{ $board->id }}" @selected((int) old('board', $draft->board_id) === $board->id)>{{ $board->name }}</option>
                    @endforeach
                </select>
            </x-form.field>
        </div>
        @endunless

        <header class="composer-author">
                <h4 class="composer-author-name" data-composer-author>{{ $authorName }}</h4>
                <x-form.field class="composer-new-character" id="composer-new-character-name" label="Name" error-key="newcharname" :hide-label="true">
                    <input {{ $component->controlAttributes() }} type="text" name="newcharname" maxlength="85" placeholder="Neuer Charakter" value="{{ old('newcharname', $draft->new_character_name) }}" autocomplete="off">
                </x-form.field>
                <fieldset class="composer-character-picker">
                    <legend class="visually-hidden">Charakter auswählen</legend>
                    <ul>
                @foreach($characters as $character)
                <li>
                    <input type="radio" name="character" value="{{ $character->id }}" id="char-{{ $character->id }}" data-name="{{ $character->name }}" data-avatar="{{ $character->avatarThumbUrl() }}" @checked($selectedCharacterId === $character->id) required />
                    <label for="char-{{ $character->id }}">
                        <x-avatar :subject="$character" size="list" :title="$character->name" />
                    </label>
                </li>
                @endforeach
                @if ($canCreateCharacter)
                <li>
                    <input type="radio" name="character" value="new" id="char-new" data-name="Neuer Charakter" data-avatar="{{ asset('css/img/newchar.png') }}" @checked($selectedCharacter === 'new' || $characters->isEmpty()) required />
                    <label for="char-new" class="composer-character-create" title="Neuer Charakter">
                        <img src="{{ asset('css/img/newchar.png') }}" title="Neuer Charakter" alt="Neuer Charakter">
                    </label>
                </li>
                @endif
                    </ul>
                </fieldset>
                <noscript><x-button type="submit" formnovalidate name="intent" value="save">Charakterauswahl übernehmen</x-button></noscript>
        </header>

        @if($initialScene)
        <aside class="composer-scene-context">
            <strong>Aktive Szene:</strong>
            @if($initialScene->location)
            <a href="{{ route('location.view', $initialScene->location) }}">{{ $initialScene->location?->name ?? 'Unbekannter Ort' }}</a>
            @else
            Unbekannter Ort
            @endif
            @if($initialScene->story_started_at !== null)
            · <x-datetime :time="\Illuminate\Support\Carbon::createFromTimestamp($initialScene->story_started_at)" />
            @else
            · ohne gesetzte Spielzeit
            @endif
        </aside>
        @endif

        @php($composerElements = $draft->payload)
        <div class="composer-elements" id="composer-elements" x-ref="elements">
            <template x-if="true"><x-bbcode-toolbar :composer="true" :can-transfer="$canTransfer" :can-create-poll="$canCreatePoll" :can-set-scene="$canSetScene" :can-end-scene="$canEndScene" /></template>
            @foreach($composerElements as $index => $element)
                @include('draft._element', ['element' => $element, 'index' => $index, 'elementCount' => count($composerElements)])
            @endforeach
        </div>
        <footer class="composer-submit" x-ref="submit">
            <x-button type="submit" formnovalidate name="intent" value="save" class="composer-save">speichern</x-button>
            <x-button type="submit" formnovalidate name="intent" value="publish" class="composer-publish" variant="primary">veröffentlichen</x-button>
            <span id="draft-save-status" role="status" aria-live="polite" x-ref="status" x-text="status">
                @if($draft->exists)Gespeichert <x-datetime :time="$draft->updated_at" />@else Noch nicht gespeichert @endif
            </span>
            <a x-cloak x-show="conflict" x-ref="resume" x-bind:href="resumeUrl" href="{{ $thread ? route('thread.view', ['thread' => $thread, 'page' => ($threadPage ?? 1) > 1 ? $threadPage : null]).'#post-composer' : ($draft->exists ? route('draft.edit', $draft) : route('draft.topic', $draft->board ?: [])) }}">Neueren Entwurf öffnen</a>
        </footer>
        </div>
    </form>
</section>

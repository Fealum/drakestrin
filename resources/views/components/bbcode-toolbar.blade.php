@props(['composer' => false, 'canTransfer' => false, 'canCreatePoll' => false, 'canSetScene' => false, 'canEndScene' => false])

<div @class(['bbcode-toolbar', 'composer-toolbar' => $composer]) role="group" aria-label="{{ $composer ? 'Text und Bausteine' : 'Textformatierung' }}" @if($composer) x-on:mousedown.prevent @endif>
    <x-button variant="plain" title="Fett" aria-label="Fett" x-on:click="insert('[b]', '[/b]', 'Text')"><strong>B</strong></x-button>
    <x-button variant="plain" title="Kursiv" aria-label="Kursiv" x-on:click="insert('[i]', '[/i]', 'Text')"><em>I</em></x-button>
    <x-button variant="plain" title="Unterstrichen" aria-label="Unterstrichen" x-on:click="insert('[u]', '[/u]', 'Text')"><u>U</u></x-button>
    <x-button variant="plain" title="Zitat" aria-label="Zitat" x-on:click="insert('[q]', '[/q]', 'Zitat')"><x-icon name="quote-right" /></x-button>
    <x-button variant="plain" title="Link" aria-label="Link" x-on:click="insert('[url=https://]', '[/url]', 'Linktext')"><x-icon name="link" /></x-button>
    <x-button variant="plain" title="Bild" aria-label="Bild" x-on:click="insert('[img]', '[/img]', 'https://')"><x-icon name="image" /></x-button>
    <x-button variant="plain" title="Liste" aria-label="Liste" x-on:click="insertListItem()"><x-icon name="list-ul" /></x-button>
    <x-button variant="plain" title="Handlungstext" aria-label="Handlungstext" x-on:click="insert('[h]', '[/h]', 'Handlung')">H</x-button>
    <x-button variant="plain" title="SimOff" aria-label="SimOff" x-on:click="insert('[s]', '[/s]', 'SimOff')">S</x-button>
    <span class="bbcode-smilies">
        <x-button variant="plain" title="Smileys" aria-label="Smileys" x-on:click="smiliesOpen = !smiliesOpen" x-bind:aria-expanded="smiliesOpen">:)</x-button>
        <span class="bbcode-smiley-picker" x-cloak x-show="smiliesOpen" x-on:click.outside="smiliesOpen = false">
            @foreach (\App\Services\Board\ForumFormatter::emoticons() as $code => [$file, $title])
            <x-button variant="plain" title="{{ $title ?: $code }}" aria-label="{{ $title ?: $code }}" :data-code="$code" x-on:click="insertSmiley($el.dataset.code)"><img src="{{ asset('images/emoticon/'.$file) }}" alt="{{ $code }}"></x-button>
            @endforeach
        </span>
    </span>
    @if($composer)
    <span class="composer-marker-tools">
        @if($canTransfer)<x-button variant="plain" title="Übergabe einfügen" aria-label="Übergabe einfügen" x-bind:disabled="!markerAllowed('transfer') || busy" x-on:click="insertMarker('transfer')"><x-icon name="exchange" /></x-button>@endif
        @if($canCreatePoll)<x-button variant="plain" title="Umfrage einfügen" aria-label="Umfrage einfügen" x-bind:disabled="!markerAllowed('poll') || busy" x-on:click="insertMarker('poll')"><x-icon name="bar-chart" /></x-button>@endif
        @if($canSetScene || $canEndScene)<x-button variant="plain" title="Szene einfügen" aria-label="Szene einfügen" x-bind:disabled="!markerAllowed('scene') || busy" x-on:click="insertMarker('scene')"><x-icon name="map-marker" /></x-button>@endif
    </span>
    <span class="composer-toolbar-status" role="status"><span class="composer-spinner" x-show="busy" aria-hidden="true"></span><span class="visually-hidden" x-show="busy">Wird verarbeitet ...</span></span>
    @endif
</div>

<x-main-layout :title="auth()->check() ? 'Sali Vuz, ' . auth()->user()->name . '!' : 'Sali Vuz, Wanderin! Sali Vuz, Wanderer!'" css="index" :no-breadcrumbs="true">
    @guest
        <p id="index-introduction">Vielleicht möchtest Du Dich als Gelehrter den Geheimnissen der Magie widmen, als Kaufmann die sieben Provinzen bereisen oder am kaiserlichen Hof Dein Glück versuchen. Vielleicht genügt Dir auch ein kleines Haus am Meer und die Gesellschaft einiger sonderbarer Nachbarn. An Möglichkeiten mangelt es in Drachenstein jedenfalls nicht.</p>
        <p>Seit 2003 schreiben wir gemeinsam an der Geschichte dieser Welt. Das Kaiserreich Drachenstein ist ein deutschsprachiges Fantasy-Forenrollenspiel und zugleich eine Mikronation, deren Politik, Wirtschaft und gesellschaftliches Leben von ihren Mitspielern gestaltet werden.</p>
        <p>Erschaffe einen Charakter, führe ein anderes Leben und sieh, wohin es Dich führt. Erfahrung ist nicht vonnöten: die spannendsten Geschichten schreibt ohnehin die Neugierde.</p>
        <p class="entry-actions">
            <a class="button button--primary" href="{{ route('register') }}">Teil dieser Welt werden</a>
            <a class="button" href="{{ route('encyclopedia') }}">Das Kaiserreich entdecken</a>
        </p>
    @else
        <p class="entry-actions">
            @if ($canCreateFirstCharacter)
                <a class="button button--primary" href="{{ route('user.create_character', auth()->user()) }}">Ersten Charakter erstellen</a>
            @endif
            <a @class(['button button--primary' => ! $canCreateFirstCharacter]) href="{{ route('board') }}">Zum Forum</a>
            <a href="{{ route('draft.index') }}">Entwürfe</a>
            <a href="{{ route('subscriptions.index') }}">Abonnements</a>
        </p>
    @endguest

    @if ($news || $word || $articleTeaser)
        <aside id="index-highlights" aria-label="Aus Drachenstein">
            @if ($news)
                <section id="index-news" aria-label="Aus dem Eksnor">
                    <img src="{{ asset('css/img/eksnor.png') }}" alt="Eksnor">
                    <p>Aus dem Archiv · <x-datetime :time="$news->time" /></p>
                    <p>{{ $news->contentSummary() }}</p>
                </section>
            @endif
            @if ($word)
                <section id="index-word" aria-label="Aus dem Diktionar">
                    <a href="{{ route('dictionary.view', $word) }}">{{ $word->word }}</a>
                    @forelse ($word->translations as $translation)
                        <p>{{ $translation->word }}@if ($translation->wordType),&nbsp;<em class="small">{{ $translation->wordType->code }}.</em>@endif</p>
                    @empty
                        <p>&ndash;&ndash;</p>
                    @endforelse
                </section>
            @endif
            @if ($articleTeaser)
                <section id="index-article" aria-label="Aus dem Kompendium">
                    <h2><a href="{{ route('encyclopedia.view', $articleTeaser->page) }}">{{ $articleTeaser->page->title }}</a></h2>
                    <p>{{ $articleTeaser->text }}</p>
                </section>
            @endif
        </aside>
    @endif
</x-main-layout>

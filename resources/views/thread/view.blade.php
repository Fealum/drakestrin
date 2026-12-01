@inject('forumFormatter', 'App\Services\Board\ForumFormatter')

<x-main-layout :title="$thread->name" css="thread"
    :description="\App\Support\Seo::descriptionFromHtml($forumFormatter->render($posts->first()?->messageText(), false), $thread->name.' im Forum von Drachenstein.')"
    :canonical="\App\Support\Seo::threadUrl($thread->id, $posts->currentPage())">
    <x-validation-errors />

    <div>
        {{ number_format($thread->views, 0, ',', '.') }} Aufrufe,
        {{ number_format($thread->post_count, 0, ',', '.') }} Beiträge.
        @if ($canEditThread)
        <x-icon-action icon="edit" label="editieren" :href="route('thread.edit', $thread)" />
        @endif
        @if ($canDeleteThread)
        <x-icon-action icon="delete" label="löschen" :href="route('thread.delete', $thread)" />
        @endif
        @auth
            @if ($subscription)
            <form method="post" action="{{ route('thread.unsubscribe', $thread) }}" class="inline-form">
                @csrf
                @method('delete')
                <x-icon-action type="submit" icon="unsubscribe" label="Abonnement beenden" />
            </form>
            @else
            <form method="post" action="{{ route('thread.subscribe', $thread) }}" class="inline-form">
                @csrf
                <x-icon-action type="submit" icon="subscribe" label="Abonnieren" />
            </form>
            @endif
        @endauth
        @if ($canViewSubscribers)
        <x-icon-action icon="subscribe" :label="'Abonnenten ('.$subscriberCount.')'" :href="route('thread.subscribers', $thread)" />
        @endif
    </div>

    @include('board._pagination', ['paginator' => $posts, 'baseUrl' => route('thread.view', $thread)])

    @forelse ($posts as $postNumber => $post)
    @php($character = $post->character)
    <div id="post{{ $post->id }}" class="post">
        @if ($character)
        <x-avatar :subject="$character" size="post" />
        @endif

        <div class="postuser">
            <h4>
                @if ($unreadPostIds->contains($post->id))
                <span class="option new">(Neu)</span>
                @endif
                @if ($character)
                <a href="{{ route('user.character', $character) }}">{{ $character->name }}</a>
                @else
                Unbekannter Charakter
                @endif
                <span class="datetime"><x-datetime :time="$post->time" /></span>
            </h4>
            <p>
                <a class="postnumber small" href="{{ route('thread.view', ['thread' => $thread, 'page' => $posts->currentPage() > 1 ? $posts->currentPage() : null]) }}#post{{ $post->id }}">{{ $postNumber + 1 + (($posts->currentPage() - 1) * $posts->perPage()) }}</a>
                @if($composerData)
                <x-icon-action type="submit" icon="quote" label="zitieren" form="post-composer" name="intent" value="quote:{{ $post->id }}" formnovalidate />
                @endif
                @can('update', $post)
                <x-icon-action icon="edit" label="editieren" :href="route('post.edit', $post)" />
                @endcan
                @can('delete', $post)
                <x-icon-action icon="delete" :label="$post->hasDurableElements() ? 'Inhalt löschen' : 'löschen'" :href="route('post.delete', $post)" />
                @endcan
                <x-icon-action icon="report" label="melden" href="#" />
                @can('viewIp', $post)
                <x-icon-action icon="ip" label="IP" :href="route('post.ip', $post)" />
                @endcan
            </p>
        </div>

        <div class="postcontent">
            @foreach($post->elements as $element)
                @if($element->type === \App\Support\PostElementType::MESSAGE && $element->message)
                    @include('post-element.message', ['message' => $element->message])
                @elseif($element->type === \App\Support\PostElementType::TRANSFER)
                    @include('post-element.transfer', ['element' => $element])
                @elseif($element->type === \App\Support\PostElementType::SCENE_TRANSITION)
                    @include('post-element.scene-transition', ['element' => $element])
                @elseif($element->type === \App\Support\PostElementType::POLL)
                    @include('post-element.poll', ['element' => $element])
                @endif
            @endforeach
        </div>
    </div>
    @empty
    <p>Keine Beiträge!</p>
    @endforelse

    @include('board._pagination', ['paginator' => $posts, 'baseUrl' => route('thread.view', $thread)])

    @if ($composerData)
        @include('draft.edit', $composerData)
    @endif
</x-main-layout>

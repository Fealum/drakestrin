<div class="index-cards index-dashboard">
    <section aria-labelledby="index-subscriptions-heading">
        <h2 id="index-subscriptions-heading" class="section-heading">Abonnierte Themen</h2>
        @if ($dashboard->threads->isEmpty())
            <p>Du hast noch keine Themen abonniert.</p>
        @else
            <ul role="list">
                @foreach ($dashboard->threads as $thread)
                    @php($unreadPost = $dashboard->firstUnreadPosts->get($thread->id))
                    <li>
                        <a href="{{ $unreadPost ? route('post.view', $unreadPost) : route('thread.view', ['thread' => $thread, 'page' => 'last']) }}">{{ $thread->name }}</a>
                        <small>
                            @if ($unreadPost)<strong>Ungelesen</strong> · @endif
                            <x-datetime :time="$thread->last_post_at" only-date="1" />
                        </small>
                    </li>
                @endforeach
            </ul>
        @endif
        <a class="index-card-link" href="{{ route('subscriptions.index') }}">Alle Abonnements</a>
    </section>

    <section aria-labelledby="index-drafts-heading">
        <h2 id="index-drafts-heading" class="section-heading">Entwürfe</h2>
        @if ($dashboard->drafts->isEmpty())
            <p>Du hast keine gespeicherten Entwürfe.</p>
        @else
            <ul role="list">
                @foreach ($dashboard->drafts as $draft)
                    <li>
                        <a href="{{ $draft->resumeUrl() }}">{{ $draft->displayTitle() }}</a>
                        <small>{{ $draft->thread_id ? 'Antwort' : 'Neues Thema' }} · <x-datetime :time="$draft->updated_at" only-date="1" /></small>
                    </li>
                @endforeach
            </ul>
        @endif
        <a class="index-card-link" href="{{ route('draft.index') }}">Alle Entwürfe</a>
    </section>

    <section aria-labelledby="index-conversations-heading">
        <h2 id="index-conversations-heading" class="section-heading">Konversationen</h2>
        @if ($dashboard->conversations->isEmpty())
            <p>Du hast noch keine Konversationen.</p>
        @else
            <ul role="list">
                @foreach ($dashboard->conversations as $conversation)
                    <li>
                        <a href="{{ route('conversation.view', $conversation->otherUser) }}">{{ $conversation->otherUser->name }}</a>
                        <small>
                            @if ($conversation->latestMessage->isUnreadFor(auth()->user()))<strong>Ungelesen</strong> · @endif
                            <x-datetime :time="$conversation->latestMessage->created_at" only-date="1" />
                        </small>
                    </li>
                @endforeach
            </ul>
        @endif
        <a class="index-card-link" href="{{ route('conversation') }}">Alle Konversationen</a>
    </section>
</div>

@inject('forumFormatter', 'App\Services\Board\ForumFormatter')

<x-forum-post :character="$post->character" :time="$post->time">
    @foreach ($post->elements as $element)
        @if ($element->message)
            {!! $forumFormatter->render($element->message->message, $element->message->smilies) !!}
        @endif
    @endforeach
</x-forum-post>

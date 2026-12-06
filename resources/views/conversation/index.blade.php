<x-main-layout title="Konversationen" css="conversation" :no-breadcrumbs="true">
    <ol id="conversations">
        @forelse ($conversations as $conversation)
        <li>
            <h4>
                @if ($conversation->latestMessage->isUnreadFor(auth()->user()))
                [ungelesen]
                @endif
                <a href="{{ route('user.view', $conversation->otherUser) }}"><x-avatar :subject="$conversation->otherUser" size="list" />{{ $conversation->otherUser->name }}</a>,
                <x-datetime :time="$conversation->latestMessage->created_at" />
                <a href="{{ route('conversation.view', $conversation->otherUser) }}">{{ $conversation->messageCount }} Nachricht{{ ($conversation->messageCount === 1) ? '' : 'en' }}</a>
            </h4>
            <p>
                {!! ($conversation->latestMessage->recipient_user_id === auth()->id()) ? '&#11106;' : '&#10550;' !!}
                @php
                    $message = $conversation->latestMessage->message;

                    $limit = 80;
                    $end = '…';

                    $limitedMessage = Str::limit($message, $limit, '');
                    $lastSpace = strrpos($limitedMessage, ' ');
                    
                    if ($limitedMessage !== $message) {
                        if ($lastSpace !== false) {
                            $limitedMessage = substr($limitedMessage, 0, $lastSpace) . $end;
                        } else {
                            $limitedMessage = Str::limit($message, $limit, $end);
                        }
                    }
                @endphp
                {{ $limitedMessage }}

            </p>
        </li>
        @empty
        <li><p>Noch keine Konversationen!</p></li>
        @endforelse
    </ol>
</x-main-layout>

<x-main-layout :title="'Konversation mit '. $user->name">
<form name="newMessage" action="{{ route('conversation.create', $user) }}" method="post">
    @csrf
<label class="visually-hidden" for="conversation-message">Nachricht</label>
<textarea class="textarea-bbcode" name="message" id="conversation-message"></textarea>
<input type="submit" value="Neue Nachricht erstellen" />
</form>
<ol>
@forelse ($messages as $message)
	<li><article>
        <h2 class="post-heading">
        @if ($message->sender_user_id === $user->id)
        <a href="{{ route('user.view', $message->sender) }}">{{ $message->sender->name }}</a>,
        @else
        Du,
        @endif
        <x-datetime :time="$message->created_at" />
		</h2>
	<div class="postcontent">{!! nl2br(e($message->message)) !!}</div>
	</article></li>
@empty
<li><p>Diese Konversation ist noch leer! Verfasse oben die erste Nachricht.</p></li>
@endforelse
</ol>
</x-main-layout>

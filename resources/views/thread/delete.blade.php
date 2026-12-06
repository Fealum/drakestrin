<x-main-layout :title="'Thema »'.$thread->name.'« löschen'" alt-title="Thema löschen" css="thread">
    <p>Bist Du Dir sicher, dass Du dieses Thema mit allen Beiträgen löschen möchtest?</p>
    <p>Beim Löschen dieses Themas {{ $postCount === 1 ? 'wird 1 Beitrag' : 'werden '.number_format($postCount, 0, ',', '.').' Beiträge' }} gelöscht.</p>

    @if ($thread->firstPost)
    @include('post._message-preview', ['post' => $thread->firstPost])
    @endif

    <form name="deletethread" action="{{ route('thread.destroy', $thread) }}" method="post">
        @csrf
        <input type="hidden" name="delete" value="1">
        <x-confirmation-actions :cancel-href="route('thread.view', $thread)" label="Thema löschen" name="submit" value="Thema löschen" />
    </form>
</x-main-layout>

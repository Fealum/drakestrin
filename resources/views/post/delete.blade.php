<x-main-layout :title="'Beitrag im Thema »'.$post->thread->name.'« löschen'" :alt-title="$post->hasDurableElements() ? 'Beitragsinhalt löschen' : 'Beitrag löschen'" css="thread">
    @if ($post->hasDurableElements())
    <p>Dieser Beitrag enthält eine Handlung, einen Szenenwechsel oder eine Umfrage und bleibt deshalb erhalten. Möchtest Du seinen geschriebenen Inhalt löschen?</p>
    @else
    <p>Bist Du Dir sicher, dass Du diesen Beitrag löschen möchtest?</p>
    @if ($deletesThread)
    <p class="notice notice_warning">Dies ist der letzte Beitrag in diesem Thema. Wenn Du ihn löschst, wird auch das Thema gelöscht.</p>
    @endif
    @endif

    @include('post._message-preview', ['post' => $post])

    @php($deleteLabel = $post->hasDurableElements() ? 'Inhalt löschen' : 'Beitrag löschen')
    <form name="deletepost" action="{{ route('post.destroy', $post) }}" method="post">
        @csrf
        <input type="hidden" name="delete" value="1">
        <x-confirmation-actions :cancel-href="route('post.view', $post)" :label="$deleteLabel" name="submit" :value="$deleteLabel" />
    </form>
</x-main-layout>

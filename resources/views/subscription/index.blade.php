@use('App\Support\ThreadEmailFrequency')

<x-main-layout title="Abonnements" css="board">
    <p><a href="{{ route('forum.settings') }}" class="fa-cog"> Forum-Einstellungen</a></p>
    @if ($subscriptions->isEmpty())
    <p>Du hast derzeit keine Themen abonniert.</p>
    @else
    <form class="form-fields" method="post" action="{{ route('subscriptions.update') }}">
        @csrf
        <x-validation-errors />
        <ol>
            @foreach ($subscriptions as $subscription)
            <li>
                <h2><a href="{{ route('thread.view', $subscription->thread) }}">{{ $subscription->thread->name }}</a>
                    @if ($unreadIds->contains($subscription->thread_id) && $firstUnreadPosts[$subscription->thread_id])
                    <a class="option new" href="{{ route('post.view', ['post' => $firstUnreadPosts[$subscription->thread_id]]) }}">(Neu)</a>
                    @endif
                </h2>
                <p class="small">im Forum {{ $subscription->thread->board?->name }}</p>
                @php($oldFrequency = old('subscriptions.'.$subscription->id))
                @php($selectedFrequency = (is_string($oldFrequency) ? ThreadEmailFrequency::tryFrom($oldFrequency) : null) ?? $subscription->email_frequency)
                <x-form.field :id="'frequency-'.$subscription->id" label="E-Mail-Benachrichtigung" :error-key="'subscriptions.'.$subscription->id">
                    <select {{ $component->controlAttributes() }} name="subscriptions[{{ $subscription->id }}]">
                        @foreach ($frequencies as $frequency)
                        <option value="{{ $frequency->value }}" @selected($selectedFrequency === $frequency)>{{ $frequency->label() }}</option>
                        @endforeach
                    </select>
                </x-form.field>
                <x-form.field :id="'remove-'.$subscription->id" label="Abonnement beenden">
                    <input {{ $component->controlAttributes() }} type="checkbox" name="remove[]" value="{{ $subscription->id }}" @checked(in_array($subscription->id, (array) old('remove', [])))>
                </x-form.field>
            </li>
            @endforeach
        </ol>
        <x-button type="submit" icon="save">Abonnements speichern</x-button>
        <x-button type="reset" icon="undo">Zurücksetzen</x-button>
    </form>
    @endif
</x-main-layout>

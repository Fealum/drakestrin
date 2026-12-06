<x-main-layout title="Abonnement beenden" css="board" :no-breadcrumbs="true">
    <p>Möchtest Du das Abonnement des Themas »{{ $subscription->thread?->name }}« beenden?</p>
    <form method="post" action="{{ URL::signedRoute('subscription.unsubscribe', ['subscription' => $subscription->id]) }}">
        @csrf
        <x-confirmation-actions :cancel-href="route('board')" label="Abonnement beenden" icon="bell-slash" />
    </form>
</x-main-layout>

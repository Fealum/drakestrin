@props(['id', 'icon', 'label', 'open' => false, 'danger' => false])

@pushOnce('feature-scripts')
    <script defer src="{{ \App\Support\PublicAsset::url('js/disclosure-dialog.js') }}"></script>
@endPushOnce

<x-icon-disclosure :id="$id" :icon="$icon" :label="$label" :open="$open" data-dialog {{ $attributes }}>
    <section data-dialog-content @if($danger) data-danger @endif aria-labelledby="{{ $id }}-title">
        <h4 id="{{ $id }}-title">{{ $label }}</h4>
        @if ($open && isset($errors) && $errors->any())
        <ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        @endif
        {{ $slot }}
        <footer data-dialog-controls hidden>
            <x-button data-dialog-close>Abbrechen</x-button>
        </footer>
    </section>
</x-icon-disclosure>

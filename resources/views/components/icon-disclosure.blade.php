@props(['icon', 'label'])

<details {{ $attributes }}>
    <summary class="icon-action" title="{{ $label }}" aria-label="{{ $label }}">
        <x-icon :name="$icon" /><span class="icon-action-label">{{ $label }}</span>
    </summary>
    {{ $slot }}
</details>

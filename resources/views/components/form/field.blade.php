<p {{ $attributes->class('form-field') }}>
    <label for="{{ $id }}">{{ $label }}</label>
    {{ $slot }}
    @if ($hint !== null)
    <small class="form-field-hint" id="{{ $id }}-hint">{{ $hint }}</small>
    @endif
    @if ($error !== null)
    <span class="alert" id="{{ $id }}-error">{{ $error }}</span>
    @endif
</p>

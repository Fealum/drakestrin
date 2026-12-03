@props(['formname', 'inputname', 'displayname', 'type' => 'text', 'maxlength' => false, 'autofocus' => false, 'required' => false, 'value' => null, 'placeholder' => null])

<p>
    <label for="{{ $inputname }}">{{ $displayname }}: </label>
    <input type="{{ $type }}" name="{{ $inputname }}" id="{{ $inputname }}"
        @if ($maxlength) maxlength="{{ $maxlength }}" @endif
        @if ($value !== null) value="{{ $value }}" @endif
        @if ($placeholder) placeholder="{{ $placeholder }}" @endif
        @if ($autofocus) autofocus @endif
        @if ($required) required @endif
        @error($inputname) aria-invalid="true" aria-describedby="{{ $inputname }}-error" @enderror
        {{ $attributes }}
    />
    @error($inputname)
    <span class="alert" id="{{ $inputname }}-error">{{ $message }}</span>
    @enderror
</p>

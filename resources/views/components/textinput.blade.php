@props(['formname', 'inputname', 'displayname', 'type' => 'text', 'maxlength' => false, 'autofocus' => false, 'required' => false, 'value' => null, 'placeholder' => null])

@php($inputAttributes = $attributes)

<x-form.field :id="$inputAttributes->get('id', $inputname)" :label="$displayname.':'" :error-key="$inputname">
    <input type="{{ $type }}" name="{{ $inputname }}" {{ $component->controlAttributes($inputAttributes) }}
        @if ($maxlength) maxlength="{{ $maxlength }}" @endif
        @if ($value !== null) value="{{ $value }}" @endif
        @if ($placeholder) placeholder="{{ $placeholder }}" @endif
        @if ($autofocus) autofocus @endif
        @if ($required) required @endif
    />
</x-form.field>

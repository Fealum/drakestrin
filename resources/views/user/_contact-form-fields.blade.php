<x-validation-errors />
<x-form.field id="protocol_id" label="Protokoll">
    <select {{ $component->controlAttributes() }} name="protocol_id">
        @foreach ($protocols as $protocol)
        <option label="{{ $protocol->name }}" value="{{ $protocol->id }}" @selected((int) old('protocol_id', $contact?->protocol_id) === $protocol->id)>{{ $protocol->name }}</option>
        @endforeach
    </select>
</x-form.field>
<x-form.field id="contact" label="Kontakt">
    <input {{ $component->controlAttributes() }} type="text" name="contact" value="{{ old('contact', $contact?->contact) }}" required>
</x-form.field>

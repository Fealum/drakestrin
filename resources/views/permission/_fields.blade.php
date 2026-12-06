<x-validation-errors />

<x-form.field id="recipient_type" label="Art des Rechteempfängers">
    <select {{ $component->controlAttributes() }} name="recipient_type" required>
        @foreach ($recipientTypes as $value => $label)
        <option value="{{ $value }}" @selected((int) old('recipient_type', $permission?->recipient_type ?? 4) === $value)>{{ $label }} ({{ $value }})</option>
        @endforeach
    </select>
</x-form.field>

<x-form.field id="recipient_id" label="ID des Rechteempfängers">
    <input {{ $component->controlAttributes() }} type="number" name="recipient_id" value="{{ old('recipient_id', $permission?->recipient_id) }}" min="0" required>
</x-form.field>

<x-form.field id="permit_id" label="Recht">
    <select {{ $component->controlAttributes() }} name="permit_id" required>
        @foreach ($permits as $permit)
        <option value="{{ $permit->id }}" @selected((int) old('permit_id', $permission?->permit_id) === $permit->id)>{{ $permit->name }} ({{ $permit->id }})</option>
        @endforeach
    </select>
</x-form.field>

<x-form.field id="value" label="Wert">
    <select {{ $component->controlAttributes() }} name="value" required>
        @php($selectedValue = (string) old('value', $permission?->value))
        <option value="0" @selected($selectedValue === '0')>0 - nein</option>
        <option value="1" @selected($selectedValue === '1')>1 - eigene</option>
        <option value="2" @selected($selectedValue === '2')>2 - alle</option>
    </select>
</x-form.field>

@if ($stock->isNotEmpty())
<fieldset>
    <legend>Fracht</legend>
    @foreach ($stock->groupBy(fn ($row) => $row->pickerGroupKey()) as $group)
    @php($row = $group->first())
    @php($amount = old('_freight_form') === $formId ? old('cargo_quantity.'.$row->id) : null)
    <label class="inventory-item-choice">
        <input type="checkbox" name="cargo[{{ $row->id }}]" value="1" @checked(old('_freight_form') === $formId && old('cargo.'.$row->id))>
        <x-inventory-item :inventory="$row" :quantity-name="'cargo_quantity['.$row->id.']'"
            :quantity-value="$amount ?? ($row->item->stackable ? $row->makeunitary() : $group->count())"
            :show-quantity="$row->item->stackable || $group->count() > 1" />
    </label>
    @endforeach
</fieldset>
@endif

@if ($items)
<span class="company-recipe-items">
    @foreach ($items as $item)
    @php($itemName = $item['name'] ?: 'Unbekannter Gegenstand')
    @php($image = $artwork->get($item['item_id']))
    <span title="{{ $item['quantity'] }} × {{ $itemName }}">
        @if ($image !== null)
        <img src="{{ asset('images/item/'.$image.'.png') }}" alt="" loading="lazy" width="24" height="24">
        @if ($item['quantity'] > 1)<small>{{ $item['quantity'] }}</small>@endif
        @else
        {{ $item['quantity'] > 1 ? $item['quantity'].' × ' : '' }}{{ $itemName }}
        @endif
    </span>
    @endforeach
</span>
@endif

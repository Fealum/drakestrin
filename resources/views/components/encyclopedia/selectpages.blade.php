@foreach ($pages as $page)
    <option value="{{ $page->id }}"
        @if ($page->id === $obj->id)
        disabled="disabled"
        @endif
        @selected((int) old('parent', $obj->page_id) === $page->id)
        >
        @for ($i = 0; $i < $level; $i++)
        —
        @endfor
        {{ $page->name }}
    </option>
    @if ($page->children && $page->id !== $obj->id)
    <x-encyclopedia.selectpages :pages="$page->children" :level="$level + 1" :obj="$obj"/>
    @endif
@endforeach

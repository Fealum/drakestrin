@php($choices = collect(['' => ['name' => 'Noch offen']])->union($choices))

<div class="background-picker" style="--choice-count: {{ $choices->count() }}">
    @foreach ($choices as $key => $choice)
        @php($id = $name.'-'.($key === '' ? 'unset' : $key))
        <div class="background-picker-choice">
            <label for="{{ $id }}">
                <input type="radio" id="{{ $id }}" name="{{ $name }}" value="{{ $key }}"
                    aria-describedby="{{ $key === '' ? $name.'-prompt' : $id.'-description' }}"
                    @checked((string) $selected === (string) $key)>
                <span>{{ $choice['name'] }}</span>
            </label>
            @isset($choice['description'])
                <div class="background-picker-description">
                    <p id="{{ $id }}-description">{{ $choice['description'] }}</p>
                    @isset($choice['url'])
                        <a href="{{ $choice['url'] }}" aria-label="{{ $choice['name'] }} im Kompendium">Im Kompendium lesen</a>
                    @endisset
                </div>
            @endisset
        </div>
    @endforeach
    <div class="background-picker-description background-picker-prompt">
        <p id="{{ $name }}-prompt">{{ $prompt }}</p>
    </div>
</div>
@error($name) <p class="notice notice_error">{{ $message }}</p> @enderror

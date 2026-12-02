@props([
    'character' => null,
    'name' => null,
    'initial' => null,
    'time' => null,
    'unread' => false,
])

<div {{ $attributes->class('post') }}>
    @if ($character || $initial)
        <x-avatar :subject="$character" :initial="$initial" size="post" :alt="$character ? null : ''" />
    @endif

    <div class="postuser">
        <h4>
            @if ($unread)
                <span class="option new">(Neu)</span>
            @endif
            @if ($character)
                <a href="{{ route('user.character', $character) }}">{{ $character->name }}</a>
            @elseif ($name)
                <span class="post-author">{{ $name }}</span>
            @else
                Unbekannter Charakter
            @endif
            @if ($time !== null)
                <span class="datetime"><x-datetime :time="$time" /></span>
            @endif
        </h4>
        @isset($actions)
            <p>{{ $actions }}</p>
        @endisset
    </div>

    <div class="postcontent">{{ $slot }}</div>
</div>

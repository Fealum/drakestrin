@props([
    'character' => null,
    'name' => null,
    'initial' => null,
    'time' => null,
    'unread' => false,
    'headingLevel' => 2,
])

<article {{ $attributes->class('post forum-post') }}>
    @if ($character || $initial)
        <x-avatar :subject="$character" :initial="$initial" size="post" alt="" />
    @endif

    <header class="postuser">
        <h{{ $headingLevel }} class="post-heading">
            @if ($unread)
                <x-icon name="new" /><span class="visually-hidden">(Neu)</span>
            @endif
            @if ($character)
                <a href="{{ route('user.character', $character) }}">{{ $character->name }}</a>
            @elseif ($name)
                <span class="post-author">{{ $name }}</span>
            @else
                Unbekannter Charakter
            @endif
            @if ($time !== null)
                <x-datetime :time="$time" />
            @endif
        </h{{ $headingLevel }}>
        @isset($actions)
            <p>{{ $actions }}</p>
        @endisset
    </header>

    <div class="postcontent">{{ $slot }}</div>
</article>

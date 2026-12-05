<x-main-layout title="Mitglieder" css="user" :paginator="$users">
    @push('scripts')
    <script defer src="{{ asset('js/character-list.js') }}"></script>
    @endpush

    <h2 class="section-heading">Sortieren</h2>
    <p>Nach:
        <a href="{{ route('user.viewall', ['order' => 'name,a']) }}">Namen</a> <a href="{{ route('user.viewall', ['order' => 'name,d']) }}">&nbsp;&darr;&nbsp;</a>,
        <a href="{{ route('user.viewall', ['order' => 'regdate,a']) }}">Registrierungsdatum</a> <a href="{{ route('user.viewall', ['order' => 'regdate,d']) }}">&nbsp;&darr;&nbsp;</a>,
        <a href="{{ route('user.viewall', ['order' => 'lastvisit,a']) }}">letztem Besuch</a> <a href="{{ route('user.viewall', ['order' => 'lastvisit,d']) }}">&nbsp;&darr;&nbsp;</a>,
        <a href="{{ route('user.viewall', ['order' => 'post,a;name,a']) }}">Beiträgen</a> <a href="{{ route('user.viewall', ['order' => 'post,d;name,d']) }}">&nbsp;&darr;&nbsp;</a>,
        <a href="{{ route('user.viewall', ['order' => 'postsperday,a;name,a']) }}">Beiträgen pro Tag</a> <a href="{{ route('user.viewall', ['order' => 'postsperday,d;name,d']) }}">&nbsp;&darr;&nbsp;</a>.
    </p>

    <h2 class="section-heading">Ergebnisse</h2>
    <x-pagination :paginator="$users" :base-url="route('user.viewall', ['order' => $order])" label="Mitgliederseiten oberhalb der Liste" />
    <ol class="users">
        @foreach ($users as $user)
        <li>
            <div>
                <p>
                    <a href="{{ route('user.view', $user) }}">
                        <x-avatar :subject="$user" size="post" alt="" />
                        {{ $user->name }}
                    </a>
                </p>
                <p class="small">
                    <a href="{{ route('board.filter', ['filter' => 'user_contains:'.$user->id]) }}">{{ number_format($user->post_count ?? 0, 0, ',', '.') }} Beiträge</a>
                    seit <x-datetime :time="$user->regdate" only-date="1" />
                    ({{ number_format($user->postsPerDay(), 2, ',', '.') }} / Tag)
                </p>
                <p class="small">Letzter Besuch: <x-datetime :time="$user->lastvisit" /></p>
            </div>
            @if ($user->characters->isNotEmpty())
            <ol data-character-list role="list">
                @foreach ($user->characters as $character)
                    @include('user._character-list-item', ['character' => $character])
                @endforeach
                @include('user._show-characters')
            </ol>
            @endif
        </li>
        @endforeach
    </ol>
    <x-pagination :paginator="$users" :base-url="route('user.viewall', ['order' => $order])" label="Mitgliederseiten unterhalb der Liste" />
</x-main-layout>

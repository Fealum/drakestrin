<x-main-layout :title="$user->name" css="user_id">
    @push('scripts')
    <script defer src="{{ asset('js/character-list.js') }}"></script>
    @endpush

    <x-avatar :subject="$user" size="full" />
    @if ($user->usertext)
    <p id="usertext" @class(['usertext_long' => mb_strlen($user->usertext) > 80])>{!! nl2br(e($user->usertext)) !!}</p>
    @endif

    <ul class="columns profile-sections" role="list">
        <li><h2 class="profile-heading">Aktivität</h2>
            <ol>
                <li><em>Mitglied seit:</em> <x-datetime :time="$user->regdate" /></li>
                <li><em>Letzter Besuch:</em> <x-datetime :time="$user->lastvisit" /></li>
                <li><em>Beiträge insgesamt:</em> <a href="{{ route('board.filter', ['filter' => 'user_contains:'.$user->id]) }}">{{ number_format($user->post_count ?? 0, 0, ',', '.') }}</a></li>
                <li><em>Beiträge pro Tag:</em> {{ number_format($user->postsPerDay(), 2, ',', '.') }}</li>
            </ol>
        </li>
        @if ($user->groups->isNotEmpty())
        <li><h2 class="profile-heading">Gruppen</h2>
            <ol>
                @foreach ($user->groups as $group)
                <li><a href="{{ route('group.view', $group) }}">{{ $group->name }}</a></li>
                @endforeach
            </ol>
        </li>
        @endif
        <li><h2 class="profile-heading">Charaktere</h2>
            @if ($user->characters->isNotEmpty() || $canCreateCharacter)
            <ul id="user_characters" role="list" data-character-list>
                @foreach ($user->characters as $character)
                    @include('user._character-list-item', ['character' => $character])
                @endforeach
                @if ($canCreateCharacter)
                <li id="createchar">
                    <form name="createcharacter" action="{{ route('user.create_character', $user) }}" method="post">
                        @csrf
                        <p class="small"><img src="{{ asset('css/img/newchar.png') }}" alt=""><label for="profile-character-name" class="visually-hidden">Neuer Charakter</label><input id="profile-character-name" type="text" name="name" maxlength="85" placeholder="Neuer Charakter" required><input type="submit" value="erstellen" name="submit"></p>
                        <p class="small">&nbsp;</p>
                    </form>
                </li>
                @endif
                @include('user._show-characters')
            </ul>
            @endif
        </li>
        <li><h2 class="profile-heading">Informationen
            @if ($canEdit)
            <x-icon-action icon="edit" label="editieren" :href="route('user.edit', $user)" />
            @endif
        </h2>
            <ol>
                @if ((int) $user->gender > 0)
                <li><em>Geschlecht:</em> {{ match ((int) $user->gender) { 1 => 'männlich', 2 => 'weiblich', default => 'anderes' } }}</li>
                @endif
                @if ((int) $user->birthday > 0)
                <li><em>Geburtstag:</em> {{ $user->birthday }}</li>
                @endif
                @if ($user->location)
                <li><em>Herkunft:</em> {{ $user->location }}</li>
                @endif
                @if ($user->interests)
                <li><em>Interessen:</em> {{ $user->interests }}</li>
                @endif
                @if ($user->work)
                <li><em>Amt oder Beruf:</em> {{ $user->work }}</li>
                @endif
            </ol>
        </li>
        @if ($user->contacts->isNotEmpty() || $canEdit || auth()->check())
        <li><h2 class="profile-heading">Kontakt
            @if ($canEdit)
            <x-icon-action icon="create" label="neue Kontaktmöglichkeit hinzufügen" :href="route('user.create_contact', $user)" />
            @endif
        </h2>
            @if ($user->contacts->isNotEmpty() || auth()->check())
            <ol>
                @auth
                    @if (auth()->id() !== $user->id)
                    <li><a href="{{ route('conversation.view', $user) }}">Private Konversation</a></li>
                    @endif
                @endauth
                @foreach ($user->contacts as $contact)
                @php($protocol = $contact->protocol)
                <li><em>{{ $protocol?->name }}:</em>
                    @if ($protocol?->link)
                    <a href="{{ str_replace('\\1', $contact->contact, $protocol->link) }}">{{ $contact->contact }}</a>
                    @else
                    {{ $contact->contact }}
                    @endif
                    @if ($canEdit)
                    <x-icon-action icon="edit" label="Kontaktmöglichkeit bearbeiten" :href="route('user.edit_contact', $contact)" />
                    <x-icon-action icon="delete" label="Kontaktmöglichkeit löschen" :href="route('user.delete_contact', $contact)" />
                    @endif
                </li>
                @endforeach
            </ol>
            @endif
        </li>
        @endif
    </ul>
</x-main-layout>

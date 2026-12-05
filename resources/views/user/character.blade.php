@inject('forumFormatter', 'App\Services\Board\ForumFormatter')
<x-main-layout :title="$character->name" css="user_id" :paginator="$transfers">
    @if ($character->avatar)
    <x-avatar :subject="$character" size="full" />
    @endif
    @if ($character->usertext)
    <div id="usertext" @class(['usertext_long' => mb_strlen($character->usertext) > 80])>{!! $forumFormatter->render($character->usertext) !!}</div>
    @endif

    <ul class="columns profile-sections" role="list">
        <li><h2 class="profile-heading">Aktivität</h2>
            <ol>
                <li><em>Charakter erstellt:</em> <x-datetime :time="$character->regdate" /></li>
                @if ($character->user)
                <li><em>Übergeordneter Nutzer:</em> <a href="{{ route('user.view', $character->user) }}">{{ $character->user->name }}</a></li>
                @endif
                <li><em>Beiträge insgesamt:</em> <a href="{{ route('board.filter', ['filter' => 'char_contains:'.$character->id]) }}">{{ number_format($character->post_count ?? 0, 0, ',', '.') }}</a></li>
                <li><em>Beiträge pro Tag:</em> {{ number_format($character->postsPerDay(), 2, ',', '.') }}</li>
            </ol>
        </li>
        <li><h2 class="profile-heading">Informationen
            @if ($canEdit)
            <x-icon-action icon="edit" label="editieren" :href="route('user.edit_character', $character)" />
            @endif
        </h2>
            <ol>
                @if ((int) $character->gender > 0)
                <li><em>Geschlecht:</em> {{ (int) $character->gender === 1 ? 'männlich' : 'weiblich' }}</li>
                @endif
                @if ((int) $character->birthday > 0)
                <li><em>Geburtstag:</em> {{ $character->birthday }}</li>
                @endif
                @if ($peopleName = config('character_backgrounds.people')[$character->people_key][0] ?? null)
                <li><em>Volk:</em> {{ $peopleName }}</li>
                @endif
                @php($originName = $character->origin_outside_realm ? config('character_backgrounds.outside_realm.name') : $character->originProvince?->name)
                @if ($character->location || $originName)
                <li><em>Herkunft:</em> {{ implode(', ', array_unique(array_filter([$character->location, $originName]))) }}</li>
                @endif
                @if ($character->interests)
                <li><em>Interessen:</em> {{ $character->interests }}</li>
                @endif
                @if ($character->work)
                <li><em>Amt oder Beruf:</em> {{ $character->work }}</li>
                @endif
            </ol>
        </li>
        @if ($character->territories->isNotEmpty())
        <li><h2 class="profile-heading">Lehen</h2>
            <ol>
                @foreach ($character->territories as $territory)
                <li class="territory_info">
                    <a href="{{ route('territory.view', $territory) }}">
                        <img src="{{ route('territory.legacy_coat_of_arms', ['file' => $territory->id.'.png']) }}" alt="Wappen von {{ $territory->name }}">
                        {{ $territory->rulerTitle() }} von {{ $territory->name }}
                    </a>
                </li>
                @endforeach
            </ol>
        </li>
        @endif
        @if ($character->inventory->isNotEmpty())
        <li><h2 class="profile-heading">Besitz</h2>
            <ol class="inventory">
                @foreach ($character->inventory as $inventory)
                <li><x-inventory-item :inventory="$inventory" /></li>
                @endforeach
            </ol>
        </li>
        @endif
    </ul>

    @if ($character->companies->isNotEmpty())
    <h3>Betriebe</h3>
    <ol>
        @foreach ($character->companies as $company)
        <li><a href="{{ route('company.view', $company) }}">{{ $company->name }}</a>: {{ $company->description }}</li>
        @endforeach
    </ol>
    @endif

    @include('transfer._ledger', ['transfers' => $transfers])
</x-main-layout>

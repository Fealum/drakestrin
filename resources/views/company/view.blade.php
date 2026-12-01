<x-main-layout :title="$company->name" css="company_view">
    @if ($canEdit)
    <x-slot:headingActions>
        <x-icon-action icon="edit" label="Betrieb bearbeiten" :href="route('company.edit', $company)" />
    </x-slot:headingActions>
    @endif
    @if ($errors->any())
    <div class="notice notice_error">
        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif

    <p>{{ $company->description }}</p>
    @if ($company->sites->count() === 1 && $company->sites->first()?->location)
    <p>Standort: <a href="{{ route('location.view', $company->sites->first()->location) }}">{{ $company->sites->first()->location->name }}</a></p>
    @endif

    <section class="company-people" aria-labelledby="company-owners-heading">
        <h3 id="company-owners-heading">Eigentümer</h3>
        <ol>
            @foreach ($company->owners as $owner)
            <li>
                <a href="{{ route('user.character', $owner->character) }}">{{ $owner->character?->name ?? 'Unbekannter Charakter' }}</a>
                @if (auth()->check() && (int) $owner->character?->user_id === (int) auth()->id() && $company->owners->count() > 1)
                <x-icon-dialog id="company-leave-owner-{{ $owner->id }}" icon="delete" label="Als Eigentümer ausscheiden" :danger="true" :open="old('_company_dialog') === 'company-leave-owner-'.$owner->id">
                    <form action="{{ route('company.owner.destroy', ['company' => $company, 'owner' => $owner]) }}" method="post">
                        @csrf @method('delete')
                        <input type="hidden" name="_company_dialog" value="company-leave-owner-{{ $owner->id }}">
                        <p>Dieser Charakter verliert seine Eigentümerrechte. Die übrigen Eigentümer bleiben unverändert.</p>
                        <label><input type="checkbox" name="confirmed" value="1" required>
                            {{ $owner->character->name }} soll als Eigentümer ausscheiden.
                        </label>
                        <x-button type="submit">Ausscheiden bestätigen</x-button>
                    </form>
                </x-icon-dialog>
                @endif
            </li>
            @endforeach
        </ol>
        @if ($canManageOwners)
        <form action="{{ route('company.owner.store', $company) }}" method="post">
            @csrf
            <x-character-selector name="character_id" input-id="company-owner-character" :endpoint="route('board.ajax_get_chars')" label="Miteigentümer" placeholder="Charakter suchen ..." />
            <button type="submit">Miteigentümer ernennen</button>
        </form>
        @endif
    </section>

    <section class="company-people" aria-labelledby="company-representatives-heading">
        <h3 id="company-representatives-heading">Geschäftsführung</h3>
        <ol>
            @foreach ($company->representatives->where('role', \App\Support\CompanyRepresentativeRole::MANAGER) as $representative)
            <li>
                <a href="{{ route('user.character', $representative->character) }}">{{ $representative->character?->name ?? 'Unbekannter Charakter' }}</a>
                @if ($canManageManagers)
                <form class="company-inline-form" action="{{ route('company.representative.destroy', ['company' => $company, 'representative' => $representative]) }}" method="post">
                    @csrf @method('delete')
                    <button type="submit">Bevollmächtigung beenden</button>
                </form>
                @endif
            </li>
            @endforeach
        </ol>

        @if ($canManageManagers)
        <form action="{{ route('company.representative.store', $company) }}" method="post">
            @csrf
            <input type="hidden" name="role" value="manager">
            <x-character-selector name="character_id" input-id="company-manager-character" :endpoint="route('board.ajax_get_chars')" label="Geschäftsführung" placeholder="Charakter suchen ..." />
            <button type="submit">Geschäftsführung ernennen</button>
        </form>
        @endif

    </section>

    @if ($canManage)
    <details class="company-add-site">
        <summary>Weiteren Standort anlegen</summary>
        <form action="{{ route('company.site.store', $company) }}" method="post">
            @csrf
            <label>Name <input name="name" maxlength="255" required></label>
            <label>Ort
                <select name="location_id" required>
                    @foreach ($locations as $location)<option value="{{ $location['id'] }}">{{ $location['label'] }}</option>@endforeach
                </select>
            </label>
            <button type="submit">Standort anlegen</button>
        </form>
    </details>
    @endif

    @if ($company->sites->count() > 1)
    <ul class="company-site-tabs" aria-label="Standorte">@foreach ($company->sites as $site)<li><a href="#site-{{ $site->id }}">{{ $site->name }}</a></li>@endforeach</ul>
    @endif

    <div class="company-sites @if($company->sites->count() > 1) company-sites--tabs @endif">
        @foreach ($company->sites as $site)
        @include('company._site', ['site' => $site])
        @endforeach
    </div>

    @include('transfer._ledger', ['transfers' => $transfers])
</x-main-layout>

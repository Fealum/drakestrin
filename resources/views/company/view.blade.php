<x-main-layout :title="$company->name" css="company_view" :paginator="$transfers">
    @php($companyErrorsId = 'company-validation-errors')
    @push('scripts')
    <script defer src="{{ asset('js/company-site-navigation.js') }}"></script>
    @endpush
    @push('styles')
        <style>
            @layer pages {
            @foreach ($company->sites as $site)
            #company-site-area:not([data-site-navigation-enhanced]):has(> #site-{{ $site->id }}:target) #company-site-tabs a[href="#site-{{ $site->id }}"],
            @endforeach
            #company-site-area:not([data-site-navigation-enhanced]):has(> #company-add-site:target) #company-site-tabs a[href="#company-add-site"],
            #company-site-area:not([data-site-navigation-enhanced], :has(> section:target)) #company-site-tabs li:first-child > a {
                --site-tab-accent: var(--control-green);
            }
            }
        </style>
    @endpush
    @if ($canEdit)
    <x-slot:headingActions>
        <x-icon-action icon="edit" label="Betrieb bearbeiten" :href="route('company.edit', $company)" />
    </x-slot:headingActions>
    @endif
    @if (filled($company->description))
    <p id="company-introduction">{{ $company->description }}</p>
    @endif

    <section id="company-people" aria-labelledby="company-people-heading">
    <h2 id="company-people-heading" class="visually-hidden">Betriebsleitung</h2>
    <section class="company-people" aria-labelledby="company-owners-heading">
        <header>
            <h3 id="company-owners-heading">Eigentümer</h3>
            @if ($canManageOwners)
            <x-icon-dialog id="company-add-owner" icon="create" label="Miteigentümer ernennen" :open="old('_company_dialog') === 'company-add-owner'" :error-summary-id="$companyErrorsId">
                <form action="{{ route('company.owner.store', $company) }}" method="post">
                    @csrf
                    <input type="hidden" name="_company_dialog" value="company-add-owner">
                    <x-character-selector name="character_id" input-id="company-owner-character" :endpoint="route('board.ajax_get_chars')" label="Miteigentümer" placeholder="Charakter suchen ..." :value="old('_company_dialog') === 'company-add-owner' ? old('character_id') : null" />
                    <x-button type="submit">Miteigentümer ernennen</x-button>
                </form>
            </x-icon-dialog>
            @endif
        </header>
        <ul role="list">
            @foreach ($company->owners as $owner)
            <li>
                <x-character-link :character="$owner->character" />
                @if (auth()->check() && (int) $owner->character?->user_id === (int) auth()->id() && $company->owners->count() > 1)
                <x-icon-dialog id="company-leave-owner-{{ $owner->id }}" icon="delete" label="Als Eigentümer ausscheiden" :danger="true" :open="old('_company_dialog') === 'company-leave-owner-'.$owner->id" :error-summary-id="$companyErrorsId">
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
        </ul>
    </section>

    <section class="company-people" aria-labelledby="company-representatives-heading">
        <header>
            <h3 id="company-representatives-heading">Geschäftsführung</h3>
            @if ($canManageManagers)
            <x-icon-dialog id="company-add-manager" icon="create" label="Geschäftsführung ernennen" :open="old('_company_dialog') === 'company-add-manager'" :error-summary-id="$companyErrorsId">
                <form action="{{ route('company.representative.store', $company) }}" method="post">
                    @csrf
                    <input type="hidden" name="_company_dialog" value="company-add-manager">
                    <input type="hidden" name="role" value="manager">
                    <x-character-selector name="character_id" input-id="company-manager-character" :endpoint="route('board.ajax_get_chars')" label="Geschäftsführung" placeholder="Charakter suchen ..." :value="old('_company_dialog') === 'company-add-manager' ? old('character_id') : null" />
                    <x-button type="submit">Geschäftsführung ernennen</x-button>
                </form>
            </x-icon-dialog>
            @endif
        </header>
        <ul role="list">
            @foreach ($company->representatives->where('role', \App\Support\CompanyRepresentativeRole::MANAGER) as $representative)
            <li>
                <x-character-link :character="$representative->character" />
                @if ($canManageManagers)
                <x-icon-dialog id="company-dismiss-manager-{{ $representative->id }}" icon="delete" label="Bevollmächtigung beenden" :danger="true">
                    <form action="{{ route('company.representative.destroy', ['company' => $company, 'representative' => $representative]) }}" method="post">
                        @csrf @method('delete')
                        <p>{{ $representative->character?->name ?? 'Dieser Charakter' }} verliert die Befugnisse der Geschäftsführung.</p>
                        <x-button type="submit">Bevollmächtigung beenden</x-button>
                    </form>
                </x-icon-dialog>
                @endif
            </li>
            @endforeach
        </ul>

    </section>
    </section>

    <section id="company-site-area" aria-labelledby="company-sites-heading" data-company-sites>
    <h2 id="company-sites-heading" class="visually-hidden">Standorte</h2>
    @if ($company->sites->count() > 1)
    <ul id="company-site-tabs" aria-label="Standorte" data-site-tabs>
        @foreach ($company->sites as $site)
        <li><a href="#site-{{ $site->id }}">
            {{ $site->name }}
            @if ((int) $company->headquarters_site_id === (int) $site->id)
            <span class="company-headquarters" role="img" aria-label="Hauptsitz" title="Hauptsitz"><x-icon name="star" /><span class="icon-action-label">Hauptsitz</span></span>
            @endif
        </a></li>
        @endforeach
        @if ($canManage)
        <li><x-icon-action icon="create" label="Weiteren Standort anlegen" href="#company-add-site" /></li>
        @endif
    </ul>
    @endif

        @foreach ($company->sites as $site)
        @include('company._site', ['site' => $site])
        @endforeach
        @if ($canManage)
        @php($addingSite = old('_company_dialog') === 'company-add-site')
        <section id="company-add-site" aria-labelledby="company-add-site-heading" data-site-panel>
            <h3 id="company-add-site-heading">Weiteren Standort anlegen</h3>
            @if ($addingSite)
                <x-validation-errors :id="$companyErrorsId" />
            @endif
            <form class="form-fields" action="{{ route('company.site.store', $company) }}" method="post">
                @csrf
                <input type="hidden" name="_company_dialog" value="company-add-site">
                <x-form.field id="company-add-site-name" label="Name" error-key="name" :show-error="$addingSite">
                    <input {{ $component->controlAttributes() }} name="name" value="{{ $addingSite ? old('name') : '' }}" maxlength="255" required>
                </x-form.field>
                <x-form.field id="company-add-site-location" label="Ort" error-key="location_id" :show-error="$addingSite">
                    <select {{ $component->controlAttributes() }} name="location_id" required>
                        @foreach ($locations as $location)
                        <option value="{{ $location['id'] }}" @selected($addingSite && (int) old('location_id') === (int) $location['id'])>{{ $location['label'] }}</option>
                        @endforeach
                    </select>
                </x-form.field>
                <x-button type="submit">Standort anlegen</x-button>
                @if ($company->sites->count() === 1)
                <a href="#site-{{ $company->sites->first()->id }}">Abbrechen</a>
                @endif
            </form>
        </section>
        @endif
    </section>

    @include('transfer._ledger', ['transfers' => $transfers, 'heading' => 'Warenverkehr des Betriebs'])

    {{-- Active forms render this summary first. Otherwise it belongs above the page content. --}}
    <x-slot:feedback><x-validation-errors :id="$companyErrorsId" /></x-slot:feedback>
</x-main-layout>

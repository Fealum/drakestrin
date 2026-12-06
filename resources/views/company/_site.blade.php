@php($implicitSite = $company->sites->count() === 1 && $site->location_id !== null)
@php($canRelocateSite = $site->location_id === null || (! $site->inventory_exists && $site->workers->isEmpty() && ! $site->openFreight?->isNotEmpty()))
@php($canManageWorkers = auth()->user()?->can('manageWorkers', $site) ?? false)
<section id="site-{{ $site->id }}" data-site-panel @unless($implicitSite) aria-labelledby="site-{{ $site->id }}-heading" @endunless>
    <header>
    @unless ($implicitSite)
        <h3 id="site-{{ $site->id }}-heading">{{ $site->name }}</h3>
    @endunless

    @can('update', $site)
    @php($siteFormId = 'company-edit-site-'.$site->id)
    @php($editingSite = old('_company_dialog') === $siteFormId)
    <x-icon-dialog :id="$siteFormId" icon="edit" label="Standort bearbeiten" :open="$editingSite" :error-summary-id="$companyErrorsId">
        <form class="form-fields" action="{{ route('company.site.update', ['company' => $company, 'site' => $site]) }}" method="post">
            @csrf @method('put')
            <input type="hidden" name="_company_dialog" value="{{ $siteFormId }}">
            <x-form.field :id="$siteFormId.'-name'" label="Name" error-key="name" :show-error="$editingSite">
                <input {{ $component->controlAttributes() }} name="name" value="{{ $editingSite ? old('name', $site->name) : $site->name }}" maxlength="255" required>
            </x-form.field>
            <x-form.field :id="$siteFormId.'-location'" label="Ort" error-key="location_id" :show-error="$editingSite"
                :hint="$canRelocateSite ? null : 'Der Ort kann nur ohne Inventar, Beschäftigte oder laufende Frachtfahrten geändert werden.'">
                <select {{ $component->controlAttributes() }} name="location_id" @disabled(!$canRelocateSite) required>
                    <option value="">Ort auswählen</option>
                    @foreach ($locations as $location)
                    <option value="{{ $location['id'] }}" @selected((int) ($canRelocateSite && $editingSite ? old('location_id', $site->location_id) : $site->location_id) === (int) $location['id'])>{{ $location['label'] }}</option>
                    @endforeach
                </select>
            </x-form.field>
            @unless ($canRelocateSite)
            <input type="hidden" name="location_id" value="{{ $site->location_id }}">
            @endunless
            <x-button type="submit">Standort speichern</x-button>
        </form>
        @if ((int) $company->headquarters_site_id !== (int) $site->id && $site->location_id)
        <form action="{{ route('company.site.headquarters', ['company' => $company, 'site' => $site]) }}" method="post">
            @csrf @method('patch')
            <x-button type="submit">Zum Hauptsitz bestimmen</x-button>
        </form>
        <form action="{{ route('company.site.destroy', ['company' => $company, 'site' => $site]) }}" method="post">
            @csrf @method('delete')
            <x-button type="submit">Standort löschen</x-button>
        </form>
        @endif
    </x-icon-dialog>
    @endcan
    @if ($company->sites->count() === 1 && $canManage)
    <x-icon-action icon="create" label="Weiteren Standort anlegen" href="#company-add-site" />
    @endif
    </header>

    <section class="company-site-overview" aria-label="Standortübersicht">
    <dl>
    <dt>Ort</dt>
    <dd>
        @if ($site->location)
        <a href="{{ route('location.view', $site->location) }}">{{ $site->location->name }}</a>
        @else
        <span>Für diesen übernommenen Standort muss noch ein Ort festgelegt werden.</span>
        @endif
    </dd>
    @can('viewOperations', $site)
    @php($calendar = app(\App\Services\Economy\WorkCalendar::class))
    @php($now = now()->timestamp)
    @php($today = $calendar->local($now)->toDateString())
    @php([$shiftStart, $shiftEnd] = $calendar->shift($site, $today))
    @php($nextStart = $calendar->nextStart($site, $now))
    @php($pendingSchedule = $site->schedules->first(fn ($schedule) => $schedule->effective_date > $today))
    @php($scheduleId = 'site-'.$site->id.'-schedule')
    @php($reopenSchedule = old('_company_dialog') === $scheduleId)
    <dt>Arbeitszeit</dt>
    <dd class="company-site-hours">
        <span>{{ $calendar->local($shiftStart)->format('H:i') }}–{{ $calendar->local($shiftEnd)->format('H:i') }}
            @if ($calendar->local($shiftStart)->toDateString() !== $calendar->local($shiftEnd)->toDateString()) (bis zum Folgetag) @endif
        </span>
        @can('update', $site)
        <x-icon-dialog :id="$scheduleId" icon="edit" label="Arbeitszeit ändern" :open="$reopenSchedule" :error-summary-id="$companyErrorsId">
            <form action="{{ route('company.site.schedule', ['company' => $company, 'site' => $site]) }}" method="post">
                @csrf
                <input type="hidden" name="_company_dialog" value="{{ $scheduleId }}">
                <label>Arbeitsbeginn
                    <select name="start_hour">
                        @php($selectedHour = $pendingSchedule?->start_hour ?? (int) $calendar->local($shiftStart)->format('G'))
                        @for ($hour = 0; $hour < 24; $hour++)
                        <option value="{{ $hour }}" @selected((string) $hour === (string) ($reopenSchedule ? old('start_hour', $selectedHour) : $selectedHour))>{{ sprintf('%02d:00', $hour) }}</option>
                        @endfor
                    </select>
                </label>
                <p>Die Arbeitszeit beträgt acht Stunden täglich. Änderungen gelten ab morgen.</p>
                <x-button type="submit">Arbeitszeit speichern</x-button>
            </form>
        </x-icon-dialog>
        @endcan
        @if ($site->location_id && $nextStart > $now)
        <small>Feierabend · Nächster Arbeitsbeginn: <x-datetime :time="\Carbon\Carbon::createFromTimestamp($nextStart)" /></small>
        @endif
        @if ($pendingSchedule)
        <small>Ab {{ $pendingSchedule->effective_date }}: Arbeitsbeginn {{ sprintf('%02d:00', $pendingSchedule->start_hour) }}.</small>
        @endif
    </dd>
    @php($payroll = app(\App\Services\Economy\PayrollService::class))
    @php($outstanding = $site->workers->sum($payroll->owedSalary(...)))
    <dt>Ausstehende Löhne</dt>
    <dd class="company-site-payroll">
        <span>{{ \App\Support\Currency::format($outstanding) }}</span>
        @if ($outstanding > 0 && $canManageWorkers && $site->location_id && $site->workers->contains('type', 5))
        <form action="{{ route('company.pay', ['company' => $company, 'site' => $site]) }}" method="post">
            @csrf
            <x-button type="submit">Löhne auszahlen</x-button>
        </form>
        @endif
    </dd>
    @endcan
    </dl>

    <section class="company-people" aria-labelledby="site-{{ $site->id }}-representatives-heading">
        <header>
            <h4 id="site-{{ $site->id }}-representatives-heading">Standortvertretung</h4>
            @if ($canManageSiteRepresentatives)
            @php($appointmentId = 'site-'.$site->id.'-appoint-representative')
            @php($reopenAppointment = old('_company_dialog') === $appointmentId)
            <x-icon-dialog :id="$appointmentId" icon="create" label="Standortvertretung ernennen" :open="$reopenAppointment" :error-summary-id="$companyErrorsId">
                <form action="{{ route('company.representative.store', $company) }}" method="post">
                    @csrf
                    <input type="hidden" name="_company_dialog" value="{{ $appointmentId }}">
                    <input type="hidden" name="company_site_id" value="{{ $site->id }}">
                    <x-character-selector name="character_id" input-id="site-{{ $site->id }}-representative-character" :endpoint="route('board.ajax_get_chars')" label="Charakter" :value="$reopenAppointment ? old('character_id') : null" />
                    <fieldset>
                        <legend>Aufgabe</legend>
                        <label><input type="radio" name="role" value="foreman" @checked(!$reopenAppointment || old('role') !== 'clerk')> Vorarbeiter</label>
                        <label><input type="radio" name="role" value="clerk" @checked($reopenAppointment && old('role') === 'clerk')> Verkäufer</label>
                    </fieldset>
                    <x-button type="submit">Bevollmächtigen</x-button>
                </form>
            </x-icon-dialog>
            @endif
        </header>
        @if ($site->representatives->isNotEmpty())
        <ul role="list">
            @foreach ($site->representatives as $representative)
            <li>
                <p>
                    <x-character-link :character="$representative->character" />
                    <small>{{ $representative->role->label() }}</small>
                </p>
                @if ($canManageSiteRepresentatives)
                <x-icon-dialog id="site-{{ $site->id }}-dismiss-representative-{{ $representative->id }}" icon="delete" label="Bevollmächtigung beenden" :danger="true">
                    <form action="{{ route('company.representative.destroy', ['company' => $company, 'representative' => $representative]) }}" method="post">
                        @csrf @method('delete')
                        <p>{{ $representative->character?->name ?? 'Dieser Charakter' }} verliert die Befugnisse der Standortvertretung für {{ $site->name }}.</p>
                        <x-button type="submit">Bevollmächtigung beenden</x-button>
                    </form>
                </x-icon-dialog>
                @endif
            </li>
            @endforeach
        </ul>
        @endif
    </section>
    </section>

    <section class="company-worker-groups" aria-labelledby="site-{{ $site->id }}-employees">
    <h4 id="site-{{ $site->id }}-employees" class="company-ruled-heading">Angestellte</h4>
    @php($workerColumns = [[5 => 'Schreiber']])
    @if ((int) $company->type < 5) @php($workerColumns[0][4] = 'Fuhrleute') @endif
    @if ((int) $company->type < 4) @php($workerColumns[] = [3 => 'Handwerker']) @endif
    @if ((int) $company->type < 3) @php($workerColumns[] = (int) $company->type === 1 ? [1 => 'Bergmänner'] : [2 => 'Knechte']) @endif
    @foreach ($workerColumns as $column)
    @if (count($column) > 1)
    <div>
    @endif
    @foreach ($column as $type => $label)
        @php($employees = $site->workers->where('type', $type))
        <section class="company-people" aria-labelledby="site-{{ $site->id }}-workers-{{ $type }}">
            <h5 id="site-{{ $site->id }}-workers-{{ $type }}">{{ $label }}</h5>
            @if ($employees->isNotEmpty())
            <ul role="list">
                @foreach ($employees as $worker)
                @include('company._worker', ['worker' => $worker, 'canManageWorkers' => $canManageWorkers])
                @endforeach
            </ul>
            @endif
            @if ($canManageWorkers && $site->location_id && ($type !== 5 || $employees->isEmpty()))
            @php($hireLabel = ($type === 1 ? 'Bergmann' : $label).' einstellen')
            <form action="{{ route('company.hire', ['company' => $company, 'site' => $site, 'type' => $type]) }}" method="post">
                @csrf
                <x-button type="submit" variant="plain" class="character-link">
                    <img src="{{ asset('images/company-worker/'.$type.'.png') }}" alt="" loading="lazy">
                    <span>{{ $hireLabel }}</span>
                </x-button>
            </form>
            @endif
        </section>
    @endforeach
    @if (count($column) > 1)
    </div>
    @endif
    @endforeach
    </section>

    @can('manageInventory', $site)
    @include('company._freight')
    @endcan

    @php($inventoryGroups = $site->inventory_groups)
    @php($canViewInventory = auth()->check() && auth()->user()->can('viewInventory', $site))
    @php($inventoryColumns = [
        ['state' => 'production', 'title' => 'Produktionsgüter', 'description' => 'Werden zur Herstellung anderer Güter verwendet.', 'groups' => $inventoryGroups->filter(fn ($group) => $group->first()?->stockState() === \App\Support\InventoryStockState::PRODUCTION)],
        ['state' => 'reserved', 'title' => 'Vorbehaltsgüter', 'description' => 'Werden für besondere Zwecke vorbehalten.', 'groups' => $inventoryGroups->filter(fn ($group) => $group->first()?->stockState() === \App\Support\InventoryStockState::RESERVED)],
        ['state' => 'sale', 'title' => 'Verkaufsgüter', 'description' => 'Werden zu einem gesetzten Preis frei verkauft.', 'groups' => $inventoryGroups->filter(fn ($group) => $group->first()?->isForSale())],
    ])
    @if ($canViewInventory && $inventoryGroups->isNotEmpty())
    <h4 class="company-ruled-heading">Inventar</h4>
    @php($canManageInventory = auth()->check() && auth()->user()->can('manageInventory', $site))
    @if ($canManageInventory)
    <form class="company-inventory-form" action="{{ route('company.inventory.update', ['company' => $company, 'site' => $site]) }}" method="post">
        @csrf @method('put')
    @endif
        <div class="company-inventory-columns">
            @foreach ($inventoryColumns as $column)
            <section class="company-inventory-column" data-inventory-state="{{ $column['state'] }}">
                <h5><x-icon :name="'stock-'.$column['state']" class="company-inventory-heading-icon" />{{ $column['title'] }}</h5>
                <small>{{ $column['description'] }}</small>
                <ol class="company-inventory">
                    @foreach ($column['groups'] as $inventoryGroup)
                    @include('company._inventory-item', ['company' => $company, 'inventory' => $inventoryGroup->first(), 'members' => $inventoryGroup, 'canManage' => $canManageInventory])
                    @endforeach
                </ol>
            </section>
            @endforeach
        </div>
    @if ($canManageInventory)
        <p class="company-inventory-actions"><x-button class="company-inventory-reset" type="reset">Zurücksetzen</x-button><x-button class="company-inventory-submit" type="submit" variant="primary">Inventar speichern</x-button></p>
    </form>
    @endif
    @endif

    @can('viewHistory', $site)
    <section aria-labelledby="site-{{ $site->id }}-history">
        <header>
            <h4 id="site-{{ $site->id }}-history" class="company-ruled-heading">Verlauf</h4>
            <a href="{{ route('company.site.history', ['company' => $company, 'site' => $site]) }}">Gesamter Verlauf</a>
        </header>
        @include('company._history', ['entries' => $site->recent_history])
    </section>
    @endcan
</section>

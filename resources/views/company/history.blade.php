<x-main-layout :title="$company->name.' · '.$site->name.' · Verlauf'" css="company_view" :paginator="$history">
    <p><a href="{{ route('company.view', $company) }}#site-{{ $site->id }}">Zurück zum Betrieb</a></p>
    <form method="get" action="{{ route('company.site.history', ['company' => $company, 'site' => $site]) }}">
        <fieldset><legend>Verlauf</legend>
        @foreach (['all' => 'Alles', 'transfers' => 'Warenverkehr', 'production' => 'Produktion', 'personnel' => 'Personal'] as $value => $label)
        <label><input type="radio" name="filter" value="{{ $value }}" @checked($filter === $value)> {{ $label }}</label>
        @endforeach
        <label>Beschäftigter
            <select name="worker"><option value="">Alle</option>
            @foreach ($workers as $employee)
            <option value="{{ $employee->id }}" @selected($worker === $employee->id)>{{ $employee->name }}</option>
            @endforeach
            </select>
        </label>
        <x-button type="submit">Anzeigen</x-button>
        </fieldset>
    </form>
    @include('company._history', ['entries' => $history])
    <x-pagination :paginator="$history" label="Verlaufsseiten" />
</x-main-layout>

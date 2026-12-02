@php($formId = 'freight-dispatch-'.$site->id)
<details @if(old('_freight_form') === $formId) open @endif>
    <summary>Frachtfahrt beginnen</summary>
    <form method="post" action="{{ route('company.freight.dispatch', [$company, $site]) }}">
        @csrf
        <input type="hidden" name="_freight_form" value="{{ $formId }}">
        <label>Ziel
            <select name="destination_id" required>
                <option value="">Standort wählen</option>
                @foreach ($destinations as $destination)
                <option value="{{ $destination->id }}" @selected(old('_freight_form') === $formId && (int) old('destination_id') === $destination->id)>{{ $destination->name }}</option>
                @endforeach
            </select>
        </label>
        @if (isset($dispatchWorker))
        <input type="hidden" name="worker_id" value="{{ $dispatchWorker->id }}">
        @else
        <label>Fuhrperson
            <select name="worker_id" required>
                @foreach ($available as $worker)
                <option value="{{ $worker->id }}" @selected(old('_freight_form') === $formId && (int) old('worker_id') === $worker->id)>{{ $worker->name }}</option>
                @endforeach
            </select>
        </label>
        @endif
        @include('company._freight-cargo')
        <label><input type="checkbox" name="wait_for_return_cargo" value="1" @checked(old('_freight_form') === $formId && old('wait_for_return_cargo'))> Am Ziel auf Rückfracht warten</label>
        <p><small>{{ \App\Services\Economy\FreightService::LEG_HOURS }} Stunden je Strecke.</small></p>
        <x-button type="submit">Auf den Weg schicken</x-button>
    </form>
</details>

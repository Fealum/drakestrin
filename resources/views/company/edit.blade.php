<x-main-layout :title="$company->name.' bearbeiten'" css="company_view">
    <form class="form-fields" action="{{ route('company.update', $company) }}" method="post">
        @csrf
        @method('put')
        @include('company._form', [
            'submitLabel' => 'Änderungen speichern',
        ])
    </form>
</x-main-layout>

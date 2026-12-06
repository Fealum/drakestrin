@props(['id' => 'validation-errors', 'heading' => 'Bitte überprüfe deine Eingaben:'])

@if ($errors->any())
    @once($id)
        <div class="notice notice_error" id="{{ $id }}" role="alert" aria-labelledby="{{ $id }}-heading">
            <strong id="{{ $id }}-heading">{{ $heading }}</strong>
            <ul>
                @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endonce
@endif

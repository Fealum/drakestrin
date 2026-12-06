<x-main-layout :title="'Wort »'.$word->word.'« bearbeiten'" css="dictionary">
    <form class="form-fields" name="editdictionary" action="{{ route('dictionary.edit', $word) }}" method="post">
        @csrf
        <x-validation-errors />
        @include('dictionary._word-fields')
        <x-button type="submit" name="submit" value="Wort bearbeiten">Wort bearbeiten</x-button>
    </form>
</x-main-layout>

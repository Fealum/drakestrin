@use('App\Support\LibrarySlug')
@php($submittedSlug = old('slug'))

<x-form.field id="slug" label="URL-Name (Slug)" :hint="$hint">
    <input {{ $component->controlAttributes() }} type="text" name="slug" value="{{ is_string($submittedSlug) ? $submittedSlug : $slug }}"
        maxlength="255" pattern="{{ LibrarySlug::PATTERN }}" title="Kleinbuchstaben (a–z), Ziffern und Bindestriche"
        autocapitalize="off" spellcheck="false">
</x-form.field>

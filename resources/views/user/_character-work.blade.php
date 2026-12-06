<x-form.field id="work" label="Amt oder Beruf" hint="Freiwillig">
    <input {{ $component->controlAttributes() }} type="text" name="work" maxlength="250" value="{{ old('work', $character->work ?? '') }}">
</x-form.field>

<x-main-layout :title="'»'.$character->name.'« bearbeiten'" alt-title="Charakter bearbeiten" css="user_edit">
    <form class="form-fields" name="editcharacter" action="{{ route('user.edit_character', $character) }}" method="post" enctype="multipart/form-data">
        @csrf
        <x-validation-errors />

        <h3>Avatar</h3>
        @if ($character->avatar)
        <x-avatar :subject="$character" size="full" id="user_avatar" />
        @endif
        <input type="radio" name="changeavatar" id="avatar-0" value="0" checked>
        <label for="avatar-0" class="labelradio">Avatar nicht ändern</label><br>
        <input type="radio" name="changeavatar" id="avatar-1" value="1">
        <label for="avatar-1" class="labelradio">Folgendes Bild als Avatar verwenden (maximal {{ $avatarMaxKilobytes }} kB):
            <input type="file" name="avatar" id="avatar" accept="image/jpeg, image/gif, image/png">
        </label>
        <input type="hidden" name="MAX_FILE_SIZE" value="{{ $avatarMaxKilobytes * 1000 }}">
        @error('avatar') <p class="notice notice_error">{{ $message }}</p> @enderror

        <h3>Informationen</h3>
        <x-form.field id="usertext" label="Charakterbeschreibung">
            <textarea {{ $component->controlAttributes() }} name="usertext">{{ old('usertext', $character->usertext) }}</textarea>
        </x-form.field>
        <x-form.field id="gender" label="Geschlecht">
            <select {{ $component->controlAttributes() }} name="gender">
                <option label="keine Angabe" value="0" @selected((int) old('gender', $character->gender) === 0)>keine Angabe</option>
                <option label="männlich" value="1" @selected((int) old('gender', $character->gender) === 1)>männlich</option>
                <option label="weiblich" value="2" @selected((int) old('gender', $character->gender) === 2)>weiblich</option>
            </select>
        </x-form.field>
        <x-form.field id="birthday" label="Geburtsjahr">
            <input {{ $component->controlAttributes() }} type="text" name="birthday" value="{{ old('birthday', $character->birthday) }}">
        </x-form.field>
        @include('user._character-background')
        <x-form.field id="interests" label="Interessen">
            <input {{ $component->controlAttributes() }} type="text" name="interests" value="{{ old('interests', $character->interests) }}">
        </x-form.field>
        @include('user._character-work')
        <input type="hidden" name="edit" value="1">
        <x-button type="submit">Ändern</x-button>
    </form>

    <h3>Nutzerkonto</h3>
    <em>Beiträge:</em> {{ number_format($character->post_count ?? 0, 0, ',', '.') }}<br>
    <em>Mitglied seit:</em> <x-datetime :time="$character->regdate" /><br>

    @if ($character->inventory->isNotEmpty())
    <h3>Besitz</h3>
    <ol class="inventory">
        @foreach ($character->inventory as $inventory)
        @php($item = $inventory->item)
        @if ($item)
        <li><img src="{{ route('item.legacy_image', ['file' => $item->img.'.png']) }}" alt=""> {{ $item->name }}: {{ $inventory->stack }}, {{ $inventory->wear }}</li>
        @endif
        @endforeach
    </ol>
    @endif

    @if ($character->companies->isNotEmpty())
    <h3>Betriebe</h3>
    <ol>
        @foreach ($character->companies as $company)
        <li>{{ $company->name }}: {{ $company->description }}</li>
        @endforeach
    </ol>
    @endif
</x-main-layout>

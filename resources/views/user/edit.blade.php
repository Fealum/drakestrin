<x-main-layout :title="'»'.$user->name.'« bearbeiten'" alt-title="Nutzer bearbeiten" css="user_edit">
    <form class="form-fields" name="edituser" action="{{ route('user.edit', $user) }}" method="post">
        @csrf
        <x-validation-errors />

        <h3>Avatar</h3>
        <p>Avatar des folgenden Charakters als Nutzeravatar benutzen</p>
        @if ($user->characters->isNotEmpty())
        <div class="edit-avatarselect">
            <ul>
                @foreach ($user->characters as $character)
                <li>
                    <input name="avatar_character_id" value="{{ $character->id }}" id="avatar_character_id-{{ $character->id }}" type="radio" @checked((int) old('avatar_character_id', $user->avatar_character_id) === $character->id)>
                    <label for="avatar_character_id-{{ $character->id }}"><x-avatar :subject="$character" size="list" :title="$character->name" /></label>
                </li>
                @endforeach
            </ul>
        </div>
        @else
        <p>Keine Charaktere vorhanden.</p>
        @endif

        <h3>Informationen</h3>
        <x-form.field id="usertext" label="Profiltext">
            <textarea {{ $component->controlAttributes() }} name="usertext">{{ old('usertext', $user->usertext) }}</textarea>
        </x-form.field>
        <x-form.field id="gender" label="Geschlecht">
            <select {{ $component->controlAttributes() }} name="gender">
                <option label="keine Angabe" value="0" @selected((int) old('gender', $user->gender) === 0)>keine Angabe</option>
                <option label="männlich" value="1" @selected((int) old('gender', $user->gender) === 1)>männlich</option>
                <option label="weiblich" value="2" @selected((int) old('gender', $user->gender) === 2)>weiblich</option>
                <option label="anderes" value="3" @selected((int) old('gender', $user->gender) === 3)>anderes</option>
            </select>
        </x-form.field>
        <x-form.field id="birthday" label="Geburtsjahr">
            <input {{ $component->controlAttributes() }} type="text" name="birthday" value="{{ old('birthday', $user->birthday) }}">
        </x-form.field>
        <x-form.field id="location" label="Herkunft">
            <input {{ $component->controlAttributes() }} type="text" name="location" value="{{ old('location', $user->location) }}">
        </x-form.field>
        <x-form.field id="interests" label="Interessen">
            <input {{ $component->controlAttributes() }} type="text" name="interests" value="{{ old('interests', $user->interests) }}">
        </x-form.field>
        <x-form.field id="work" label="Amt oder Beruf">
            <input {{ $component->controlAttributes() }} type="text" name="work" value="{{ old('work', $user->work) }}">
        </x-form.field>
        <input type="hidden" name="edit" value="1">
        <x-button type="submit">Ändern</x-button>
    </form>

    <h3>Nutzerkonto</h3>
    <em>Beiträge:</em> {{ number_format($user->post_count ?? 0, 0, ',', '.') }}<br>
    <em>Mitglied seit:</em> <x-datetime :time="$user->regdate" /><br>
</x-main-layout>

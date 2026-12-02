<input type="text" name="work" id="work" maxlength="250" value="{{ old('work', $character->work ?? '') }}">
@error('work') <span class="notice notice_error">{{ $message }}</span> @enderror

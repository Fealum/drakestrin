<x-main-layout title="Benachrichtigungen">
    @if (session('status'))
        <p role="status">{{ session('status') }}</p>
    @endif
    <x-validation-errors />

    @if ($enabled)
        <section
            aria-labelledby="push-this-device"
            data-push-settings="{{ route('notifications.store', absolute: false) }}"
            data-vapid-key="{{ config('webpush.vapid.publicKey') }}"
            data-current-hash="{{ $devices->find($currentId)?->endpoint_hash }}"
        >
            <h2 id="push-this-device">Dieses Gerät</h2>
            <p data-push-status role="status"></p>
            <button type="button" data-push-activate hidden>Benachrichtigungen auf diesem Gerät aktivieren</button>
            <noscript><p>Für die Aktivierung von Systembenachrichtigungen wird JavaScript benötigt.</p></noscript>
        </section>
    @else
        <p>Systembenachrichtigungen sind derzeit auf Drachenstein nicht verfügbar.</p>
    @endif

    <section aria-labelledby="push-install">
        <h2 id="push-install">Drachenstein installieren</h2>
        <ul>
            <li><strong>Android</strong> Öffne das Chrome-Menü und wähle „App installieren“ oder „Zum Startbildschirm hinzufügen“.</li>
            <li><strong>iPhone und iPad</strong> Öffne in Safari das Teilen-Menü und wähle „Zum Home-Bildschirm“. Falls „Als Web-App öffnen“ angeboten wird, aktiviere diese Option. Öffne anschließend Drachenstein über das neue Symbol. Systembenachrichtigungen sind ab iOS und iPadOS 16.4 verfügbar.</li>
        </ul>
    </section>

    <section aria-labelledby="push-devices">
        <h2 id="push-devices">Registrierte Geräte</h2>
        @forelse ($devices as $device)
            <div class="push-device">
                <h3>{{ $device->id === $currentId ? 'Dieses Gerät' : 'Gerät' }} · registriert am {{ $device->created_at->format('d.m.Y, H:i') }}</h3>
                <form class="form-fields" method="post" action="{{ route('notifications.update', $device->id) }}">
                    @csrf
                    @method('PATCH')
                    <label><input type="checkbox" name="thread_replies" value="1" @checked($device->thread_replies)> Beiträge in abonnierten Themen</label>
                    <label><input type="checkbox" name="private_messages" value="1" @checked($device->private_messages)> Private Nachrichten</label>
                    <x-button type="submit" icon="save">Einstellungen speichern</x-button>
                </form>
                <form method="post" action="{{ route('notifications.destroy', $device->id) }}" @if ($device->id === $currentId) data-push-remove-current @endif>
                    @csrf
                    @method('DELETE')
                    <x-button type="submit" icon="times">Gerät entfernen</x-button>
                </form>
            </div>
        @empty
            <p>Es sind noch keine Geräte registriert.</p>
        @endforelse
    </section>
</x-main-layout>

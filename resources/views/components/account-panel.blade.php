	@use('App\Repositories\Library\PageRepository')
	@use('App\Services\Notifications\CurrentPushDevice')
	@php($onlineLibrary = null)
	@use('App\Services\Notifications\WebPushConfiguration')
	@php($pushDevice = app(CurrentPushDevice::class))
	@php($pushDeviceId = $pushDevice->id(request()))
	<aside id="sidebar" aria-label="Konto und Online-Aktivität">
		<nav aria-label="Kontonavigation">
			<ul id="accountoptions" role="list">
				<li><a href="{{ route('conversation') }}" title="Konversationen"><x-icon name="envelope" /><span class="visually-hidden">Konversationen</span></a></li>
				<li><a href="{{ route('subscriptions.index') }}" title="Abonnements"><x-icon name="bell" /><span class="visually-hidden">Abonnements</span></a></li>
				<li><a href="{{ route('draft.index') }}" title="Entwürfe"><x-icon name="pencil-square-o" /><span class="visually-hidden">Entwürfe</span></a></li>
				<li><a href="{{ route('forum.settings') }}" title="Einstellungen"><x-icon name="cog" /><span class="visually-hidden">Einstellungen</span></a></li>
				<li><a href="{{ route('notifications.settings') }}" title="Benachrichtigungen"><x-icon name="bell-o" /><span class="visually-hidden">Benachrichtigungen</span></a></li>
				<li><a href="{{ route('user.view', auth()->user()) }}" title="Profil"><x-icon name="user" /><span class="visually-hidden">Profil</span></a></li>
				<li><form method="post" action="{{ route('log.out') }}">@csrf<button type="submit" title="Abmelden"><x-icon name="sign-out" /><span class="visually-hidden">Abmelden</span></button></form></li>
			</ul>
		</nav>
		@if ($pushDeviceId && WebPushConfiguration::enabled() && WebPushConfiguration::allowsUser(auth()->id()))
			<p data-push-check="{{ $pushDevice->endpointHash(auth()->user(), $pushDeviceId) }}"
				data-vapid-key="{{ config('webpush.vapid.publicKey') }}" hidden>
				<a href="{{ route('notifications.settings') }}">Systembenachrichtigungen erneut aktivieren</a>
			</p>
		@endif
        @isset ($online)
		<ul id="online" role="list">
			@foreach ($online as $value)
			<li>
				@if ($value->user)
				<a href="{{ route('user.view', $value->user) }}"><x-avatar :subject="$value->user" size="dropdown" alt="" />{{ $value->user->name }}</a>, {{ $value->time->format('H:i') }}<br />
				@else
				Unbekannter Nutzer, {{ $value->time->format('H:i') }}<br />
				@endif
	@if (isset($value->route) && !str_starts_with($value->route, 'generated'))
		@if ($value->route === 'index')
		<a href="{{ route('index') }}">Startseite</a>
		@elseif ($value->route === 'calendar')
		<a href="{{ route('calendar') }}">Kalendarium</a>
		@elseif (str_starts_with($value->route, 'conversation'))
		<a href="{{ route('conversation') }}">Konversationen</a>
		@elseif ($value->route === 'user' || $value->route === 'user.viewall')
		<a href="{{ route('user') }}">Mitgliederübersicht</a>
		@elseif ($value->route === 'user.view')
		@if ($value->locateable)
		Mitglied »<a href="{{ route('user.view', $value->locateable) }}">{{ $value->locateable->name }}</a>«
		@else
		<a href="{{ route('user') }}">Mitgliederübersicht</a>
		@endif
		@elseif ($value->route === 'user.edit')
		Mitglied bearbeiten
		@elseif ($value->route === 'user.character')
		@if ($value->locateable)
		Charakter »<a href="{{ route('user.character', $value->locateable) }}">{{ $value->locateable->name }}</a>«
		@else
		Mitglieder
		@endif
		@elseif ($value->route === 'user.create_character')
		Neuen Charakter erstellen
		@elseif ($value->route === 'user.edit_character')
		Charakter bearbeiten
		@elseif (in_array($value->route, ['user.create_contact', 'user.edit_contact', 'user.delete_contact'], true))
		Kontaktmöglichkeit
		@elseif ($value->route === 'group')
		<a href="{{ route('group') }}">Gruppen</a>
		@elseif ($value->route === 'group.view')
		@if ($value->locateable)
		Gruppe »<a href="{{ route('group.view', $value->locateable) }}">{{ $value->locateable->name }}</a>«
		@else
		<a href="{{ route('group') }}">Gruppen</a>
		@endif
		@elseif ($value->route === 'company' || $value->route === 'company.viewall')
		<a href="{{ route('company') }}">Kontor</a>
		@elseif ($value->route === 'company.view')
		@if ($value->locateable)
		Kontor, »<a href="{{ route('company.view', $value->locateable) }}">{{ $value->locateable->name }}</a>«
		@else
		<a href="{{ route('company') }}">Kontor</a>
		@endif
		@elseif ($value->route === 'company.worker')
		@if ($value->locateable)
		Angestellter »<a href="{{ route('company.worker', $value->locateable) }}">{{ $value->locateable->name }}</a>«
		@else
		Kontor
		@endif
		@elseif ($value->route === 'company.hire')
		Kontor, Angestellten einstellen
		@elseif ($value->route === 'company.fire')
		Kontor, Angestellten entlassen
		@elseif ($value->route === 'company.pay')
		Kontor, Löhne auszahlen
		@elseif ($value->route === 'company.assign_labour')
		Kontor, Arbeit zuweisen
		@elseif ($value->route === 'company.stop_labour')
		Kontor, Arbeit beenden
		@elseif (in_array($value->route, ['library.index', 'encyclopedia'], true))
		<a href="{{ route('library.index') }}">Bibliothek</a>
		@elseif (in_array($value->route, ['library.view', 'encyclopedia.view'], true))
		@php($onlineLibrary ??= app(PageRepository::class)->tree(auth()->user()))
		@php($onlinePage = $value->locateable ? $onlineLibrary->find($value->locateable->id) : null)
		@if ($onlinePage && $onlineLibrary->isPublished($onlinePage))
		Bibliothek, »<a href="{{ $onlinePage->libraryUrl() }}">{{ $onlinePage->name }}</a>«
		@else
		<a href="{{ route('library.index') }}">Bibliothek</a>
		@endif
		@elseif (in_array($value->route, ['library.create', 'library.book.create'], true))
		Bibliothek, Seite anlegen
		@elseif ($value->route === 'library.edit')
		Bibliothek, Seite bearbeiten
		@elseif ($value->route === 'library.delete')
		Bibliothek, Seite löschen
		@elseif ($value->route === 'dictionary' || $value->route === 'dictionary.viewall')
		<a href="{{ route('dictionary') }}">Diktionar</a>
		@elseif ($value->route === 'dictionary.view')
		@if ($value->locateable)
		Diktionar, »<a href="{{ route($value->route, $value->locateable) }}">{{ $value->locateable->word }}</a>«
		@else
		<a href="{{ route('dictionary') }}">Diktionar</a>
		@endif
		@elseif ($value->route === 'dictionary.create')
		Neues Wort erstellen
		@elseif ($value->route === 'dictionary.edit')
		@if ($value->locateable)
		»<a href="{{ route($value->route, $value->locateable) }}">{{ $value->locateable->word }}</a>« bearbeiten
		@else
		Wort bearbeiten
		@endif
		@elseif ($value->route === 'dictionary.delete')
		@if ($value->locateable)
		»<a href="{{ route($value->route, $value->locateable) }}">{{ $value->locateable->word }}</a>« löschen
		@else
		Wort löschen
		@endif
		@elseif ($value->route === 'dictionary.create_key')
		@if ($value->locateable)
		Übersetzung zu »<a href="{{ route('dictionary.view', $value->locateable) }}">{{ $value->locateable->word }}</a>« verknüpfen
		@else
		Übersetzung verknüpfen
		@endif
		@elseif ($value->route === 'dictionary.delete_key')
		Verknüpfung löschen
		@elseif ($value->route === 'dictionary.ajax_get_words')
		Diktionar
		@elseif ($value->route === 'territory')
		<a href="{{ route('territory') }}">Atlas</a>
		@elseif ($value->route === 'territory.view')
		@if ($value->locateable)
		Atlas, »<a href="{{ route($value->route, $value->locateable) }}">{{ $value->locateable->name }}</a>«
		@else
		<a href="{{ route('territory') }}">Atlas</a>
		@endif
		@elseif (str_starts_with($value->route, 'territory.') && str_contains($value->route, 'geojson'))
		Atlas
		@elseif ($value->route === 'board' || $value->route === 'board.filter')
		<a href="{{ route('board') }}">Forenübersicht</a>
		@elseif ($value->route === 'board.view' || $value->route === 'board.view.legacy')
		@if ($value->locateable)
		Forum, »<a href="{{ route('board.view', $value->locateable) }}">{{ $value->locateable->name }}</a>«
		@else
		<a href="{{ route('board') }}">Forenübersicht</a>
		@endif
		@elseif ($value->route === 'board.permissions')
		Forum, Rechte
		@elseif (str_starts_with($value->route, 'permission.'))
		Rechteverwaltung
		@elseif ($value->route === 'board.change_show')
		<a href="{{ route('board') }}">Forenübersicht</a>
		@elseif ($value->route === 'thread.view')
		@if ($value->locateable)
		Thema »<a href="{{ route('thread.view', $value->locateable) }}">{{ $value->locateable->name }}</a>«
		@else
		Thema
		@endif
		@elseif ($value->route === 'thread.create')
		Neues Thema
		@elseif ($value->route === 'thread.edit')
		Thema bearbeiten
		@elseif ($value->route === 'thread.delete')
		Thema löschen
		@elseif ($value->route === 'thread.destroy')
		Thema
		@elseif ($value->route === 'post.create')
		Neuer Beitrag
		@elseif ($value->route === 'post.edit')
		Beitrag bearbeiten
		@elseif ($value->route === 'post.delete')
		Beitrag löschen
		@elseif ($value->route === 'post.ip')
		Beitrag, IP-Adresse
		@elseif ($value->route === 'post.update' || $value->route === 'post.destroy')
		Beitrag
		@elseif (str_starts_with($value->route, 'log'))
		Anmeldung
		@elseif (str_starts_with($value->route, 'register'))
		Registrierung
		@elseif ($value->route === 'static.help')
		<a href="{{ route('static.help') }}">Hilfe</a>
		@elseif ($value->route === 'static.terms')
		<a href="{{ route('static.terms') }}">Nutzungsbedingungen</a>
			@elseif ($value->route === 'static.legal')
			<a href="{{ route('static.legal') }}">Impressum</a>
			@else
			@php($onlineRoute = \Illuminate\Support\Facades\Route::has($value->route) ? \Illuminate\Support\Facades\Route::getRoutes()->getByName($value->route) : null)
			@if ($onlineRoute && collect($onlineRoute->parameterNames())->isEmpty())
			Seite <a href="{{ route($value->route) }}">{{ $value->route }}</a>
			@else
			Seite {{ $value->route }}
			@endif
		@endif
	@elseif ($value->controller == 'board')
		@if ($value->action == 'std')
		<a href="{{ route('board') }}">Forenübersicht</a>
		@else
		Forum, Seite {{ $value->action }}
		@endif
	@elseif ($value->controller == 'thread')
		@if ($value->action == 'view')
		<a href="{{ route('thread.view', $value->location) }}">Thema</a>
		@elseif ($value->action == 'create')
		Neues Thema erstellen
		@elseif ($value->action == 'edit')
		Thema »<a href="{{ route('thread.edit', $value->location) }}">{{ $value->location }}</a>« bearbeiten
		@elseif ($value->action == 'delete')
		Thema »<a href="{{ route('thread.delete', $value->location) }}">{{ $value->location }}</a>« löschen
		@else
		Thema, Seite {{ $value->action }}
		@endif
	@elseif ($value->controller == 'user')
		@if ($value->action == 'viewall')
		<a href="{{ route('user.viewall') }}">Mitgliederübersicht</a>
		@elseif ($value->action == 'view')
		Mitglied »<a href="{{ route('user.view', $value->location) }}">{{ $value->location }}</a>«
		@elseif ($value->action == 'edit')
		Mitglied »<a href="{{ route('user.edit', $value->location) }}">{{ $value->location }}</a>« bearbeiten
		@else
		Mitglieder, Seite {{ $value->action }}
		@endif
	@elseif ($value->controller)
		Seite {{ $value->controller }}/{{ $value->action }}
	@endif
			</li>
			@endforeach
		</ul>
		@endisset
		<a id="sidebar-close" href="#notifypic" data-disclosure-close>Kontomenü schließen</a>
	</aside>

<!DOCTYPE html>
<html lang="de" class="no-js">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="csrf-token" content="{{ csrf_token() }}" />

	<title>{{ $title }} | {{ config('app.name') }}</title>

	<script>
		document.documentElement.classList.remove('no-js');
		document.documentElement.classList.add('js');
	</script>
	<script defer src="{{ asset('js/htmx.min.js') }}"></script>
	<script defer src="{{ asset('js/post-composer.js') }}"></script>
	<script defer src="{{ asset('js/disclosure-dialog.js') }}"></script>
	<script defer src="{{ asset('js/alpine.min.js') }}"></script>
	<script>
		document.addEventListener('htmx:configRequest', function (event) {
			event.detail.headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').content;
		});
	</script>

	<link rel="stylesheet" type="text/css" href="{{ asset('css/_header'.$headerImg.'.css') }}" />
	<link rel="stylesheet" type="text/css" href="{{ asset('css/'.$css.'.css') }}" />
	<link rel="stylesheet" href="{{ asset('css/_controls.css') }}" />
    {{ $moreCss }}

	<meta name="description" content="Das Kaiserreich Drachenstein ist eine sogenannte Micronation, ein Browser-basiertes Rollenspiel, in dem ein virtueller mittelalterlicher Fantasy-Staat simuliert wird. " />
	<meta name="keywords" content="Drachenstein, Kaiserreich, Mikronation, Virtuelle Nation, Forenrollenspiel, Forumrollenspiel, Rollenspiel, Browserspiel, Browser-Rollenspiel, Mittelalter, Fantasy, Drache, kostenlos, Kaiser, Hobbit, Vampir, Elb, Elf" />

	<link rel="icon" href="{{ asset('css/img/favicon.ico') }}" type="image/x-icon" />
	<link rel="shortcut icon" href="{{ asset('css/img/favicon.ico') }}" type="image/x-icon" />
	<script
		src="https://code.jquery.com/jquery-2.2.4.min.js"
		integrity="sha256-BbhdlvQf/xTY9gja0Dq3HiwQF8LaCRTXxZKRutelT44="
		crossorigin="anonymous">
	</script>
	<script type="text/javascript">
	$(document).ready(function () {
		$("a#nav-open").click(function(event) {
			event.preventDefault();
			$("#nav").fadeIn();
		});
		
		$("a#nav-close").click(function(event) {
			event.preventDefault();
			$("#nav").fadeOut();
		});
		
		$("a#notifypic").click(function(event) {
			event.preventDefault();
			$("#sidebar").fadeIn();
		});
		
		$("a#sidebar-close").click(function(event) {
			event.preventDefault();
			$("#sidebar").fadeOut();
		});
	});
	</script>
{{ $js ?? '' }}
</head>
<body>
@if (request()->getPort() === 3000)
<script async src="/browser-sync/browser-sync-client.js?v=3.0.4"></script>
@endif
	<p id="site-brand"><a href="{{ route('index') }}">{{ config('app.name') }}</a></p>
	<header>
		<a class="nav-open" id="nav-open" href="#nav">Zur Navigation</a>
		<nav id="nav">
			<ul>
				<li><a href="{{ route('encyclopedia') }}">Kompendium</a></li>
				<li><a href="{{ route('board') }}">Forum</a></li>
				<li><a href="{{ route('user') }}">Mitglieder</a></li> 
				<li><a href="{{ route('territory') }}">Atlas</a></li>
				<li><a href="{{ route('calendar') }}">Kalendarium</a></li> 
				<li><a href="{{ route('dictionary') }}">Diktionar</a></li>
			</ul>
			<a class="nav-close" id="nav-close" href="#nav-open">Nach oben</a>
		</nav>
		<div id="userbar">
			<div id="userbarcontent"@auth class="user-loggedin"@endauth>
			@if (Auth::check())
				<a id="notifypic" href="#sidebar"><x-avatar :subject="auth()->user()" size="list" /></a>
				@if ($newMessage)
                <a href="{{ route('conversation') }}" class="fa-envelope newconv"> </a>
                @endif
                @if ($newSubscribedThread ?? false)
                <a href="{{ route('subscriptions.index') }}" class="fa-bell newconv" title="Neue Beiträge in abonnierten Themen"> </a>
                @endif
                Sali Vuz,<br />{{ auth()->user()->name }}!
			@else
				<form action="{{ route('log.in') }}" method="post">
					@csrf
					<input type="email" name="email" maxlength=85 placeholder="Email" tabindex=1 required>
					<input type="password" placeholder="Passwort" name="password" maxlength=85 tabindex=2 required>
					<input type="submit" class="fa-sign-in" value="Anmelden" name="submit" />
				</form>
				<a class="fa-plus-circle" href="{{ route('register') }}">Registrieren</a> <a class="fa-question-circle" href="{{ route('log.forgot_password') }}">Passwort vergessen</a>
			@endif
			</div>
		</div>
	</header>
	<main>
		<div id="breadcrumbs">
		@unless($noBreadcrumbs)
		{{ Breadcrumbs::render() }}
		@endunless
		</div>
		<header id="page-heading">
			<h1 id="page-title">{{ $title }}</h1>
			@if (isset($headingActions) && $headingActions->isNotEmpty())
			<div role="group" aria-label="Seitenaktionen">{{ $headingActions }}</div>
			@endif
		</header>
		@foreach ($notice as $i)
		<p class="notice notice_{$i.type}">{if $i.notice != '' && file_exists("./_notice/{$i.notice}.htm")}{include "./_notice/{$i.notice}.htm"}{else}Fehler bei der Notizerstellung: {var_dump($i)}{/if}</p>
		@endforeach
		
		@foreach ($flashMessages as $i)
		<p class="notice notice_{{ $i['level'] }}">
			{!! $i['content'] !!}
		</p>
		@endforeach
		@if (session('status'))
		<p class="notice notice_success">{{ session('status') }}</p>
		@endif
		{{ $slot }}
	</main>
	<aside id="sidebar">
		@auth
		<ul id="accountoptions">
			<li><a href="{{ route('conversation') }}" class="fa-envelope" title="Konversationen">Konversationen</a></li>
			<li><a href="{{ route('subscriptions.index') }}" class="fa-bell" title="Abonnements">Abonnements</a></li>
			<li><a href="{{ route('draft.index') }}" class="fa-edit" title="Entwürfe">Entwürfe</a></li>
			<li><a href="{{ route('forum.settings') }}" class="fa-cog" title="Einstellungen">Einstellungen</a></li>
			<li><a href="{{ route('user.view', auth()->user()) }}" class="fa-user" title="Profil">Profil</a></li>
			<li><a href="{{ route('log.out') }}" class="fa-sign-out" title="Abmelden">Abmelden</a></li>
		</ul>
		@endauth
        @isset ($online)
		<p id="online">
			@foreach ($online as $value)
			<span>
				@if ($value->user)
				<a href="{{ route('user.view', $value->user) }}"><x-avatar :subject="$value->user" size="dropdown" />{{ $value->user->name }}</a>, {{ $value->time->format('H:i') }}<br />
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
		@elseif ($value->route === 'encyclopedia')
		<a href="{{ route($value->route) }}">Kompendium</a>
		@elseif ($value->route === 'encyclopedia.view')
		Kompendium, »<a href="{{ route($value->route, $value->locateable) }}">{{ $value->locateable->name }}</a>«
		@elseif ($value->route === 'encyclopedia.create')
		Kompendiumsseite erstellen
		@elseif ($value->route === 'encyclopedia.edit')
		»<a href="{{ route($value->route, $value->locateable) }}">{{ $value->locateable->name }}</a>« bearbeiten
		@elseif ($value->route === 'encyclopedia.delete')
		»<a href="{{ route($value->route, $value->locateable) }}">{{ $value->locateable->name }}</a>« löschen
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
			</span>
			@endforeach
		</p>
		@endisset
		<a id="sidebar-close" href="#userbar">Nach oben</a>
	</aside>
	<footer>
        Drachenstein <span class="fa fa-paw"></span> Fabian Müller, 2003—{{ now()->year }}.<br />
        <a href="{{ route('static.help') }}">Hilfe</a>, <a href="{{ route('static.terms') }}">Nutzungsbedingungen</a>, <a href="{{ route('static.legal') }}">Impressum</a>.
    </footer>
	@stack('scripts')
</body>
</html>

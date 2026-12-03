<!DOCTYPE html>
<html lang="de" class="no-js">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="csrf-token" content="{{ csrf_token() }}" />

	<title>{{ $seoTitle }}</title>
	@if ($description)
	<meta name="description" content="{{ $description }}" />
	@endif
	@if ($canonical)
	<link rel="canonical" href="{{ $canonical }}" />
	@endif

	<script>
		document.documentElement.classList.remove('no-js');
		document.documentElement.classList.add('js');
	</script>
	<script defer src="{{ asset('js/htmx.min.js') }}"></script>
	<script defer src="{{ asset('js/post-composer.js') }}"></script>
	<script defer src="{{ asset('js/disclosure-dialog.js') }}"></script>
	<script defer src="{{ asset('js/site-navigation.js') }}"></script>
	<script defer src="{{ asset('js/alpine.min.js') }}"></script>
	<script>
		document.addEventListener('htmx:configRequest', function (event) {
			event.detail.headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').content;
		});
	</script>

	<link rel="stylesheet" href="{{ asset('css/site.css') }}" />
	@if ($css)
	<link rel="stylesheet" href="{{ asset('css/'.$css.'.css') }}" />
	@endif
	@stack('styles')

	<link rel="icon" href="{{ asset('css/img/favicon.ico') }}" type="image/x-icon" />
{{ $js ?? '' }}
</head>
<body>
@if (request()->getPort() === 3000)
<script async src="/browser-sync/browser-sync-client.js?v=3.0.4"></script>
@endif
	<a class="skip-link" href="#main-content">Zum Hauptinhalt</a>
	<header class="site-header" data-site-header>
		<a id="nav-open" href="#nav" aria-label="Hauptnavigation öffnen" data-disclosure>Zur Navigation</a>
		<nav id="nav" aria-label="Hauptnavigation">
			<ul role="list">
				<li><a href="{{ route('encyclopedia') }}">Kompendium</a></li>
				<li><a href="{{ route('board') }}">Forum</a></li>
				<li><a href="{{ route('user') }}">Mitglieder</a></li> 
				<li><a href="{{ route('territory') }}">Atlas</a></li>
				<li><a href="{{ route('calendar') }}">Kalendarium</a></li> 
				<li><a href="{{ route('dictionary') }}">Diktionar</a></li>
			</ul>
			<a id="nav-close" href="#nav-open" data-disclosure-close>Hauptnavigation schließen</a>
		</nav>
		<div id="userbar">
			<div @class(['userbar-content', 'user-loggedin' => auth()->check()])>
			@if (Auth::check())
				<a id="notifypic" href="#sidebar" aria-label="Kontomenü öffnen" data-disclosure><x-avatar :subject="auth()->user()" size="list" alt="" /></a>
				@if ($newMessage)
                <a href="{{ route('conversation') }}" class="newconv" aria-label="Neue Konversationen"><x-icon name="envelope" /></a>
                @endif
                @if ($newSubscribedThread ?? false)
                <a href="{{ route('subscriptions.index') }}" class="newconv" aria-label="Neue Beiträge in abonnierten Themen" title="Neue Beiträge in abonnierten Themen"><x-icon name="bell" /></a>
                @endif
                Sali Vuz,<br />{{ auth()->user()->name }}!
			@else
				<form action="{{ route('log.in') }}" method="post">
					@csrf
					<label for="login-email" class="visually-hidden">E-Mail-Adresse</label>
					<input id="login-email" type="email" name="email" maxlength="85" placeholder="Email" autocomplete="username" required>
					<label for="login-password" class="visually-hidden">Passwort</label>
					<input id="login-password" type="password" name="password" maxlength="85" placeholder="Passwort" autocomplete="current-password" required>
					<input type="submit" value="Anmelden" name="submit" />
				</form>
				<a href="{{ route('register') }}"><x-icon name="plus-circle" />Registrieren</a> <a href="{{ route('log.forgot_password') }}"><x-icon name="question-circle" />Passwort vergessen</a>
			@endif
			</div>
		</div>
	</header>
	@auth
		@include('components.account-panel')
	@endauth
	<p id="site-brand" data-banner="{{ $banner }}"><a href="{{ route('index') }}">{{ config('app.name') }}</a></p>
	<main id="main-content" tabindex="-1" @class(['without-breadcrumbs' => $noBreadcrumbs])>
		@unless ($noBreadcrumbs)
		{{ Breadcrumbs::view('components.breadcrumbs') }}
		@endunless
		<header id="page-heading">
			<h1 id="page-title">{{ $title }}</h1>
			@if (isset($headingActions) && $headingActions->isNotEmpty())
			<div role="group" aria-label="Seitenaktionen" {{ $headingActions->attributes }}>{{ $headingActions }}</div>
			@endif
		</header>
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
	<footer class="site-footer">
        Drachenstein <x-icon name="paw" /> Fabian Müller, 2003—{{ now()->year }}.
        <nav aria-label="Informationen zur Website"><a href="{{ route('static.help') }}">Hilfe</a>, <a href="{{ route('static.terms') }}">Nutzungsbedingungen</a>, <a href="{{ route('static.legal') }}">Impressum</a>.</nav>
    </footer>
	@stack('scripts')
</body>
</html>

@use('App\Support\PublicAsset')
@use('App\Support\Seo')
@use('Illuminate\Support\Js')
@php($isHomepage = request()->routeIs('index'))
<!DOCTYPE html>
<html lang="de" class="no-js">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="csrf-token" content="{{ csrf_token() }}" />
	<meta name="theme-color" content="#27211b" />
	<link rel="manifest" href="/manifest.webmanifest" />
	<link rel="apple-touch-icon" sizes="180x180" href="/pwa/apple-touch-icon.png" />

	<title>{{ $seoTitle }}</title>
	@if ($description)
	<meta name="description" content="{{ $description }}" />
	@endif
	@if ($canonical)
	<link rel="canonical" href="{{ $canonical }}" />
	@endif

	@if ($isHomepage)
	<meta property="og:type" content="website">
	<meta property="og:locale" content="de_DE">
	<meta property="og:site_name" content="{{ config('app.name') }}">
	<meta property="og:title" content="{{ $seoTitle }}">
	<meta property="og:description" content="{{ $description }}">
	<meta property="og:url" content="{{ $canonical }}">
	<meta property="og:image" content="{{ PublicAsset::url('css/img/drachenstein-preview.jpg') }}">
	<meta property="og:image:type" content="image/jpeg">
	<meta property="og:image:width" content="1200">
	<meta property="og:image:height" content="630">
	<meta property="og:image:alt" content="Wappen und Schriftzug des Kaiserreichs Drachenstein">
	<script type="application/ld+json">{!! Js::encode(Seo::websiteSchema(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
	@endif

	<script defer src="{{ PublicAsset::url('js/site-navigation.js') }}"></script>
	<script defer src="{{ PublicAsset::url('js/pwa.js') }}"></script>
	@auth
	<script defer src="{{ PublicAsset::url('js/notification-status.js') }}"></script>
	@endauth
	@stack('feature-scripts')
	@unless ($isHomepage)
	<script defer src="{{ PublicAsset::url('js/alpine.min.js') }}"></script>
	@endunless

	<link rel="stylesheet" href="{{ PublicAsset::url('css/site.css') }}" />
	@if ($css)
	<link rel="stylesheet" href="{{ PublicAsset::url('css/'.$css.'.css') }}" />
	@endif
	@stack('styles')

	<link rel="icon" href="{{ PublicAsset::url('css/img/favicon.ico') }}" type="image/x-icon" />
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
				<li><a href="{{ route('library.index') }}">Bibliothek</a></li>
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
				<span data-notification-status="{{ route('notifications.status', absolute: false) }}">
					<a href="{{ route('conversation') }}" class="newconv" aria-label="Neue Konversationen" data-notification-messages @if (! $unreadStatus['private_messages']) hidden @endif><x-icon name="envelope" /></a>
					<a href="{{ route('subscriptions.index') }}" class="newconv" aria-label="Neue Beiträge in abonnierten Themen" title="Neue Beiträge in abonnierten Themen" data-notification-threads @if (! $unreadStatus['subscribed_threads']) hidden @endif><x-icon name="bell" /></a>
					<span class="visually-hidden" role="status" data-notification-announcement></span>
				</span>
                Sali Vuz,<br />{{ auth()->user()->name }}!
			@else
				<form action="{{ route('log.in') }}" method="post">
						<input type="hidden" name="_token" value="{{ csrf_token() }}">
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
	<p id="site-brand" data-banner="{{ $banner }}"><a href="{{ route('index') }}"><span class="site-brand-name">{{ config('app.name') }}</span></a></p>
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
		{{ $feedback ?? '' }}
		{{ $slot }}
	</main>
	<footer class="site-footer">
        Drachenstein <x-icon name="paw" /> Fabian Müller, 2003—{{ now()->year }}.
        <nav aria-label="Informationen zur Website"><a href="{{ route('static.help') }}">Hilfe</a>, <a href="{{ route('static.terms') }}">Nutzungsbedingungen</a>, <a href="{{ route('static.legal') }}">Impressum</a>.</nav>
    </footer>
	@stack('scripts')
</body>
</html>

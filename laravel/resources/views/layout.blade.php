<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('page-title', $page['title'] ?? 'MayttSup · Étudier en métropole depuis Mayotte')</title>
    <link rel="icon" href="{{ asset('logo-mayttsup.png') }}" type="image/png">
    <link rel="stylesheet" href="{{ asset('guide.css') }}?v={{ filemtime(public_path('guide.css')) }}">
    <link rel="stylesheet" href="{{ asset('presentation.css') }}?v={{ filemtime(public_path('presentation.css')) }}">
    <link rel="stylesheet" href="{{ asset('navigation.css') }}?v={{ filemtime(public_path('navigation.css')) }}">
    <script src="{{ asset('navigation.js') }}?v={{ filemtime(public_path('navigation.js')) }}" defer></script>
    @if (config('chat.enabled'))
        <link rel="stylesheet" href="{{ asset('chat-widget.css') }}?v={{ filemtime(public_path('chat-widget.css')) }}">
        <script src="{{ asset('chat-widget.js') }}?v={{ filemtime(public_path('chat-widget.js')) }}" defer></script>
    @endif
    @stack('styles')
    @yield('scripts')
</head>
<body class="@yield('body-class')">
@php
    $trackingNavigation = request()->routeIs('tracking');
@endphp
@includeWhen(request()->routeIs('home'), 'partials.home-decoration')
<header class="site-header">
    <nav class="site-nav" aria-label="Navigation principale">
        <a class="brand site-brand" href="{{ route('home') }}">
            <img src="{{ asset('logo-mayttsup.png') }}" alt="MayttSup, accueil">
        </a>
        <button class="site-nav-toggle" type="button" aria-label="Menu principal" aria-controls="site-nav-links" aria-expanded="false" hidden>
            <span aria-hidden="true"></span>
        </button>
        <div class="site-nav-links" id="site-nav-links">
            <a href="{{ route('home') }}" @if (request()->routeIs('home')) aria-current="page" @endif>
                @includeWhen($trackingNavigation, 'partials.navigation-icon', ['name' => 'home'])
                Accueil
            </a>
            @auth
                <a href="{{ route('tracking') }}" @if ($trackingNavigation) aria-current="page" @endif>
                    @includeWhen($trackingNavigation, 'partials.navigation-icon', ['name' => 'progress'])
                    Mon suivi
                </a>
            @endauth
            <a href="{{ route('pricing') }}" @if (request()->routeIs('pricing')) aria-current="page" @endif>
                @includeWhen($trackingNavigation, 'partials.navigation-icon', ['name' => 'pricing'])
                Tarifs
            </a>
        </div>
        <div class="site-nav-account">
            @auth
                <details class="site-account">
                    <summary>
                        @if ($trackingNavigation)
                            <span class="site-account-avatar" aria-hidden="true">
                                @if (auth()->user()->profile_avatar_path)
                                    <img src="{{ route('profile.avatar.show', ['version' => pathinfo(auth()->user()->profile_avatar_path, PATHINFO_FILENAME)]) }}" alt="">
                                @else
                                    {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                                @endif
                            </span>
                        @endif
                        <span>{{ auth()->user()->name }}</span>
                    </summary>
                    <div class="site-account-links">
                        <a href="{{ route('profile') }}" @if (request()->routeIs('profile')) aria-current="page" @endif>Mon profil</a>
                        @if (auth()->user()->is_admin)
                            <a href="{{ route('admin.members.index') }}" @if (request()->routeIs('admin.members.*')) aria-current="page" @endif>Membres</a>
                            <a href="{{ route('admin.calendar') }}" @if (request()->routeIs('admin.calendar')) aria-current="page" @endif>Calendrier des démarches</a>
                        @endif
                        <form method="post" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit">Déconnexion</button>
                        </form>
                    </div>
                </details>
            @else
                <a class="site-nav-login" href="{{ route('login') }}">Connexion</a>
            @endauth
        </div>
    </nav>
</header>
<main>@yield('content')</main>
<footer>
    <div>
        <img class="site-footer-logo" src="{{ asset('logo-mayttsup.png') }}" alt="MayttSup">
        <p>© {{ now()->year }} MayttSup. Tous droits réservés.</p>
    </div>
    <div class="footlinks">
        <a href="{{ route('legal.terms') }}">
            @includeWhen($trackingNavigation, 'partials.navigation-icon', ['name' => 'terms'])
            Conditions d’utilisation
        </a>
        <a href="{{ route('legal.privacy') }}">
            @includeWhen($trackingNavigation, 'partials.navigation-icon', ['name' => 'privacy'])
            Confidentialité et cookies
        </a>
        <a href="{{ route('legal.notices') }}">
            @includeWhen($trackingNavigation, 'partials.navigation-icon', ['name' => 'notices'])
            Mentions légales
        </a>
    </div>
</footer>
@includeWhen(config('chat.enabled'), 'partials.chat-widget')
</body>
</html>

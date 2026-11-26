<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $page['title'] ?? 'MayttSup · Étudier en métropole depuis Mayotte' }}</title><link rel="stylesheet" href="{{ asset('guide.css') }}"></head>
<body><header><nav aria-label="Navigation principale">
<a class="brand" href="{{ route('home') }}"><img src="{{ asset('logo-mayttsup.png') }}" alt="MayttSup" style="display:block;width:175px;max-width:100%;height:auto"></a>
<a href="{{ route('home') }}">Accueil</a><a href="{{ route('home') }}#suivi">Mon suivi</a>
@auth
<details class="account-menu"><summary>{{ auth()->user()->name }}</summary><div><a href="{{ route('profile') }}">Mon profil</a><form method="post" action="{{ route('logout') }}">@csrf<button>Déconnexion</button></form></div></details>
@else
<a href="{{ route('login') }}">Connexion</a><a class="navcheck" href="{{ route('register') }}">Inscription</a>
@endauth
</nav></header><main>@yield('content')</main>
<footer><div><img src="{{ asset('logo-mayttsup.png') }}" alt="MayttSup" style="display:block;width:140px;max-width:100%;height:auto"><p>© {{ now()->year }} MayttSup. Tous droits réservés.</p></div><div class="footlinks"><a href="{{ route('information', 'conditions') }}">Conditions d’utilisation</a><a href="{{ route('information', 'confidentialite') }}">Confidentialité et cookies</a><a href="{{ route('information', 'mentions-legales') }}">Mentions légales</a></div></footer>
@yield('scripts')
</body></html>

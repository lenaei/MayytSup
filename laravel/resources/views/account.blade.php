@extends('layout')
@section('content')
<section class="panel">
@if ($mode === 'profile')
<h1>Mon profil</h1><p>Pseudo du compte <strong>{{ auth()->user()->name }}</strong></p>
<p>Membre depuis le {{ auth()->user()->created_at->format('d/m/Y') }}.</p>
@else
<h1>{{ $mode === 'login' ? 'Connexion' : 'Inscription' }}</h1>
@if ($errors->any())
<ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
@endif
<form method="post" action="{{ route($mode) }}" class="account-form">
@csrf
<label>Pseudo<input name="name" autocomplete="username" maxlength="32" required value="{{ old('name') }}"></label>
<label>Mot de passe<input type="password" name="password" autocomplete="{{ $mode === 'register' ? 'new-password' : 'current-password' }}" required></label>
@if ($mode === 'register')
<small>Utilise au moins 12 caractères.</small>
<label>Confirmer le mot de passe<input type="password" name="password_confirmation" autocomplete="new-password" required></label>
@endif
<button class="cta">{{ $mode === 'register' ? 'Créer mon compte' : 'Me connecter' }}</button>
</form>
@endif
</section>
@endsection

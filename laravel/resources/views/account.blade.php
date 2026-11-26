@extends('layout')

@section('body-class', $mode === 'profile' ? 'profile-page' : 'account-page')
@section('page-title', match ($mode) {
    'profile' => 'Mon profil · MayttSup',
    'register' => 'Inscription · MayttSup',
    'forgot-password' => 'Mot de passe oublié · MayttSup',
    'reset-password' => 'Nouveau mot de passe · MayttSup',
    default => 'Connexion · MayttSup',
})

@push('styles')
<link rel="stylesheet" href="{{ asset('account.css') }}?v={{ filemtime(public_path('account.css')) }}">
@endpush

@if ($mode === 'profile')
    @section('scripts')
        <script src="{{ asset('profile.js') }}?v={{ filemtime(public_path('profile.js')) }}" defer></script>
    @endsection
@endif

@section('content')
@if ($mode === 'profile')
    @php
        $user = auth()->user();
        $editErrors = $errors->getBag('profileUpdate');
        $deletionErrors = $errors->getBag('profileDeletion');
        $bannerErrors = $errors->getBag('profileBanner');
        $avatarErrors = $errors->getBag('profileAvatar');
        $banner = $user->profile_banner_path;
        $avatar = $user->profile_avatar_path;
        $profileEmail = old('email', $user->email);
    @endphp
    <section class="panel profile-panel" aria-labelledby="profile-title">
        <button type="button" @class(['profile-cover', 'profile-cover-default' => !$banner]) aria-haspopup="dialog" aria-controls="profile-banner-dialog" data-profile-dialog>
            @if ($banner)
                <img class="profile-cover-photo" src="{{ route('profile.banner.show', ['version' => pathinfo($banner, PATHINFO_FILENAME)]) }}" alt="">
            @else
                <img class="profile-cover-brand" src="{{ asset('logo-mayttsup.png') }}" alt="">
            @endif
            <span class="profile-cover-edit">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M4 20l4.5-1L20 7.5a2.5 2.5 0 0 0-3.5-3.5L5 15.5 4 20zM14.5 6l3.5 3.5"/>
                </svg>
                Modifier la bannière
            </span>
        </button>

        <div class="profile-identity">
            <button type="button" class="profile-avatar" aria-label="Modifier la photo de profil" aria-haspopup="dialog" aria-controls="profile-avatar-dialog" data-profile-dialog>
                @if ($avatar)
                    <img class="profile-avatar-photo" src="{{ route('profile.avatar.show', ['version' => pathinfo($avatar, PATHINFO_FILENAME)]) }}" alt="">
                @else
                    <span aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 2)) }}</span>
                @endif
                <span class="profile-avatar-edit" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M4 20l4.5-1L20 7.5a2.5 2.5 0 0 0-3.5-3.5L5 15.5 4 20zM14.5 6l3.5 3.5"/>
                    </svg>
                </span>
            </button>
            <div class="profile-user">
                <h1 id="profile-title">{{ $user->name }}</h1>
                @if ($user->email)
                    <p class="profile-email">{{ $user->email }}</p>
                @endif
                <p>Membre depuis le {{ $user->created_at->format('d/m/Y') }}.</p>
            </div>
            <div class="profile-actions">
                <a class="profile-action profile-tracking" href="{{ route('tracking') }}">Mon suivi</a>
                <button type="button" class="profile-action" aria-haspopup="dialog" aria-controls="profile-edit-dialog" data-profile-dialog>Modifier mon profil</button>
                <button type="button" class="profile-action profile-action-delete" aria-haspopup="dialog" aria-controls="profile-delete-dialog" data-profile-dialog>Supprimer mon compte</button>
            </div>
        </div>

        @if (session('status'))
            <p class="profile-status" role="status">{{ session('status') }}</p>
        @endif
        @if ($user->email === null)
            <p class="profile-status">Ajoute une adresse e-mail via « Modifier mon profil » pour te connecter et réinitialiser ton mot de passe.</p>
        @endif
    </section>

    <dialog class="profile-dialog" id="profile-banner-dialog" aria-labelledby="profile-banner-title" @if ($bannerErrors->any()) data-profile-reopen @endif>
        <div class="profile-dialog-head">
            <h2 id="profile-banner-title">Modifier la bannière</h2>
            <form method="dialog"><button type="submit" class="profile-dialog-close" aria-label="Fermer">×</button></form>
        </div>
        <form class="account-form profile-form" method="post" enctype="multipart/form-data" action="{{ route('profile.banner.update') }}" data-profile-image>
            @csrf
            @method('PUT')
            @if ($bannerErrors->any())
                <ul class="account-errors" role="alert">
                    @foreach ($bannerErrors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            <label>Image de couverture
                <input type="file" name="banner" accept="image/jpeg,image/png,image/webp" aria-describedby="profile-banner-help" required>
            </label>
            <small id="profile-banner-help">JPEG, PNG ou WebP. 4 Mo maximum.</small>
            <img class="profile-banner-preview" alt="Aperçu de la bannière" hidden>
            <button type="submit" class="cta">Enregistrer la bannière</button>
        </form>
        @if ($banner)
            <form class="profile-image-reset" method="post" action="{{ route('profile.banner.destroy') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="profile-action profile-action-delete">Revenir à la bannière par défaut</button>
            </form>
        @endif
    </dialog>

    <dialog class="profile-dialog" id="profile-avatar-dialog" aria-labelledby="profile-avatar-title" @if ($avatarErrors->any()) data-profile-reopen @endif>
        <div class="profile-dialog-head">
            <h2 id="profile-avatar-title">Modifier la photo de profil</h2>
            <form method="dialog"><button type="submit" class="profile-dialog-close" aria-label="Fermer">×</button></form>
        </div>
        <form class="account-form profile-form" method="post" enctype="multipart/form-data" action="{{ route('profile.avatar.update') }}" data-profile-image>
            @csrf
            @method('PUT')
            @if ($avatarErrors->any())
                <ul class="account-errors" role="alert">
                    @foreach ($avatarErrors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            <label>Photo de profil
                <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" aria-describedby="profile-avatar-help" required>
            </label>
            <small id="profile-avatar-help">JPEG, PNG ou WebP. 4 Mo maximum.</small>
            <img class="profile-avatar-preview" alt="Aperçu de la photo de profil" hidden>
            <button type="submit" class="cta">Enregistrer la photo</button>
        </form>
        @if ($avatar)
            <form class="profile-image-reset" method="post" action="{{ route('profile.avatar.destroy') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="profile-action profile-action-delete">Revenir à mes initiales</button>
            </form>
        @endif
    </dialog>

    <dialog class="profile-dialog" id="profile-edit-dialog" aria-labelledby="profile-edit-title" @if ($editErrors->any() || session('complete_email')) data-profile-reopen @endif>
        <div class="profile-dialog-head">
            <h2 id="profile-edit-title">Modifier mon profil</h2>
            <form method="dialog"><button type="submit" class="profile-dialog-close" aria-label="Fermer">×</button></form>
        </div>
        <form class="account-form profile-form" method="post" action="{{ route('profile.update') }}">
            @csrf
            @method('PUT')
            @if ($user->email === null)
                <p>Ajoute ton adresse e-mail et confirme avec ton mot de passe actuel.</p>
            @endif
            @if ($editErrors->any())
                <ul class="account-errors" role="alert">
                    @foreach ($editErrors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            <label>Pseudo
                <input name="name" autocomplete="username" minlength="3" maxlength="32" required value="{{ is_string(old('name')) ? old('name') : $user->name }}">
            </label>
            <label>Adresse e-mail
                <input type="email" name="email" autocomplete="email" maxlength="254" value="{{ is_string($profileEmail) ? $profileEmail : '' }}" required>
            </label>
            <label>Mot de passe actuel
                <input type="password" name="current_password" autocomplete="current-password" required>
            </label>
            <label>Nouveau mot de passe (facultatif)
                <input type="password" name="password" autocomplete="new-password" minlength="12" aria-describedby="profile-password-help">
            </label>
            <small id="profile-password-help">Utilise au moins 12 caractères.</small>
            <label>Confirmer le nouveau mot de passe
                <input type="password" name="password_confirmation" autocomplete="new-password">
            </label>
            <button type="submit" class="cta">Enregistrer les modifications</button>
        </form>
    </dialog>

    <dialog class="profile-dialog" id="profile-delete-dialog" aria-labelledby="profile-delete-title" @if ($deletionErrors->any()) data-profile-reopen @endif>
        <div class="profile-dialog-head">
            <h2 id="profile-delete-title">Supprimer mon compte</h2>
            <form method="dialog"><button type="submit" class="profile-dialog-close" aria-label="Fermer">×</button></form>
        </div>
        <form class="account-form profile-form" method="post" action="{{ route('profile.delete') }}">
            @csrf
            @method('DELETE')
            @if ($deletionErrors->any())
                <ul class="account-errors" role="alert">
                    @foreach ($deletionErrors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            <label>Mot de passe actuel
                <input type="password" name="current_password" autocomplete="current-password" required>
            </label>
            <label class="profile-confirmation">
                <input type="checkbox" name="confirm_deletion" value="1" required>
                <span>Je confirme la suppression définitive de mon compte et de mon suivi.</span>
            </label>
            <button type="submit" class="cta profile-delete-button">Supprimer définitivement</button>
        </form>
    </dialog>
@else
    @php
        $isLogin = $mode === 'login';
        $isRegistration = $mode === 'register';
        $isReset = $mode === 'reset-password';
        $isForgot = $mode === 'forgot-password';
        $registrationClosed = $isRegistration && !config('mayytsup.registration_open');
        $legacyName = old('legacy_name');
        $legacyOpen = $isLogin && ($legacyName !== null || $errors->has('legacy_name'));
        $accountEmail = old('email', $email ?? '');
        [$heading, $action, $submitLabel] = match ($mode) {
            'register' => ['Inscription', 'register', 'Inscription'],
            'forgot-password' => ['Mot de passe oublié', 'password.email', 'M’envoyer un lien'],
            'reset-password' => ['Nouveau mot de passe', 'password.update', 'Réinitialiser mon mot de passe'],
            default => ['Connexion', 'login', 'Me connecter'],
        };
    @endphp
    <div class="account-shell">
        <a class="account-home" href="{{ route('home') }}">
            <img src="{{ asset('logo-mayttsup.png') }}" alt="MayttSup, accueil">
        </a>
        <section class="panel account-panel" aria-labelledby="account-title">
            <h1 id="account-title">{{ $heading }}</h1>
            @if (session('status'))
                <p class="account-status" role="status">{{ session('status') }}</p>
            @endif
            @if ($isForgot)
                <p class="account-help">Saisis l’adresse e-mail associée à ton compte pour recevoir un lien de réinitialisation.</p>
            @endif
            @if ($errors->any() && !$legacyOpen)
                <ul class="account-errors" id="account-errors" role="alert">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif

            @if ($registrationClosed)
                <div class="account-form">
            @else
                <form method="post" action="{{ route($action) }}" class="account-form">
                    @csrf
            @endif
                <fieldset class="account-fields" @disabled($registrationClosed)>
                    @if ($isRegistration)
                        <label>Pseudo
                            <input name="name" autocomplete="nickname" maxlength="32" minlength="3" value="{{ is_string(old('name')) ? old('name') : '' }}" required>
                        </label>
                    @endif
                    @if ($isReset)
                        <input type="hidden" name="token" value="{{ $token }}">
                    @endif
                    <label>Adresse e-mail
                        <input type="email" name="email" autocomplete="{{ $isLogin || $isReset ? 'username' : 'email' }}" maxlength="254" value="{{ is_string($accountEmail) ? $accountEmail : '' }}" @if (!$legacyOpen && $errors->has('email')) aria-invalid="true" aria-describedby="account-errors" @endif required>
                    </label>
                    @unless ($isForgot)
                        <label>{{ $isReset ? 'Nouveau mot de passe' : 'Mot de passe' }}
                            <input type="password" name="password" autocomplete="{{ $isLogin ? 'current-password' : 'new-password' }}" @unless ($isLogin) minlength="12" aria-describedby="account-password-help" @endunless required>
                        </label>
                    @endunless
                    @if ($isRegistration || $isReset)
                        <small id="account-password-help">Utilise au moins 12 caractères.</small>
                        <label>Confirmer le mot de passe
                            <input type="password" name="password_confirmation" autocomplete="new-password" required>
                        </label>
                    @endif
                    @if ($isRegistration)
                        <input type="hidden" name="terms_version" value="{{ config('mayytsup.terms_version') }}">
                        <div class="account-consent">
                            <input type="checkbox" id="account-terms" name="terms" value="1" required aria-labelledby="account-terms-label" @checked(!$registrationClosed && old('terms') === '1' && old('terms_version') === config('mayytsup.terms_version'))>
                            <span id="account-terms-label"><label for="account-terms">J’ai lu et j’accepte les</label> <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener">conditions d’utilisation</a>.</span>
                        </div>
                    @endif
                    <button type="submit" class="cta">{{ $submitLabel }}</button>
                </fieldset>
            @if ($registrationClosed)
                </div>
            @else
                </form>
            @endif

            @if ($isLogin)
                <p class="account-recovery"><a href="{{ route('password.request') }}">Mot de passe oublié ?</a></p>
                <details class="account-legacy" @if ($legacyOpen) open @endif>
                    <summary>Ancien compte sans adresse e-mail ?</summary>
                    <p>Connecte-toi avec ton ancien pseudo pour ajouter une adresse e-mail à ton compte.</p>
                    @if ($legacyOpen && $errors->any())
                        <ul class="account-errors" id="account-legacy-errors" role="alert">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <form method="post" action="{{ route('login') }}" class="account-form">
                        @csrf
                        <fieldset class="account-fields">
                            <label>Ancien pseudo
                                <input name="legacy_name" autocomplete="username" maxlength="32" value="{{ is_string($legacyName) ? $legacyName : '' }}" @if ($errors->has('legacy_name')) aria-invalid="true" aria-describedby="account-legacy-errors" @endif required>
                            </label>
                            <label>Mot de passe
                                <input type="password" name="password" autocomplete="current-password" required>
                            </label>
                            <button type="submit" class="cta">Continuer avec mon pseudo</button>
                        </fieldset>
                    </form>
                </details>
                <p class="account-switch">Pas encore de compte ? <a href="{{ route('register') }}">Inscription</a></p>
            @elseif ($isRegistration)
                <p class="account-switch">
                    Déjà inscrit ? <a href="{{ route('login') }}">Se connecter</a>
                </p>
            @else
                <p class="account-switch"><a href="{{ route('login') }}">Retour à la connexion</a></p>
            @endif
        </section>
        <div class="account-legal">
            <a href="{{ route('legal.terms') }}">Conditions d’utilisation</a>
            <a href="{{ route('legal.privacy') }}">Confidentialité</a>
        </div>
    </div>
@endif
@endsection

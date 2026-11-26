@extends('layout')

@section('body-class', 'members-page')
@section('page-title', $member->name.' · Gestion des membres · MayttSup')

@push('styles')
    <link rel="stylesheet" href="{{ asset('admin-members.css') }}?v={{ filemtime(public_path('admin-members.css')) }}">
@endpush

@section('content')
@php
    $updateErrors = $errors->getBag('memberUpdate');
    $suspensionErrors = $errors->getBag('memberSuspension');
    $deletionErrors = $errors->getBag('memberDeletion');
    $name = $updateErrors->any() ? old('name') : $member->name;
    $email = $updateErrors->any() ? old('email', $member->email) : $member->email;
    $avatar = $member->profile_avatar_path;
    $banner = $member->profile_banner_path;
    $suspended = $member->suspended_at !== null;
    $images = [
        'avatar' => ['Photo de profil', $avatar, 'memberAvatar', 'Revenir aux initiales'],
        'banner' => ['Bannière', $banner, 'memberBanner', 'Revenir à la bannière par défaut'],
    ];
@endphp

<section class="members-admin member-detail" aria-labelledby="member-title">
    <a class="member-back" href="{{ route('admin.members.index') }}"><span aria-hidden="true">←</span> Retour aux membres</a>

    <div class="member-panel member-summary">
        <div @class(['member-cover', 'member-cover-default' => !$banner]) aria-hidden="true">
            @if ($banner)
                <img src="{{ route('admin.members.images.show', ['member' => $member, 'type' => 'banner', 'version' => pathinfo($banner, PATHINFO_FILENAME)]) }}" alt="">
            @endif
        </div>
        <div class="member-summary-content">
            <span class="member-avatar" aria-hidden="true">
                @if ($avatar)
                    <img src="{{ route('admin.members.images.show', ['member' => $member, 'type' => 'avatar', 'version' => pathinfo($avatar, PATHINFO_FILENAME)]) }}" alt="">
                @else
                    {{ mb_strtoupper(mb_substr($member->name, 0, 2)) }}
                @endif
            </span>
            <div class="member-summary-identity">
                <h1 id="member-title">{{ $member->name }}</h1>
                <p>{{ $member->email ?: 'Aucune adresse e-mail' }}</p>
                @if ($member->created_at)
                    <p>Membre depuis le <time datetime="{{ $member->created_at->toDateString() }}">{{ $member->created_at->format('d/m/Y') }}</time></p>
                @endif
            </div>
            <div class="member-badges">
                @if ($member->is_admin)
                    <span class="member-badge member-badge-admin">Administrateur</span>
                @endif
                <span @class(['member-badge', 'member-badge-suspended' => $suspended])>{{ $suspended ? 'Suspendu' : 'Actif' }}</span>
                @if (config('chat.enabled') && auth()->user()?->is_admin && !$member->is_admin && !$suspended)
                    <button type="button" class="member-button member-primary" data-chat-open-direct="{{ $member->id }}"
                        aria-controls="mayytsup-chat">Envoyer un message</button>
                @endif
            </div>
        </div>
    </div>

    @if (session('status'))
        <p class="member-message" role="status">{{ session('status') }}</p>
    @endif

    @if ($member->is_admin)
        <p class="member-panel member-empty">Les comptes administrateurs sont protégés.</p>
    @else
        <div class="member-edit-grid">
            <section class="member-panel member-section" aria-labelledby="member-account-title">
                <h2 id="member-account-title">Informations du compte</h2>
                @if ($updateErrors->any())
                    <ul class="member-errors" id="member-update-errors" role="alert">
                        @foreach ($updateErrors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif
                <form class="member-form" method="post" action="{{ route('admin.members.update', $member) }}">
                    @csrf
                    @method('PUT')
                    <label>Pseudo
                        <input type="text" name="name" autocomplete="off" minlength="3" maxlength="32" value="{{ is_string($name) ? $name : '' }}" required
                            @if ($updateErrors->has('name')) aria-invalid="true" aria-describedby="member-update-errors" @endif>
                    </label>
                    <label>Adresse e-mail
                        <input type="email" name="email" autocomplete="off" maxlength="254" value="{{ is_string($email) ? $email : '' }}" @required($member->email !== null)
                            @if ($updateErrors->has('email')) aria-invalid="true" aria-describedby="member-update-errors" @endif>
                    </label>
                    <button class="member-button member-primary" type="submit">Enregistrer les informations</button>
                </form>
            </section>

            <section class="member-panel member-section" aria-labelledby="member-access-title">
                <h2 id="member-access-title">Accès au compte</h2>
                <p>{{ $suspended ? 'Le membre ne peut plus se connecter.' : 'Suspendre le compte déconnecte le membre et bloque ses prochaines connexions.' }}</p>
                @if ($suspensionErrors->any())
                    <ul class="member-errors" role="alert">
                        @foreach ($suspensionErrors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif
                <form class="member-form" method="post" action="{{ route('admin.members.suspension', $member) }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="suspended" value="{{ $suspended ? '0' : '1' }}">
                    <button class="member-button {{ $suspended ? 'member-primary' : 'member-danger' }}" type="submit">{{ $suspended ? 'Réactiver le compte' : 'Suspendre le compte' }}</button>
                </form>
            </section>

            @if (config('chat.enabled'))
                @php
                    $chatErrors = $errors->getBag('memberChatAccess');
                    $selectedPlan = $chatErrors->any() ? old('plan') : ($member->chat_plan ?? 'none');
                    $selectedModerator = $chatErrors->any() ? in_array(old('moderator'), [1, '1', true], true) : $member->is_chat_moderator;
                @endphp
                <section class="member-panel member-section" aria-labelledby="member-chat-title">
                    <h2 id="member-chat-title">Formule à vie et rôle de tchat</h2>
                    @if ($chatErrors->any())
                        <ul class="member-errors" id="member-chat-errors" role="alert">
                            @foreach ($chatErrors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <form class="member-form" method="post" action="{{ route('admin.members.chat-access', $member) }}" @if ($chatErrors->any()) aria-describedby="member-chat-errors" @endif>
                        @csrf
                        @method('PUT')
                        <label>Offrir ou changer la formule
                            <select name="plan" required>
                                <option value="none" @selected($selectedPlan === 'none')>Aucun abonnement</option>
                                <option value="basic" @selected($selectedPlan === 'basic')>0,99 € · Tchat en illimité</option>
                                <option value="plus" @selected($selectedPlan === 'plus')>9,99 € · Suivi complet</option>
                            </select>
                        </label>
                        <label>Rôle dans le tchat
                            <select name="moderator" required>
                                <option value="0" @selected(!$selectedModerator)>Membre</option>
                                <option value="1" @selected($selectedModerator)>Modérateur</option>
                            </select>
                        </label>
                        <button class="member-button member-primary" type="submit">Enregistrer les accès</button>
                    </form>
                </section>
            @endif

            @foreach ($images as $type => [$label, $path, $errorBag, $resetLabel])
                @php
                    $imageErrors = $errors->getBag($errorBag);
                    $imageRoute = ['member' => $member, 'type' => $type];
                @endphp
                <section class="member-panel member-section" aria-labelledby="member-{{ $type }}-title">
                    <h2 id="member-{{ $type }}-title">{{ $label }}</h2>
                    @if ($imageErrors->any())
                        <ul class="member-errors" id="member-{{ $type }}-errors" role="alert">
                            @foreach ($imageErrors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <form class="member-form" method="post" enctype="multipart/form-data" action="{{ route('admin.members.images.update', $imageRoute) }}">
                        @csrf
                        @method('PUT')
                        <label>{{ $label }}
                            <input type="file" name="image" accept="image/jpeg,image/png,image/webp" aria-describedby="member-{{ $type }}-help{{ $imageErrors->any() ? ' member-'.$type.'-errors' : '' }}" @if ($imageErrors->any()) aria-invalid="true" @endif required>
                        </label>
                        <small id="member-{{ $type }}-help">JPEG, PNG ou WebP. 4 Mo maximum.</small>
                        <button class="member-button member-primary" type="submit">{{ $type === 'avatar' ? 'Enregistrer la photo' : 'Enregistrer la bannière' }}</button>
                    </form>
                    @if ($path)
                        <form class="member-image-reset" method="post" action="{{ route('admin.members.images.destroy', $imageRoute) }}">
                            @csrf
                            @method('DELETE')
                            <button class="member-button" type="submit">{{ $resetLabel }}</button>
                        </form>
                    @endif
                </section>
            @endforeach

            <section class="member-panel member-section member-deletion" aria-labelledby="member-deletion-title">
                <h2 id="member-deletion-title">Suppression du compte</h2>
                @if ($deletionErrors->any())
                    <ul class="member-errors" id="member-deletion-errors" role="alert">
                        @foreach ($deletionErrors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif
                <form class="member-form" method="post" action="{{ route('admin.members.destroy', $member) }}">
                    @csrf
                    @method('DELETE')
                    <label class="member-confirmation">
                        <input type="checkbox" name="confirm_deletion" value="1" required @if ($deletionErrors->any()) aria-invalid="true" aria-describedby="member-deletion-errors" @endif>
                        <span>Je confirme la suppression définitive de ce compte et de son suivi.</span>
                    </label>
                    <button class="member-button member-danger" type="submit">Supprimer définitivement</button>
                </form>
            </section>
        </div>
    @endif
</section>
@endsection

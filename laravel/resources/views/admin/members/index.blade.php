@extends('layout')

@section('body-class', 'members-page')
@section('page-title', 'Membres · Administration · MayttSup')

@push('styles')
    <link rel="stylesheet" href="{{ asset('admin-members.css') }}?v={{ filemtime(public_path('admin-members.css')) }}">
@endpush

@section('content')
<section class="members-admin" aria-labelledby="members-title">
    <h1 id="members-title">Gestion des membres</h1>

    @if (session('status'))
        <p class="member-message" role="status">{{ session('status') }}</p>
    @endif

    <form class="member-panel member-search" method="get" action="{{ route('admin.members.index') }}" role="search" aria-label="Rechercher un membre">
        <label>Rechercher un membre
            <input type="search" name="q" maxlength="254" value="{{ $query }}" placeholder="Pseudo ou adresse e-mail">
        </label>
        <label>Statut
            <select name="filter">
                <option value="all" @selected($filter === 'all')>Tous les comptes</option>
                <option value="active" @selected($filter === 'active')>Comptes actifs</option>
                <option value="suspended" @selected($filter === 'suspended')>Comptes suspendus</option>
            </select>
        </label>
        <button class="member-button member-primary" type="submit">Rechercher</button>
        @if ($query !== '' || $filter !== 'all')
            <a class="member-button" href="{{ route('admin.members.index') }}">Réinitialiser</a>
        @endif
    </form>

    <p class="member-count">{{ $members->total() }} {{ $members->total() > 1 ? 'comptes' : 'compte' }}</p>
    @if ($members->isEmpty())
        <p class="member-panel member-empty">Aucun membre ne correspond à cette recherche.</p>
    @else
        <ul class="member-list">
            @foreach ($members as $member)
                <li class="member-panel">
                    <a class="member-card" href="{{ route('admin.members.edit', $member) }}">
                        <span @class(['member-cover', 'member-cover-default' => !$member->profile_banner_path]) aria-hidden="true">
                            @if ($member->profile_banner_path)
                                <img src="{{ route('admin.members.images.show', ['member' => $member, 'type' => 'banner', 'version' => pathinfo($member->profile_banner_path, PATHINFO_FILENAME)]) }}" loading="lazy" decoding="async" alt="">
                            @endif
                        </span>
                        <span class="member-card-content">
                            <span class="member-avatar" aria-hidden="true">
                                @if ($member->profile_avatar_path)
                                    <img src="{{ route('admin.members.images.show', ['member' => $member, 'type' => 'avatar', 'version' => pathinfo($member->profile_avatar_path, PATHINFO_FILENAME)]) }}" loading="lazy" decoding="async" alt="">
                                @else
                                    {{ mb_strtoupper(mb_substr($member->name, 0, 2)) }}
                                @endif
                            </span>
                            <span class="member-card-identity">
                                <strong>{{ $member->name }}</strong>
                                <small>{{ $member->email ?: 'Aucune adresse e-mail' }}</small>
                            </span>
                            <span class="member-card-meta">
                                <span class="member-badges">
                                    @if ($member->is_admin)
                                        <span class="member-badge member-badge-admin">Administrateur</span>
                                    @endif
                                    <span @class(['member-badge', 'member-badge-suspended' => $member->suspended_at])>{{ $member->suspended_at ? 'Suspendu' : 'Actif' }}</span>
                                </span>
                                @if ($member->created_at)
                                    <time datetime="{{ $member->created_at->toDateString() }}">Inscrit le {{ $member->created_at->format('d/m/Y') }}</time>
                                @endif
                            </span>
                            <span class="member-card-link">{{ $member->is_admin ? 'Voir la fiche' : 'Gérer le compte' }} <span aria-hidden="true">→</span></span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($members->hasPages())
        <nav class="member-pagination" aria-label="Pagination des membres">
            @if ($members->previousPageUrl())
                <a class="member-button" href="{{ $members->previousPageUrl() }}" rel="prev">Précédente</a>
            @endif
            <span>Page {{ $members->currentPage() }} sur {{ $members->lastPage() }}</span>
            @if ($members->nextPageUrl())
                <a class="member-button" href="{{ $members->nextPageUrl() }}" rel="next">Suivante</a>
            @endif
        </nav>
    @endif
</section>
@endsection

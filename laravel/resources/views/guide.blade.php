@extends('layout')

@section('body-class', 'page-home')

@section('content')
<section id="guide" aria-label="Carrousel des démarches" data-tracking-url="{{ route('tracking', absolute: false) }}">
    <div class="deck-head">
        <h1>Mes <i>démarches</i></h1>
        <p class="intro-accueil">De Mayotte à la métropole, MayttSup t’accompagne à chaque étape pour préparer tes études supérieures. Demande tes aides, trouve ton logement et organise ton départ jusqu’à ton installation.</p>
    </div>

    <div class="deck-shell">
        <button type="button" class="turn prev" aria-label="Démarche précédente">←</button>
        <div class="deck" id="deck">
            @foreach ($steps as $step)
                <article class="slide" data-id="{{ $step['id'] }}" data-stage="{{ $step['stage'] }}" data-deadline="{{ $deadlines[$step['id']] ?? '' }}" @if ($loop->first) data-slot="center" @elseif ($loop->index === 1) data-slot="right" @elseif ($loop->last) data-slot="left" @else hidden @endif>
                    <button class="card-face" type="button" aria-haspopup="dialog">
                        <img alt="" width="620" height="334" @unless ($loop->first) loading="lazy" @endunless src="{{ asset('cartes/'.$step['id'].'.webp') }}">
                        <span class="card-text">
                            <small>{{ $step['category'] }} · {{ $step['stage'] }}</small>
                            <strong>{{ $step['title'] }}</strong>
                            <span>{{ $step['summary'] }}</span>
                        </span>
                    </button>

                    <div class="card-detail" hidden>
                        <p class="deadline-line"></p>
                        <p>{{ $step['description'] }}</p>
                        <div class="guide-actions">
                            <a href="{{ $step['link_url'] }}" target="_blank" rel="noopener noreferrer">{{ $step['link_label'] }}</a>
                            <a class="cta" href="{{ route('tracking') }}">{{ auth()->check() ? 'Mon suivi' : 'Se connecter pour suivre mes démarches' }}</a>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
        <button type="button" class="turn next" aria-label="Démarche suivante">→</button>
    </div>
</section>

<dialog id="reader" aria-labelledby="reader-title">
    <button class="reader-close" type="button" aria-label="Fermer la fiche">×</button>
    <img id="reader-art" alt="">
    <div class="reader-text">
        <small id="reader-stage"></small>
        <h2 id="reader-title"></h2>
        <div id="reader-content"></div>
    </div>
</dialog>
@endsection

@section('scripts')
    <script src="{{ asset('guide.js') }}?v={{ filemtime(public_path('guide.js')) }}" defer></script>
@endsection

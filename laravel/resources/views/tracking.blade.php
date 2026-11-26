@extends('layout')
@section('body-class', 'page-tracking')
@section('page-title', 'Mon suivi · MayttSup')

@push('styles')
    <link rel="stylesheet" href="{{ asset('tracking.css') }}?v={{ filemtime(public_path('tracking.css')) }}">
@endpush

@section('content')
<section id="suivi" class="suivi-page" aria-labelledby="suivi-title">
    <h1 id="suivi-title" tabindex="-1">Mon <i>suivi</i></h1>
    <div class="suivi-dashboard">
        <div class="progress-overview">
            <div class="task-wheel" role="progressbar" aria-label="Progression des démarches" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                <svg viewBox="1 1 40 40" focusable="false" aria-hidden="true">
                    <defs>
                        <linearGradient id="wheel-incomplete" x2="1" y2="1">
                            <stop offset="0" stop-color="#e2dbd3"/>
                            <stop offset="1" stop-color="#d1c8bd"/>
                        </linearGradient>
                        <linearGradient id="wheel-complete" x2="1" y2="1">
                            <stop offset="0" stop-color="#ffcf54"/>
                            <stop offset="1" stop-color="#fcb200"/>
                        </linearGradient>
                    </defs>
                    <g transform="rotate(-90 21 21)">
                        @foreach ($steps as $step)
                            <circle class="wheel-segment" data-step="{{ $step['id'] }}" cx="21" cy="21" r="16" pathLength="100" stroke-dasharray="0 100"/>
                        @endforeach
                    </g>
                </svg>
                <span id="wheel-label" aria-hidden="true">0 %</span>
            </div>
            <span id="saveinfo" class="visually-hidden" role="status"></span>
        </div>

        <section class="suivi-sidebar step-carousel" id="step-carousel" aria-labelledby="next-title" aria-roledescription="carrousel" tabindex="0">
            <div class="next-step">
                <div class="step-ribbon"><h2 id="next-title">Prochaine étape</h2></div>
                <div id="step-cards">
                    @foreach ($steps as $step)
                        <article class="suivi-row" data-step="{{ $step['id'] }}" data-deadline="{{ $deadlines[$step['id']] ?? '' }}" data-save-url="{{ route('progress.update', ['kind' => 'step', 'item' => $step['id']], false) }}" @unless ($loop->first) hidden @endunless>
                            <div class="step-heading">
                                <svg class="step-icon" viewBox="0 0 32 36" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                    <path d="M6 2.5h13l9 9v20a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-27a2 2 0 0 1 2-2Z"/>
                                    <path d="M19 2.5v9h9M10 16h12m-12 6h12m-12 6h8"/>
                                </svg>
                                <div>
                                    <h3>{{ $step['title'] }}</h3>
                                    <p class="step-date"><strong>Échéance</strong> <span class="step-deadline"></span></p>
                                </div>
                            </div>
                            <p class="step-description">{{ $step['description'] }}</p>

                            @if ($step['proofs'] || $step['proof_note'])
                                <div class="suivi-documents">
                                    @if ($step['proofs'])
                                        <ul aria-label="Justificatifs à transmettre">
                                            @foreach ($step['proofs'] as $proof)
                                                <li>{{ $proof }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    @if ($step['proof_note'])
                                        <p class="step-note">
                                            <span aria-hidden="true">i</span>
                                            {{ $step['proof_note'] }}
                                        </p>
                                    @endif
                                </div>
                            @endif

                            @if ($step['id'] === 'bagages')
                                <div class="step-checklist">
                                    <fieldset class="documents">
                                        <legend>Mes documents à emporter</legend>
                                        @foreach ($documents as $id => $label)
                                            <label><input type="checkbox" data-document="{{ $id }}" data-save-url="{{ route('progress.update', ['kind' => 'document', 'item' => $id], false) }}" @checked(in_array($id, $completedDocuments, true))> {{ $label }}</label>
                                        @endforeach
                                    </fieldset>
                                </div>
                            @endif

                            <div class="step-actions">
                                <a class="cta" href="{{ $step['link_url'] }}" target="_blank" rel="noopener noreferrer">
                                    {{ $step['link_label'] }}
                                    <span aria-hidden="true">→</span>
                                </a>
                                <label>Statut
                                    <span class="step-status-field">
                                        <select class="step-status" aria-label="Statut de la démarche · {{ $step['title'] }}">
                                            @foreach ($statuses as $status => $label)
                                                <option value="{{ $status }}" @selected(($stepStatuses[$step['id']] ?? 'todo') === $status)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </span>
                                </label>
                            </div>
                        </article>
                    @endforeach
                    <p id="steps-empty" hidden></p>
                </div>
                <p id="step-save-error" role="alert" hidden></p>
            </div>
            <button type="button" class="step-arrow step-prev" aria-label="Démarche précédente" aria-controls="step-cards">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M19 12H5m7-7-7 7 7 7"/></svg>
            </button>
            <button type="button" class="step-arrow step-next" aria-label="Démarche suivante" aria-controls="step-cards">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14m-7-7 7 7-7 7"/></svg>
            </button>
            <p id="step-announcement" class="visually-hidden" aria-live="polite"></p>
        </section>
    </div>
</section>
@endsection

@section('scripts')
<script src="{{ asset('guide.js') }}?v={{ filemtime(public_path('guide.js')) }}" defer></script>
@endsection

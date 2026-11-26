@extends('layout')

@push('styles')
<link rel="stylesheet" href="{{ asset('legal.css') }}?v={{ filemtime(public_path('legal.css')) }}">
@endpush

@section('content')
<div class="container legal-page">
    <nav class="legal-nav" aria-label="Informations légales">
        <a href="{{ route('legal.terms') }}" @if ($pageKey === 'conditions') aria-current="page" @endif>Conditions d’utilisation</a>
        <a href="{{ route('legal.privacy') }}" @if ($pageKey === 'confidentialite') aria-current="page" @endif>Confidentialité</a>
        <a href="{{ route('legal.notices') }}" @if ($pageKey === 'mentions-legales') aria-current="page" @endif>Mentions légales</a>
    </nav>

    <article class="legal-document" aria-labelledby="legal-title">
        <header class="legal-document-heading">
            <h1 id="legal-title">{{ $page['title'] }}</h1>
            @if ($pageKey === 'conditions')
                <p class="legal-version">Version du <time datetime="{{ $termsVersion }}">{{ \Illuminate\Support\Carbon::parse($termsVersion)->format('d/m/Y') }}</time></p>
            @endif
        </header>

        @foreach ($page['sections'] as [$heading, $paragraph])
            <section>
                <h2>{{ $heading }}</h2>
                <p>{{ $paragraph }}</p>
            </section>
        @endforeach

        @if ($pageKey === 'mentions-legales' && array_filter($editor))
            <section>
                <h2>Édition et publication</h2>
                <address>
                    @if ($editor['name']) <p>{{ $editor['name'] }}</p> @endif
                    @if ($editor['address']) <p>{{ $editor['address'] }}</p> @endif
                    @if ($editor['publication_director']) <p>Direction de la publication — {{ $editor['publication_director'] }}</p> @endif
                </address>
            </section>
        @endif

        @if (!empty($page['show_hosting']) && array_filter($hosting))
            <section>
                <h2>Hébergement</h2>
                <address>
                    @if ($hosting['name']) <p>{{ $hosting['name'] }}</p> @endif
                    @if ($hosting['address']) <p>{{ $hosting['address'] }}</p> @endif
                    @if ($hosting['phone']) <p><a href="tel:{{ preg_replace('/[^+0-9]/', '', $hosting['phone']) }}">{{ $hosting['phone'] }}</a></p> @endif
                </address>
            </section>
        @endif

        @if ($pageKey === 'confidentialite')
            <section>
                <h2>Durée de la session</h2>
                <p>La session expire après {{ $sessionLifetime }} minutes d’inactivité. Sur un appareil partagé, déconnecte-toi après utilisation.</p>
            </section>
        @endif

        @if (!empty($page['show_contact']) && $contactEmail)
            <section>
                <h2>Contact</h2>
                <p><a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a></p>
            </section>
        @endif
    </article>
</div>
@endsection

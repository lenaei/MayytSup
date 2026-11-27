@extends('layout')

@section('page-title', 'Tarifs · MayttSup')
@section('body-class', 'page-pricing')

@push('styles')
    <link rel="stylesheet" href="{{ asset('pricing.css') }}?v={{ filemtime(public_path('pricing.css')) }}">
@endpush

@section('content')
<section class="pricing" aria-labelledby="pricing-title">
    <h1 id="pricing-title">Tarifs</h1>

    <div class="pricing-grid">
        @foreach (['0,99 €' => ['Tchat en illimité'], '4,99 €' => ['Tchat en illimité', 'Suivi complet']] as $amount => $benefits)
            <article class="pricing-card" aria-labelledby="pricing-offer-{{ $loop->iteration }}">
                <h2 id="pricing-offer-{{ $loop->iteration }}" class="pricing-amount">{{ $amount }}</h2>
                <ul class="pricing-benefits">
                    @foreach ($benefits as $benefit)
                        <li>{{ $benefit }}</li>
                    @endforeach
                </ul>
                <p class="pricing-lifetime">Paiement unique · Accès à vie</p>
                @if ($loop->last)
                    <p class="pricing-lifetime">Surclassement depuis la formule à 0,99 € pour 4,00 €</p>
                @endif
            </article>
        @endforeach
    </div>
    <p class="pricing-note">Sans abonnement, tu peux envoyer un seul message.</p>
    <p class="pricing-activation">Les formules sont activées par l’équipe.</p>
</section>
@endsection

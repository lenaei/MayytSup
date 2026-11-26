@extends('layout')
@section('content')
<section id="guide" aria-label="Carrousel des démarches">
<div class="deck-head"><h1>Mes <i>démarches.</i></h1><p>De Mayotte à la métropole, MayttSup t’accompagne à chaque étape pour préparer tes études supérieures. Demande tes aides, trouve ton logement et organise ton départ jusqu’à ton installation.</p></div>
<ul class="stage-key" aria-label="Les quatre étapes du parcours"><li><i aria-hidden="true" style="background:#e9bd40"></i>Avant les résultats</li><li><i aria-hidden="true" style="background:#a58bd0"></i>Après le bac</li><li><i aria-hidden="true" style="background:#57b7ae"></i>Avant le départ</li><li><i aria-hidden="true" style="background:#df926b"></i>À l’arrivée</li></ul>
<div class="deck-shell"><button type="button" class="turn prev" aria-label="Démarche précédente">←</button>
<div class="deck" id="deck">
@foreach ($steps as $s)
<article class="slide" data-id="{{ $s[0] }}" data-stage="{{ $s[1] }}"><button class="card-face" type="button" aria-haspopup="dialog"><img alt="" width="560" height="244" src="cartes/{{ $s[0] }}.jpg"><span class="card-text"><small>{{ $loop->iteration }}. {{ $s[2] }} · {{ $s[1] }}</small><strong>{{ $s[3] }}</strong><span>{{ $s[7] }}</span></span></button>
<div class="card-detail" hidden><p>{{ $s[4] }}</p><a href="{{ $s[6] }}" target="_blank" rel="noopener noreferrer">{{ $s[5] }}</a>@if ($s[0] === 'bagages')
<fieldset class="documents"><legend>Mes documents à emporter</legend>
<label><input type="checkbox" data-document="identite"> Carte d’identité ou passeport en cours de validité, selon le trajet</label>
<label><input type="checkbox" data-document="sejour"> Titre de séjour et autorisation de voyage, si ta situation les exige</label>
<label><input type="checkbox" data-document="vitale"> Carte Vitale, si tu en as une</label>
<label><input type="checkbox" data-document="droits"> Attestation de droits à l’Assurance Maladie ou à la CSSM</label>
<label><input type="checkbox" data-document="bac"> Relevé de notes du bac avec ton numéro INE</label>
<label><input type="checkbox" data-document="admission"> Attestation d’admission, puis certificat de scolarité dès sa délivrance</label>
<label><input type="checkbox" data-document="rib"> RIB à ton nom pour le versement des aides</label>
<label><input type="checkbox" data-document="fiscal"> Avis fiscal du foyer demandé pour le DSE</label>
<label><input type="checkbox" data-document="bourse"> Notifications de bourse et réponses de LADOM ou du Département, dès réception</label>
<label><input type="checkbox" data-document="logement"> Bail ou attestation d’hébergement et adresse de ton premier logement</label>
<label><input type="checkbox" data-document="billet"> Billet de transport et détails de la réservation</label>
</fieldset>
@endif
<label class="completion"><input type="checkbox" class="complete-step"> Démarche terminée</label></div></article>
@endforeach
</div><button type="button" class="turn next" aria-label="Démarche suivante">→</button></div>

<div class="deck-foot"><span id="position"></span><button type="button" id="play"></button></div></section>
<dialog id="reader" aria-labelledby="reader-title"><button class="reader-close" type="button" aria-label="Fermer la fiche">×</button><img id="reader-art" alt=""><div class="reader-text"><small id="reader-stage"></small><h2 id="reader-title"></h2><div id="reader-content"></div></div></dialog>
<section class="track" id="suivi"><div><h2>Mon suivi</h2><small id="saveinfo">Enregistré sur cet appareil</small></div><div class="meter"><b id="count" aria-live="polite"></b><progress id="meter" value="0" max="{{ count($steps) }}" aria-label="Démarches terminées"></progress></div></section>

@endsection
@section('scripts')
<script src="{{ asset('guide.js') }}"></script>
@endsection

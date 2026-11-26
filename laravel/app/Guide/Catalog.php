<?php

namespace App\Guide;

final class Catalog
{
    public const STATUSES = [
        'todo' => 'À faire',
        'in-progress' => 'En cours',
        'waiting' => 'En attente de réponse',
        'done' => 'Terminée',
        'not-applicable' => 'Non concerné',
    ];

    private const PROOFS = [
        'dse' => ['Avis fiscal de référence demandé pour ton foyer', 'RIB à ton nom'],
        'inscription' => ['Attestation CVEC, si ta formation est concernée'],
        'bourse-dpsu' => ['RIB', 'Autres pièces précisées dans ton dossier APRES-BAC'],
        'visale' => ['Visa Visale à remettre au bailleur une fois obtenu'],
        'mobilite-dpsu' => ['Billet d’avion', 'Certificat de scolarité de l’année financée'],
        'caf' => ['Bail et RIB à préparer pour ta demande'],
    ];

    private const PROOF_NOTES = [
        'admission' => 'Consulte les consignes de ta formation dans ton dossier d’admission.',
        'crous' => 'Les pièces à fournir sont précisées dans ton dossier de réservation.',
        'cvec' => 'Conserve ton attestation CVEC pour ton inscription.',
        'mobilite-parcoursup' => 'Consulte la liste des pièces dans ta demande sur MesServices étudiant.',
        'ladom' => 'Consulte les justificatifs indiqués dans ton dossier LADOM.',
        'mobilite-dpsu' => 'Vérifie la liste des pièces demandées dans ton dossier APRES-BAC.',
        'bagages' => 'Retrouve les documents à emporter dans la fiche « Préparer mes bagages ».',
        'sante' => 'Vérifie les pièces demandées auprès de ta caisse.',
    ];

    public const DOCUMENTS = [
        'identite' => 'Carte d’identité ou passeport en cours de validité, selon le trajet',
        'sejour' => 'Titre de séjour et autorisation de voyage, si ta situation les exige',
        'vitale' => 'Carte Vitale, si tu en as une',
        'droits' => 'Attestation de droits à l’Assurance Maladie ou à la CSSM',
        'bac' => 'Relevé de notes du bac avec ton numéro INE',
        'admission' => 'Attestation d’admission, puis certificat de scolarité dès sa délivrance',
        'rib' => 'RIB à ton nom pour le versement des aides',
        'fiscal' => 'Avis fiscal du foyer demandé pour le DSE',
        'bourse' => 'Notifications de bourse et réponses de LADOM ou du Département, dès réception',
        'logement' => 'Bail ou attestation d’hébergement et adresse de ton premier logement',
        'billet' => 'Billet de transport et détails de la réservation',
    ];

    public function steps(): array
    {
        $rows = json_decode(file_get_contents(resource_path('demarches.json')), true, flags: JSON_THROW_ON_ERROR);
        $fields = ['id', 'stage', 'category', 'title', 'description', 'link_label', 'link_url', 'summary'];

        return array_map(static fn (array $row) => array_combine($fields, $row) + [
            'proofs' => self::PROOFS[$row[0]] ?? [],
            'proof_note' => self::PROOF_NOTES[$row[0]] ?? '',
        ], $rows);
    }

    public function contains(string $kind, string $item): bool
    {
        return match ($kind) {
            'step' => in_array($item, array_column($this->steps(), 'id'), true),
            'document' => array_key_exists($item, self::DOCUMENTS),
            default => false,
        };
    }
}

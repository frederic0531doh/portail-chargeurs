<?php

namespace Database\Seeders;

use App\Enums\BscDocumentKind;
use App\Enums\DocumentKind;
use App\Models\Service;
use Illuminate\Database\Seeder;

/**
 * Les 12 services de l'OIC, avec les textes de la maquette. Ce qui n'est pas fourni est entre crochets.
 * Une fiche existante, éventuellement modifiée dans l'administration, n'est jamais réécrite.
 */
class CatalogSeeder extends Seeder
{
    private const MISSING = '[à fournir]';

    public function run(): void
    {
        foreach (self::services() as $position => [$slug, $code, $category, $icon, $title, $summary, $access, $account]) {
            $service = Service::query()->withTrashed()->firstOrCreate(['slug' => $slug], [
                'code' => $code,
                'category' => $category,
                'icon' => $icon,
                'title_fr' => $title,
                'summary_fr' => $summary,
                'access_note_fr' => $access,
                'requires_account' => $account,
                'body_fr' => '[Présentation détaillée à fournir par l’OIC]',
                'audience_fr' => '[Public concerné à fournir par l’OIC]',
                'fee_note' => self::MISSING,
                'delay_note' => self::MISSING,
                'position' => $position + 1,
                'is_published' => true,
            ]);

            if (! $service->wasRecentlyCreated) {
                continue;
            }

            if ($slug === 'bsc') {
                $this->bsc($service);

                continue;
            }

            $service->steps()->create(['position' => 1, 'title_fr' => '[Étapes à fournir par l’OIC]', 'requires_account' => $account]);
            $service->requirements()->create(['label_fr' => '[Pièces à fournir : liste à préciser par l’OIC]']);
        }
    }

    /** @return list<array{string, string, string, string, string, string, string, bool}> */
    private static function services(): array
    {
        return [
            ['bsc', 'BSC', 'online', 'bsc', 'BSC en ligne — Bordereau de Suivi de Cargaison', 'Traçabilité des marchandises à l’import et à l’export, obtenue en ligne 24 h/24, arrimée au GUCE.', 'Demande : compte requis', true],
            ['dut', 'DUT', 'online', 'dut', 'DUT en ligne — Document Unique des Transports', 'Remplace la lettre de voiture et la feuille de route : édition et suivi du transport routier de marchandises.', 'Édition : compte requis', true],
            ['fret', 'FRET', 'online', 'fret', 'Bourse de Fret électronique', 'Mise en relation des chargeurs et des transporteurs routiers : offres de fret et capacités disponibles.', 'Publication : compte requis', true],
            ['geolocalisation', 'GEO', 'online', 'geo', 'Géolocalisation des convois', 'Suivi en temps réel des camions de transport de marchandises sur le territoire ivoirien.', 'Suivi : compte requis', true],
            ['parcs', 'PARC', 'field', 'parc', 'Parcs de stationnement des camions', 'Zones portuaires d’Abidjan et de San Pedro : formalités avant le départ, repos des équipages, gardiennage.', 'Réservation : compte requis', true],
            ['entrepot-sous-douane', 'ERD', 'field', 'erd', 'Entrepôt réel sous douane', 'Dédouanement fractionné, stockage de longue durée et tarifs préférentiels pour les importateurs.', 'Réservation : compte requis', true],
            ['transit', 'TRANSIT', 'field', 'transit', 'Transit', 'Transfert et mise en entrepôt sécurisés des marchandises à l’import, sous le régime IM 7 (ex D11).', 'Demande : compte requis', true],
            ['escorte', 'ESC', 'field', 'esc', 'Escorte', 'Suivi physique des véhicules, du départ à l’arrivée, avec les forces de défense et de sécurité.', 'Demande : compte requis', true],
            ['sysanev', 'SYSANEV', 'online', 'sysanev', 'SYSANEV', 'Prévoir, évaluer et simuler le coût total de vos opérations d’importation.', 'Simulation : compte requis', true],
            ['carte-chargeur', 'CARTE', 'support', 'carte', 'Carte du chargeur', 'Identifie le chargeur auprès de l’OIC et facilite l’accès à l’ensemble de ses services.', 'Adhésion : compte requis', true],
            ['seminaires', 'FORM', 'support', 'form', 'Séminaires de formation', 'Sessions de renforcement des capacités des chargeurs et des acteurs de la chaîne logistique.', 'Calendrier en libre accès', false],
            ['observatoire', 'OTL', 'support', 'otl', 'Observatoire des Transports et de la Logistique', 'Indicateurs, études et bulletins sur les coûts et les délais du transport.', 'Publications en libre accès', false],
        ];
    }

    /** Seule fiche détaillée dans la maquette (Invite-Service.dc.html). */
    private function bsc(Service $service): void
    {
        $service->update([
            'body_fr' => 'Le BSC accompagne chaque cargaison maritime à destination ou en provenance de la Côte d’Ivoire. Il permet aux autorités de connaître à l’avance les marchandises attendues et d’accélérer leur dédouanement.',
            'audience_fr' => 'Importateurs, exportateurs, transitaires et commissionnaires en douane [autres profils à confirmer]',
        ]);

        foreach ([
            ['Créer votre compte chargeur', 'Une seule fois : votre structure est vérifiée par l’OIC.', false],
            ['Saisir la demande', 'Expédition, navire, ports de chargement et de déchargement, marchandises.', true],
            ['Joindre les pièces', 'Téléversez les documents demandés au format PDF.', true],
            ['Payer en ligne', '[Moyens de paiement à préciser]', true],
            ['Recevoir votre BSC', 'Le BSC validé est disponible dans votre espace et transmis au GUCE.', true],
        ] as $i => [$title, $text, $account]) {
            $service->steps()->create(['position' => $i + 1, 'title_fr' => $title, 'text_fr' => $text, 'requires_account' => $account]);
        }

        foreach ([
            ['Connaissement (Bill of Lading)', BscDocumentKind::BillOfLading],
            ['Facture commerciale', BscDocumentKind::CommercialInvoice],
            ['[Autres pièces à confirmer par l’OIC]', null],
        ] as [$label, $kind]) {
            $service->requirements()->create(['label_fr' => $label, 'document_kind' => $kind?->value]);
        }

        foreach ([
            ['Puis-je faire ma demande sans compte ?', 'Non. Les informations sont en libre accès, mais la demande, le paiement et le suivi du BSC se font depuis votre espace chargeur.'],
            ['Comment suivre l’état de ma demande ?', 'Depuis votre tableau de bord, rubrique « BSC et DUT » : chaque demande affiche son statut (brouillon, en traitement, validée) et vous êtes notifié à chaque étape.'],
            ['Quel est le coût du BSC ?', '[Tarif à préciser par l’OIC]'],
            ['Que faire en cas d’erreur sur un BSC validé ?', '[Procédure de rectification à préciser par l’OIC]'],
        ] as $i => [$question, $answer]) {
            $service->faqs()->create(['question_fr' => $question, 'answer_fr' => $answer, 'position' => $i + 1, 'is_published' => true]);
        }

        $service->documents()->createMany([
            ['title_fr' => 'Procédure d’obtention du BSC en ligne', 'kind' => DocumentKind::Procedure, 'is_published' => true],
            ['title_fr' => 'Guide de l’utilisateur [à fournir]', 'kind' => DocumentKind::Guide, 'is_published' => true],
        ]);
    }
}

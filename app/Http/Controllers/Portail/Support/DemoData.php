<?php

namespace App\Http\Controllers\Portail\Support;

/**
 * Données d'exemple reprises telles quelles de la maquette.
 *
 * TODO portail-api : à remplacer par les modèles, enums et actions du domaine, puis à retirer.
 * Les clés reprennent les colonnes de docs/portail/domaine.md pour faciliter le remplacement.
 */
final class DemoData
{
    /** @return list<array<string, mixed>> */
    public static function services(): array
    {
        // TODO portail-api : Service::query()->where('is_published', true)->orderBy('position')
        $rows = [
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

        $keys = ['slug', 'code', 'category', 'icon', 'title_fr', 'summary_fr', 'access_note_fr', 'requires_account'];

        return array_map(fn (array $row) => array_combine($keys, $row), $rows);
    }

    /** @return array<string, mixed>|null */
    public static function service(string $slug): ?array
    {
        return collect(self::services())->firstWhere('slug', $slug);
    }

    /** @return list<array<string, mixed>> */
    public static function notices(): array
    {
        // TODO portail-api : Notice publiées et en cours de validité
        return [
            ['label' => 'Information', 'color' => 'info', 'text' => '[Annonce à publier par l’OIC — ex. nouvelle fonctionnalité du portail]', 'date' => '[Date]'],
            ['label' => 'Maintenance', 'color' => 'wait', 'text' => '[Avis de maintenance d’une plateforme, à renseigner]', 'date' => '[Date]'],
            ['label' => 'Formation', 'color' => 'ok', 'text' => '[Prochaine session de séminaire, à renseigner]', 'date' => '[Date]'],
        ];
    }

    /**
     * Compteurs du menu latéral et de la barre supérieure.
     *
     * @return array<string, int>
     */
    public static function counters(): array
    {
        // TODO portail-api : dossiers en cours de la structure de l'utilisateur
        return ['bsc' => 3, 'geo' => 2, 'esc' => 1, 'notifications' => 4];
    }

    /** @return array{legal_name: string, profile: string} */
    public static function organization(): array
    {
        // TODO portail-api : structure courante de l'utilisateur connecté
        return ['legal_name' => 'Société Démo SA', 'profile' => 'Importateur'];
    }

    /** @return list<array<string, string>> */
    public static function kpis(): array
    {
        // TODO portail-api : compteurs du tableau de bord
        return [
            ['label' => 'BSC en traitement', 'value' => '3', 'note' => 'Dont 1 en attente de pièce', 'route' => 'app.bsc.index'],
            ['label' => 'DUT émis ce mois-ci', 'value' => '12', 'note' => '4 voyages en cours', 'route' => 'app.dut.index'],
            ['label' => 'Convois en route', 'value' => '2', 'note' => '9 camions suivis', 'route' => 'app.convoys.index'],
            ['label' => 'Demandes de terrain', 'value' => '1', 'note' => 'Escorte à confirmer', 'route' => 'app.field.index'],
        ];
    }

    /** @return list<array<string, string>> */
    public static function recentFiles(): array
    {
        // TODO portail-api : derniers dossiers de la structure, tous services confondus
        return [
            ['reference' => 'BSC-2026-04812', 'code' => 'BSC', 'subject' => 'Conteneurs 2 × 40’ · Anvers → Abidjan', 'date' => '16 déc. 2026', 'label' => 'Pièce manquante', 'color' => 'wait'],
            ['reference' => 'BSC-2026-04790', 'code' => 'BSC', 'subject' => 'Vrac riz · Bangkok → San Pedro', 'date' => '14 déc. 2026', 'label' => 'En traitement', 'color' => 'info'],
            ['reference' => 'DUT-2026-11873', 'code' => 'DUT', 'subject' => 'Abidjan → Ouagadougou · 3 camions', 'date' => '13 déc. 2026', 'label' => 'Émis', 'color' => 'ok'],
            ['reference' => 'ESC-2026-00341', 'code' => 'ESC', 'subject' => 'Escorte convoi CV-0412 · Abidjan → Bouaké', 'date' => '12 déc. 2026', 'label' => 'À confirmer', 'color' => 'wait'],
            ['reference' => 'FRET-2026-00977', 'code' => 'FRET', 'subject' => 'Offre : 28 t ciment · San Pedro → Man', 'date' => '10 déc. 2026', 'label' => '3 propositions', 'color' => 'ok'],
        ];
    }

    /**
     * BSC et DUT. Les UUID sont factices : l'URL n'expose jamais l'identifiant interne.
     *
     * @return list<array<string, string>>
     */
    public static function documents(): array
    {
        // TODO portail-api : BscRequest et DutDocument de la structure (policy view)
        return [
            ['uuid' => '00000000-0000-4000-8000-000000004821', 'reference' => 'BSC-2026-04821', 'code' => 'BSC', 'route' => 'Anvers → Abidjan', 'date' => '18 déc. 2026', 'label' => 'Brouillon', 'color' => 'draft'],
            ['uuid' => '00000000-0000-4000-8000-000000004812', 'reference' => 'BSC-2026-04812', 'code' => 'BSC', 'route' => 'Anvers → Abidjan', 'date' => '16 déc. 2026', 'label' => 'Pièce manquante', 'color' => 'wait'],
            ['uuid' => '00000000-0000-4000-8000-000000004790', 'reference' => 'BSC-2026-04790', 'code' => 'BSC', 'route' => 'Bangkok → San Pedro', 'date' => '14 déc. 2026', 'label' => 'En traitement', 'color' => 'info'],
            ['uuid' => '00000000-0000-4000-8000-000000011873', 'reference' => 'DUT-2026-11873', 'code' => 'DUT', 'route' => 'Abidjan → Ouagadougou', 'date' => '13 déc. 2026', 'label' => 'Émis', 'color' => 'ok'],
            ['uuid' => '00000000-0000-4000-8000-000000004655', 'reference' => 'BSC-2026-04655', 'code' => 'BSC', 'route' => 'Shanghai → Abidjan', 'date' => '2 déc. 2026', 'label' => 'Validé', 'color' => 'ok'],
        ];
    }

    /** @return array<string, string>|null */
    public static function document(string $code, string $uuid): ?array
    {
        return collect(self::documents())->where('code', $code)->firstWhere('uuid', $uuid);
    }

    /** @return list<array<string, mixed>> */
    public static function convoys(): array
    {
        // TODO portail-api : Convoy de la structure, dernières positions et événements
        return [
            ['uuid' => '00000000-0000-4000-8000-000000000412', 'reference' => 'CV-0412', 'route' => 'Abidjan → Bouaké', 'trucks' => 5, 'label' => 'En route', 'color' => 'info', 'progress' => 62, 'eta' => 'Aujourd’hui, 17 h 40'],
            ['uuid' => '00000000-0000-4000-8000-000000000415', 'reference' => 'CV-0415', 'route' => 'San Pedro → Daloa', 'trucks' => 4, 'label' => 'Arrêt', 'color' => 'wait', 'progress' => 28, 'eta' => 'Demain, 9 h'],
            ['uuid' => '00000000-0000-4000-8000-000000000398', 'reference' => 'CV-0398', 'route' => 'Bouaké → Korhogo', 'trucks' => 3, 'label' => 'Arrivé', 'color' => 'ok', 'progress' => 100, 'eta' => 'Arrivé hier, 19 h 05'],
        ];
    }

    /** @return array<string, mixed>|null */
    public static function convoy(string $uuid): ?array
    {
        return collect(self::convoys())->firstWhere('uuid', $uuid);
    }

    /** @return list<array<string, string>> */
    public static function freight(string $tab): array
    {
        // TODO portail-api : FreightOffer, FreightCapacity et publications de la structure
        $rows = [
            'offres' => [
                ['Abidjan → Bouaké', '2 conteneurs 40’', '52 t', 'Départ 21 déc.', '4 propositions', 'info'],
                ['San Pedro → Man', 'Ciment en sacs', '28 t', 'Départ 22 déc.', '1 proposition', 'info'],
                ['Abidjan → Ouagadougou', 'Produits manufacturés', '30 t', 'Départ 23 déc.', 'Nouveau', 'ok'],
                ['Abidjan → Bamako', 'Conteneur 20’', '24 t', 'Départ 27 déc.', 'Aucune proposition', 'draft'],
                ['San Pedro → Abidjan', 'Cacao en sacs', '35 t', 'Départ 20 déc.', 'Clôture ce soir', 'wait'],
            ],
            'camions' => [
                ['Bouaké → Abidjan', 'Porte-conteneur', '40 t', 'Dispo 20 déc.', 'Disponible', 'ok'],
                ['Abidjan → Korhogo', 'Plateau', '3 × 30 t', 'Dispo 21 déc.', 'Disponible', 'ok'],
                ['San Pedro → Daloa', 'Benne', '25 t', 'Dispo 22 déc.', 'Disponible', 'ok'],
            ],
            'publications' => [
                ['San Pedro → Man', 'Ciment en sacs', '28 t', 'Départ 22 déc.', '3 propositions', 'info'],
                ['Abidjan → Bouaké', 'Conteneur 40’', '26 t', 'Livré 9 déc.', 'Attribuée', 'ok'],
            ],
        ];

        return array_map(
            fn (array $row) => array_combine(['route', 'goods', 'weight', 'date', 'label', 'color'], $row),
            $rows[$tab],
        );
    }

    /** @return list<array<string, string>> */
    public static function fieldRequests(): array
    {
        // TODO portail-api : FieldRequest de la structure
        return [
            ['reference' => 'ESC-2026-00341', 'code' => 'ESC', 'subject' => 'Convoi CV-0412 · 5 camions · Abidjan → Bouaké', 'date' => '19 déc. 2026, 6 h', 'label' => 'À confirmer', 'color' => 'wait'],
            ['reference' => 'PARC-2026-02210', 'code' => 'PARC', 'subject' => '4 camions · parc de la zone portuaire de San Pedro', 'date' => '18 déc. 2026', 'label' => 'Confirmée', 'color' => 'ok'],
            ['reference' => 'ERD-2026-00188', 'code' => 'ERD', 'subject' => 'Pièces détachées · 2 conteneurs · 90 jours', 'date' => '8 janv. 2027', 'label' => 'En étude', 'color' => 'info'],
            ['reference' => 'TRS-2026-00412', 'code' => 'TRANSIT', 'subject' => 'Transfert IM 7 vers l’entrepôt réel sous douane', 'date' => '9 janv. 2027', 'label' => 'Brouillon', 'color' => 'draft'],
        ];
    }

    /** @return list<array<string, string>> */
    public static function seminars(): array
    {
        // TODO portail-api : SeminarSession publiées à venir
        return [
            ['title' => '[Intitulé du séminaire — procédures d’importation]', 'date' => '[Date]', 'city' => 'Abidjan'],
            ['title' => '[Intitulé de l’atelier — documents de transport]', 'date' => '[Date]', 'city' => 'San Pedro'],
            ['title' => '[Intitulé du colloque — logistique et compétitivité]', 'date' => '[Date]', 'city' => 'Bouaké'],
        ];
    }
}

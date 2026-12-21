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
    /** @return array{legal_name: string, profile: string} */
    public static function organization(): array
    {
        // TODO portail-api : structure courante de l'utilisateur connecté
        return ['legal_name' => 'Société Démo SA', 'profile' => 'Importateur'];
    }

    /** @return list<array<string, string>> */
    public static function recentFiles(): array
    {
        // Démonstration des composants seulement : le tableau de bord lit les vrais dossiers (ShipperFiles)
        return [
            ['reference' => 'BSC-2026-04812', 'code' => 'BSC', 'subject' => 'Conteneurs 2 × 40’ · Anvers → Abidjan', 'date' => '16 déc. 2026', 'label' => 'À compléter', 'color' => 'wait'],
            ['reference' => 'BSC-2026-04790', 'code' => 'BSC', 'subject' => 'Vrac riz · Bangkok → San Pedro', 'date' => '14 déc. 2026', 'label' => 'En traitement', 'color' => 'info'],
            ['reference' => 'ESC-2026-00341', 'code' => 'ESC', 'subject' => 'Escorte convoi CV-0412 · Abidjan → Bouaké', 'date' => '12 déc. 2026', 'label' => 'À confirmer', 'color' => 'wait'],
            ['reference' => 'FRET-2026-00977', 'code' => 'FRET', 'subject' => 'Offre : 28 t ciment · San Pedro → Man', 'date' => '10 déc. 2026', 'label' => '3 propositions', 'color' => 'ok'],
        ];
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

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Carte du chargeur : motif du refus d'une première demande, ou de la clôture d'un renouvellement, communiqué au
 * chargeur (docs/portail/domaine.md, « Règles de la carte du chargeur »). Colonne ajoutée seulement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipper_cards', function (Blueprint $table) {
            $table->string('refusal_reason', 500)->nullable()->after('suspension_reason');
        });
    }

    public function down(): void
    {
        Schema::table('shipper_cards', function (Blueprint $table) {
            $table->dropColumn('refusal_reason');
        });
    }
};

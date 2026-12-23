<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Carte du chargeur (docs/portail/domaine.md, « Règles de la carte du chargeur »). Colonnes ajoutées seulement. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipper_cards', function (Blueprint $table) {
            $table->timestamp('requested_at')->nullable(); // demande ou renouvellement en cours
            $table->unsignedTinyInteger('reminder_days')->nullable(); // dernier rappel envoyé : 60, 30 ou 7
            $table->string('suspension_reason', 500)->nullable();
            $table->index('requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('shipper_cards', function (Blueprint $table) {
            $table->dropIndex(['requested_at']);
            $table->dropColumn(['requested_at', 'reminder_days', 'suspension_reason']);
        });
    }
};

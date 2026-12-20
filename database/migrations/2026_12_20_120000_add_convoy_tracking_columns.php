<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suivi des convois (docs/portail/domaine.md, « Règles des convois »). Colonnes ajoutées, sans clé étrangère : SQLite
 * reconstruirait sinon les tables ; les identifiants sont contrôlés par les actions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('convoys', function (Blueprint $table) {
            $table->unsignedBigInteger('destination_checkpoint_id')->nullable()->index(); // checkpoints : zone de destination
        });

        Schema::table('convoy_vehicles', function (Blueprint $table) {
            $table->timestamp('last_position_at')->nullable(); // dernier point traité
            $table->timestamp('resting_since')->nullable(); // début de l'arrêt en cours
            $table->timestamp('long_stop_at')->nullable(); // alerte de l'arrêt en cours
            $table->timestamp('arrived_at')->nullable(); // entrée dans la zone de destination
            $table->index('vehicle_id');
        });

        Schema::table('convoy_events', function (Blueprint $table) {
            $table->timestamp('acknowledged_at')->nullable();
            $table->unsignedBigInteger('acknowledged_by')->nullable(); // users : agent de l'OIC
            $table->index(['type', 'acknowledged_at']);
        });
    }

    public function down(): void
    {
        Schema::table('convoy_events', function (Blueprint $table) {
            $table->dropIndex(['type', 'acknowledged_at']);
            $table->dropColumn(['acknowledged_at', 'acknowledged_by']);
        });

        Schema::table('convoy_vehicles', function (Blueprint $table) {
            $table->dropIndex(['vehicle_id']);
            $table->dropColumn(['last_position_at', 'resting_since', 'long_stop_at', 'arrived_at']);
        });

        Schema::table('convoys', function (Blueprint $table) {
            $table->dropIndex(['destination_checkpoint_id']);
            $table->dropColumn('destination_checkpoint_id');
        });
    }
};

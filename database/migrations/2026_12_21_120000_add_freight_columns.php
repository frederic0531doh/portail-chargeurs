<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bourse de Fret (docs/portail/domaine.md, « Règles de la Bourse de Fret »). Colonnes ajoutées, sans clé étrangère :
 * SQLite reconstruirait sinon les tables ; les identifiants sont contrôlés par les actions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('freight_offers', function (Blueprint $table) {
            $table->unsignedBigInteger('created_by')->nullable()->index(); // users
            $table->timestamp('published_at')->nullable();
            $table->text('cancellation_reason')->nullable(); // motif d'un retrait par l'OIC, lu par le chargeur
        });

        Schema::table('freight_proposals', function (Blueprint $table) {
            $table->unsignedBigInteger('created_by')->nullable(); // users
            $table->index(['organization_id', 'status']);
        });

        Schema::table('freight_capacities', function (Blueprint $table) {
            $table->unsignedBigInteger('created_by')->nullable(); // users
            $table->text('cancellation_reason')->nullable();
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('freight_capacities', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'status']);
            $table->dropColumn(['created_by', 'cancellation_reason']);
        });

        Schema::table('freight_proposals', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'status']);
            $table->dropColumn('created_by');
        });

        Schema::table('freight_offers', function (Blueprint $table) {
            $table->dropIndex(['created_by']);
            $table->dropColumn(['created_by', 'published_at', 'cancellation_reason']);
        });
    }
};

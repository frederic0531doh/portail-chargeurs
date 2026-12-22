<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Avis et informations (docs/portail/domaine.md, « Règles des avis et informations ») : date de première publication
 * et ciblage de l'envoi push. Sans clé étrangère, comme les autres colonnes ajoutées : l'action contrôle la structure.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            $table->timestamp('published_at')->nullable(); // première publication, inchangée ensuite
            $table->string('push_target', 20)->nullable(); // NoticePushTarget
            $table->string('push_target_profile', 20)->nullable(); // ShipperProfile
            $table->unsignedBigInteger('push_target_organization_id')->nullable()->index(); // organizations
            $table->unsignedInteger('push_recipients')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            $table->dropIndex(['push_target_organization_id']);
            $table->dropColumn(['published_at', 'push_target', 'push_target_profile', 'push_target_organization_id', 'push_recipients']);
        });
    }
};

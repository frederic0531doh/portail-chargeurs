<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historique des envois ciblés de l'OIC (`/admin/notifications`) : expéditeur, cible, canaux, nombre de destinataires.
 * Aucune adresse n'est conservée (docs/portail/domaine.md, « Envois ciblés de l'OIC »).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_broadcasts', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title_fr', 120);
            $table->string('title_en', 120)->nullable();
            $table->text('body_fr');
            $table->text('body_en')->nullable();
            $table->json('channels'); // BroadcastChannel
            $table->string('target', 20); // NoticePushTarget
            $table->string('target_profile', 30)->nullable(); // ShipperProfile
            $table->foreignId('target_organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->unsignedInteger('recipients');
            $table->unsignedInteger('devices')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_broadcasts');
    }
};

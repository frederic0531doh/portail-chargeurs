<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Séminaires et Observatoire (docs/portail/domaine.md, « Règles des séminaires », « Règles de l'Observatoire »).
 * Colonnes ajoutées seulement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seminar_sessions', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable(); // communiqué aux inscrits
        });

        Schema::table('seminar_registrations', function (Blueprint $table) {
            $table->string('reference', 30)->nullable()->unique(); // FORM-AAAA-NNNNN
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // inscrit par
            $table->unsignedBigInteger('amount_xof')->nullable(); // tarif au moment de l'inscription ; null : rien à payer
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('attended_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->timestamp('reminded_at')->nullable(); // rappel de la veille envoyé
            $table->index(['seminar_session_id', 'participant_email']);
            $table->index(['organization_id', 'created_at']);
        });

        Schema::table('observatory_publications', function (Blueprint $table) {
            $table->boolean('is_published')->default(false);
            $table->string('original_name')->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->index(['is_published', 'is_public', 'published_at']);
        });

        // Une publication déjà datée était considérée comme publiée : elle le reste.
        DB::table('observatory_publications')->whereNotNull('published_at')->update(['is_published' => true]);

        Schema::table('indicators', function (Blueprint $table) {
            $table->uuid()->nullable()->after('id');
        });

        DB::table('indicators')->whereNull('uuid')->orderBy('id')->lazyById()
            ->each(fn ($row) => DB::table('indicators')->where('id', $row->id)->update(['uuid' => (string) Str::uuid7()]));

        Schema::table('indicators', function (Blueprint $table) {
            $table->unique('uuid');
        });
    }

    public function down(): void
    {
        Schema::table('indicators', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn('uuid');
        });

        Schema::table('observatory_publications', function (Blueprint $table) {
            $table->dropIndex(['is_published', 'is_public', 'published_at']);
            $table->dropColumn(['is_published', 'original_name', 'mime_type', 'size']);
        });

        Schema::table('seminar_registrations', function (Blueprint $table) {
            $table->dropIndex(['seminar_session_id', 'participant_email']);
            $table->dropIndex(['organization_id', 'created_at']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropUnique(['reference']);
            $table->dropColumn(['reference', 'amount_xof', 'confirmed_at', 'attended_at', 'cancelled_at', 'cancellation_reason', 'reminded_at']);
        });

        Schema::table('seminar_sessions', function (Blueprint $table) {
            $table->dropColumn(['cancelled_at', 'cancellation_reason']);
        });
    }
};

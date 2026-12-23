<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Documents à télécharger (docs/portail/domaine.md, « Règles des documents ») : disque, nom d'origine assaini et type
 * réel du fichier. Les fichiers déjà déposés restent sur le disque « public », sans déplacement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('disk', 20)->nullable(); // private ; public : fichier antérieur ; null : sans fichier
            $table->string('original_name')->nullable();
            $table->string('mime_type', 100)->nullable();
        });

        DB::table('documents')->whereNotNull('path')->update(['disk' => 'public']);
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn(['disk', 'original_name', 'mime_type']);
        });
    }
};

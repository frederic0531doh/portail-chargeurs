<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Fiches services (docs/portail/domaine.md, « Règles des fiches services ») : identifiant public des étapes, des pièces
 * à fournir et des questions, pour les formulaires et les adresses de l'administration. Rempli pour les lignes existantes.
 */
return new class extends Migration
{
    private const TABLES = ['service_steps', 'service_requirements', 'faqs'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->uuid()->nullable()->unique();
            });

            DB::table($name)->whereNull('uuid')->orderBy('id')->each(
                fn (object $row) => DB::table($name)->where('id', $row->id)->update(['uuid' => (string) Str::uuid7()]),
            );
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropUnique(['uuid']);
                $table->dropColumn('uuid');
            });
        }
    }
};

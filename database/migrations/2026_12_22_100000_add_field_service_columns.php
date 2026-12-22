<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Services de terrain (docs/portail/domaine.md, « Règles des services de terrain »). Colonnes ajoutées, sans clé
 * étrangère : SQLite reconstruirait sinon les tables ; les identifiants sont contrôlés par les actions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_requests', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable(); // premier envoi, ancienneté
        });

        Schema::table('parking_stays', function (Blueprint $table) {
            $table->uuid()->nullable()->unique();
            $table->unsignedBigInteger('checked_out_by')->nullable(); // users
        });

        Schema::table('warehouse_lots', function (Blueprint $table) {
            $table->uuid()->nullable()->unique();
        });

        foreach (['parking_stays', 'warehouse_lots'] as $table) {
            DB::table($table)->whereNull('uuid')->orderBy('id')->each(
                fn (object $row) => DB::table($table)->where('id', $row->id)->update(['uuid' => (string) Str::uuid7()]),
            );
        }
    }

    public function down(): void
    {
        Schema::table('warehouse_lots', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn('uuid');
        });

        Schema::table('parking_stays', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn(['uuid', 'checked_out_by']);
        });

        Schema::table('field_requests', function (Blueprint $table) {
            $table->dropColumn('submitted_at');
        });
    }
};

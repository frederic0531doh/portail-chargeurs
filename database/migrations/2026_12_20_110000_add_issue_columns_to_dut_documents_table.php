<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Émission d'un DUT et motif d'une annulation par l'OIC (docs/portail/domaine.md, « Règles du DUT »). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dut_documents', function (Blueprint $table) {
            $table->timestamp('issued_at')->nullable();
            $table->text('cancellation_reason')->nullable(); // lu par le chargeur
        });
    }

    public function down(): void
    {
        Schema::table('dut_documents', function (Blueprint $table) {
            $table->dropColumn(['issued_at', 'cancellation_reason']);
        });
    }
};

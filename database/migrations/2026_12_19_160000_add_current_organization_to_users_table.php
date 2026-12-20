<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Structure active choisie. Sans clé étrangère : User::currentOrganization() ignore toute structure dont la personne
 * n'est pas membre, et la contrainte obligerait SQLite à reconstruire `users`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->unsignedBigInteger('current_organization_id')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('current_organization_id'));
    }
};

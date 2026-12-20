<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Liens d'activation des agents, séparés de `password_reset_tokens` : leur durée est plus longue. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_activation_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_activation_tokens');
    }
};

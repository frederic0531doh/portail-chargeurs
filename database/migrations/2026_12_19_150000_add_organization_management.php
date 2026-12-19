<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Module Profil et structure : contrôle des pièces et invitations de membres. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_documents', function (Blueprint $table) {
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->softDeletes();
        });

        Schema::create('organization_invitations', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('role', 20); // OrganizationRole
            $table->string('token_hash', 64)->nullable()->unique(); // null : invitation close
            $table->string('locale', 2)->default('fr');
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_invitations');

        Schema::table('organization_documents', function (Blueprint $table) {
            $table->dropColumn(['mime_type', 'size', 'reviewed_at', 'deleted_at']);
        });
    }
};

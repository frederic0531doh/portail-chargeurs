<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Assistance et remboursement (docs/portail/domaine.md, « Règles de l'assistance » et « Règles des paiements »).
 * Colonnes ajoutées seulement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->string('locale', 5)->nullable()->after('phone');
            $table->timestamp('resolved_at')->nullable()->after('assigned_to');
            $table->timestamp('closed_at')->nullable()->after('resolved_at');
            $table->string('attachment_path')->nullable()->after('body');
            $table->string('attachment_name')->nullable()->after('attachment_path');
            $table->string('attachment_mime', 100)->nullable()->after('attachment_name');
            $table->unsignedBigInteger('attachment_size')->nullable()->after('attachment_mime');
            $table->index(['status', 'resolved_at']);
            $table->index(['status', 'updated_at']);
        });

        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->uuid()->nullable()->unique()->after('id');
            $table->boolean('from_requester')->default(false)->after('is_internal');
            $table->string('attachment_path')->nullable()->after('body');
            $table->string('attachment_name')->nullable()->after('attachment_path');
            $table->string('attachment_mime', 100)->nullable()->after('attachment_name');
            $table->unsignedBigInteger('attachment_size')->nullable()->after('attachment_mime');
            $table->index(['ticket_id', 'is_internal']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->timestamp('refunded_at')->nullable()->after('paid_at');
            $table->foreignId('refunded_by')->nullable()->after('refunded_at')->constrained('users')->nullOnDelete();
            $table->string('refund_reason', 500)->nullable()->after('refunded_by');
            $table->string('refund_reference', 100)->nullable()->after('refund_reason');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
            $table->dropConstrainedForeignId('refunded_by');
            $table->dropColumn(['refunded_at', 'refund_reason', 'refund_reference']);
        });

        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->dropIndex(['ticket_id', 'is_internal']);
            $table->dropUnique(['uuid']);
            $table->dropColumn(['uuid', 'from_requester', 'attachment_path', 'attachment_name', 'attachment_mime', 'attachment_size']);
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex(['status', 'resolved_at']);
            $table->dropIndex(['status', 'updated_at']);
            $table->dropColumn(['locale', 'resolved_at', 'closed_at', 'attachment_path', 'attachment_name', 'attachment_mime', 'attachment_size']);
        });
    }
};

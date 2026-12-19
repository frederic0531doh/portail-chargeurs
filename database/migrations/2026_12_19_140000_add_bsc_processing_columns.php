<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Module BSC : instruction, décision de frais, contrôle des pièces, GUCE et paiements communs. */
return new class extends Migration
{
    /** Exigences connues de la fiche BSC (CatalogSeeder) => type de pièce. */
    private const KNOWN_REQUIREMENTS = [
        'Connaissement (Bill of Lading)' => 'bill_of_lading',
        'Facture commerciale' => 'commercial_invoice',
    ];

    public function up(): void
    {
        Schema::table('bsc_requests', function (Blueprint $table) {
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('fee_decision', 10)->nullable(); // BscFeeDecision ; null : pas encore décidé
            $table->timestamp('fee_decided_at')->nullable();
            $table->foreignId('fee_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('complement_reason')->nullable();
            $table->string('guce_status', 10)->nullable(); // GuceStatus ; null : rien à transmettre
            $table->timestamp('guce_sent_at')->nullable();
            $table->index(['assigned_to', 'status']);
        });

        Schema::table('bsc_documents', function (Blueprint $table) {
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->softDeletes();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('checkout_url')->nullable();
            $table->string('paid_key', 100)->nullable()->unique(); // un seul paiement confirmé par dossier
        });

        Schema::table('service_requirements', function (Blueprint $table) {
            $table->string('document_kind', 30)->nullable();
        });

        $bsc = DB::table('services')->where('slug', 'bsc')->value('id');

        foreach (self::KNOWN_REQUIREMENTS as $label => $kind) {
            DB::table('service_requirements')->where(['service_id' => $bsc, 'label_fr' => $label])->update(['document_kind' => $kind]);
        }
    }

    public function down(): void
    {
        Schema::table('service_requirements', fn (Blueprint $table) => $table->dropColumn('document_kind'));

        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['paid_key']);
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['checkout_url', 'paid_key']);
        });

        Schema::table('bsc_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['mime_type', 'size', 'reviewed_at', 'deleted_at']);
        });

        Schema::table('bsc_requests', function (Blueprint $table) {
            $table->dropForeign(['assigned_to']);
            $table->dropIndex(['assigned_to', 'status']);
            $table->dropConstrainedForeignId('fee_decided_by');
            $table->dropColumn(['assigned_to', 'fee_decision', 'fee_decided_at', 'complement_reason', 'guce_status', 'guce_sent_at']);
        });
    }
};

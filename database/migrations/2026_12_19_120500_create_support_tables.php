<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipper_cards', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('number', 50)->nullable()->unique(); // format [à fournir]
            $table->string('status', 20)->default('pending'); // ShipperCardStatus
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedBigInteger('amount_xof')->nullable();
            $table->string('pdf_path')->nullable();
            $table->string('qr_token', 64)->nullable()->unique();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'expires_at']);
        });

        Schema::create('seminar_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('kind', 20); // SeminarKind
            $table->string('title_fr');
            $table->string('title_en')->nullable();
            $table->text('description_fr')->nullable();
            $table->text('description_en')->nullable();
            $table->string('city');
            $table->string('venue')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->unsignedBigInteger('fee_xof')->nullable(); // null : [à fournir]
            $table->boolean('is_published')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['is_published', 'starts_at']);
        });

        Schema::create('seminar_registrations', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('seminar_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('participant_name');
            $table->string('participant_email');
            $table->string('participant_phone', 30)->nullable();
            $table->string('status', 20)->default('pending'); // SeminarRegistrationStatus
            $table->string('certificate_path')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['seminar_session_id', 'status']);
        });

        Schema::create('observatory_publications', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('kind', 20); // PublicationKind
            $table->string('title_fr');
            $table->string('title_en')->nullable();
            $table->text('summary_fr')->nullable();
            $table->text('summary_en')->nullable();
            $table->string('path')->nullable();
            $table->timestamp('published_at')->nullable()->index();
            $table->boolean('is_public')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('indicators', function (Blueprint $table) {
            $table->id();
            $table->string('mode', 20); // TransportMode
            $table->string('key', 100);
            $table->string('label_fr');
            $table->string('label_en')->nullable();
            $table->string('unit', 30)->nullable();
            $table->string('period', 7); // AAAA-MM
            $table->decimal('value', 18, 4);
            $table->string('source')->nullable();
            $table->timestamps();
            $table->unique(['mode', 'key', 'period']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->morphs('payable');
            $table->unsignedBigInteger('amount_xof');
            $table->string('provider', 50)->nullable(); // prestataire [à fournir]
            $table->string('provider_reference')->nullable();
            $table->string('status', 20)->default('pending'); // PaymentStatus
            $table->timestamp('paid_at')->nullable();
            $table->string('receipt_path')->nullable();
            $table->uuid('idempotency_key')->unique();
            $table->timestamps();
            $table->unique(['provider', 'provider_reference']);
            $table->index(['organization_id', 'status', 'created_at']);
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('reference', 30)->unique();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 30)->nullable();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject');
            $table->text('body');
            $table->string('status', 20)->default('received'); // TicketStatus
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'created_at']);
            $table->index(['organization_id', 'status']);
        });

        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_messages');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('indicators');
        Schema::dropIfExists('observatory_publications');
        Schema::dropIfExists('seminar_registrations');
        Schema::dropIfExists('seminar_sessions');
        Schema::dropIfExists('shipper_cards');
    }
};

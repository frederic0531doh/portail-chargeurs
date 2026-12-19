<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bsc_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->uuid('client_uuid')->nullable();
            $table->string('reference', 30)->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('draft')->index(); // BscStatus
            $table->string('vessel_name')->nullable();
            $table->string('voyage_number', 50)->nullable();
            $table->string('bill_of_lading', 100)->nullable()->index();
            $table->string('port_of_loading', 5)->nullable(); // UN/LOCODE
            $table->string('port_of_discharge', 5)->nullable();
            $table->date('eta')->nullable();
            $table->string('shipper_name')->nullable();
            $table->string('consignee_name')->nullable();
            $table->text('goods_description')->nullable();
            $table->string('hs_code', 20)->nullable();
            $table->string('packaging', 20)->nullable(); // Packaging
            $table->unsignedInteger('containers_count')->nullable();
            $table->json('container_numbers')->nullable();
            $table->decimal('gross_weight_kg', 15, 2)->nullable();
            $table->decimal('fob_value', 15, 2)->nullable();
            $table->string('currency', 3)->nullable();
            $table->unsignedBigInteger('amount_xof')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->string('guce_reference', 100)->nullable();
            $table->string('pdf_path')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['organization_id', 'client_uuid']);
            $table->index(['organization_id', 'status', 'created_at']);
        });

        Schema::create('bsc_documents', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('bsc_request_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30); // BscDocumentKind
            $table->string('path'); // disque « private »
            $table->string('original_name');
            $table->string('status', 20)->default('pending'); // ReviewStatus
            $table->text('comment')->nullable();
            $table->timestamps();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('plate', 20)->index();
            $table->string('type', 20)->nullable(); // TruckType
            $table->string('tracker_id', 100)->nullable()->unique(); // boîtier GPS
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('convoys', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('reference', 30)->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('origin');
            $table->string('destination');
            $table->string('status', 20)->default('planned')->index(); // ConvoyStatus
            $table->boolean('escorted')->default(false);
            $table->unsignedBigInteger('escort_request_id')->nullable()->index(); // field_requests, créée plus loin (référence croisée)
            $table->timestamp('departed_at')->nullable();
            $table->timestamp('eta')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->timestamp('last_position_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['organization_id', 'status', 'created_at']);
        });

        Schema::create('dut_documents', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->uuid('client_uuid')->nullable();
            $table->string('reference', 30)->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('draft')->index(); // DutStatus
            $table->foreignId('bsc_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('carrier_name')->nullable();
            $table->foreignId('carrier_organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->string('tractor_plate', 20)->nullable()->index();
            $table->string('trailer_plate', 20)->nullable()->index();
            $table->string('driver_name')->nullable();
            $table->string('driver_phone', 30)->nullable();
            $table->string('driver_license', 50)->nullable();
            $table->string('origin')->nullable();
            $table->string('destination')->nullable();
            $table->text('goods_description')->nullable();
            $table->decimal('weight_kg', 15, 2)->nullable();
            $table->timestamp('departure_at')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->foreignId('convoy_id')->nullable()->constrained()->nullOnDelete();
            $table->string('pdf_path')->nullable();
            $table->string('qr_token', 64)->nullable()->unique();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['organization_id', 'client_uuid']);
            $table->index(['organization_id', 'status', 'created_at']);
        });

        Schema::create('convoy_vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('convoy_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('dut_document_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['convoy_id', 'vehicle_id']);
        });

        // Table volumineuse : pas de clé étrangère, pour pouvoir la partitionner en production.
        Schema::create('vehicle_positions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vehicle_id');
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->decimal('speed_kmh', 5, 1)->nullable();
            $table->unsignedSmallInteger('heading')->nullable();
            $table->timestamp('recorded_at')->nullable()->index();
            $table->index(['vehicle_id', 'recorded_at']);
        });

        Schema::create('checkpoints', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('name');
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->unsignedInteger('radius_m');
            $table->string('kind', 20); // CheckpointKind
            $table->timestamps();
        });

        Schema::create('convoy_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('convoy_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30)->index(); // ConvoyEventType
            $table->foreignId('checkpoint_id')->nullable()->constrained()->nullOnDelete();
            $table->json('data')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamps();
            $table->index(['convoy_id', 'occurred_at']);
        });

        Schema::create('freight_offers', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->uuid('client_uuid')->nullable();
            $table->string('reference', 30)->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('origin')->nullable();
            $table->string('destination')->nullable();
            $table->string('goods_type')->nullable();
            $table->text('goods_description')->nullable();
            $table->decimal('weight_t', 10, 2)->nullable();
            $table->string('truck_type', 20)->nullable(); // TruckType
            $table->date('pickup_date')->nullable();
            $table->timestamp('closing_at')->nullable();
            $table->unsignedBigInteger('budget_xof')->nullable();
            $table->string('status', 20)->default('draft'); // FreightOfferStatus
            $table->unsignedBigInteger('awarded_proposal_id')->nullable()->index(); // freight_proposals (référence croisée)
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['organization_id', 'client_uuid']);
            $table->index(['organization_id', 'status', 'created_at']);
            $table->index(['status', 'closing_at']);
        });

        Schema::create('freight_capacities', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('origin');
            $table->string('destination')->nullable();
            $table->string('truck_type', 20); // TruckType
            $table->decimal('capacity_t', 10, 2);
            $table->unsignedInteger('trucks_count')->default(1);
            $table->date('available_from');
            $table->date('available_to')->nullable();
            $table->string('status', 20)->default('open'); // FreightCapacityStatus
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'available_from']);
        });

        Schema::create('freight_proposals', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('freight_offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('price_xof');
            $table->unsignedInteger('trucks_count')->default(1);
            $table->text('message')->nullable();
            $table->string('status', 20)->default('pending'); // FreightProposalStatus
            $table->timestamps();
            $table->softDeletes();
            $table->index(['freight_offer_id', 'status']);
        });

        // Cache facultatif : mode d'intégration de SYSANEV à confirmer par l'OIC.
        Schema::create('sysanev_simulations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 100);
            $table->string('title');
            $table->unsignedBigInteger('total_cost_xof')->nullable();
            $table->timestamp('created_at_remote')->nullable();
            $table->string('url')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sysanev_simulations');
        Schema::dropIfExists('freight_proposals');
        Schema::dropIfExists('freight_capacities');
        Schema::dropIfExists('freight_offers');
        Schema::dropIfExists('convoy_events');
        Schema::dropIfExists('checkpoints');
        Schema::dropIfExists('vehicle_positions');
        Schema::dropIfExists('convoy_vehicles');
        Schema::dropIfExists('dut_documents');
        Schema::dropIfExists('convoys');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('bsc_documents');
        Schema::dropIfExists('bsc_requests');
    }
};

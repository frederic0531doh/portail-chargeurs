<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parkings', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('name');
            $table->string('site', 30)->index(); // ParkingSite
            $table->string('address')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->unsignedInteger('capacity')->nullable(); // null : [à fournir]
            $table->unsignedInteger('occupied')->default(0);
            $table->string('opening_hours')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('field_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->uuid('client_uuid')->nullable();
            $table->string('reference', 30)->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 20); // FieldRequestType
            $table->string('status', 20)->default('draft'); // FieldRequestStatus
            $table->timestamp('requested_for')->nullable();
            $table->json('details')->nullable();
            $table->foreignId('bsc_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('dut_document_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('convoy_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->unsignedBigInteger('amount_xof')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['organization_id', 'client_uuid']);
            $table->index(['organization_id', 'status', 'created_at']);
            $table->index(['type', 'status', 'requested_for']);
        });

        Schema::create('parking_stays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('field_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('parking_id')->constrained()->restrictOnDelete();
            $table->string('plate', 20)->index();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('checked_out_at')->nullable();
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['parking_id', 'checked_out_at']);
        });

        Schema::create('escort_missions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('field_request_id')->constrained()->cascadeOnDelete();
            $table->string('team_label')->nullable();
            $table->timestamp('departure_at')->nullable();
            $table->json('route')->nullable();
            $table->string('status', 20)->default('planned')->index(); // EscortMissionStatus
            $table->text('report')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouse_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('field_request_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->decimal('weight_t', 10, 2)->nullable();
            $table->decimal('volume_m3', 10, 2)->nullable();
            $table->timestamp('entered_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->json('release_batches')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_lots');
        Schema::dropIfExists('escort_missions');
        Schema::dropIfExists('parking_stays');
        Schema::dropIfExists('field_requests');
        Schema::dropIfExists('parkings');
    }
};

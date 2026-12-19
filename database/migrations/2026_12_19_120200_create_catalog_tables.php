<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('slug', 50)->unique();
            $table->string('code', 20)->unique();
            $table->string('category', 20)->index(); // ServiceCategory
            $table->string('title_fr');
            $table->string('title_en')->nullable();
            $table->text('summary_fr')->nullable();
            $table->text('summary_en')->nullable();
            $table->text('body_fr')->nullable();
            $table->text('body_en')->nullable();
            $table->text('audience_fr')->nullable();
            $table->text('audience_en')->nullable();
            $table->string('access_note_fr')->nullable();
            $table->string('access_note_en')->nullable();
            $table->boolean('requires_account')->default(true);
            $table->string('icon', 30);
            $table->string('cover_path')->nullable();
            $table->string('fee_note')->nullable();
            $table->string('delay_note')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_published')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['is_published', 'position']);
        });

        Schema::create('service_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('title_fr');
            $table->string('title_en')->nullable();
            $table->text('text_fr')->nullable();
            $table->text('text_en')->nullable();
            $table->boolean('requires_account')->default(true);
            $table->timestamps();
            $table->index(['service_id', 'position']);
        });

        Schema::create('service_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->string('label_fr');
            $table->string('label_en')->nullable();
            $table->boolean('is_mandatory')->default(true);
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('question_fr');
            $table->string('question_en')->nullable();
            $table->text('answer_fr');
            $table->text('answer_en')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_published')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title_fr');
            $table->string('title_en')->nullable();
            $table->string('kind', 20); // DocumentKind
            $table->string('path')->nullable(); // disque « public » ; null : fichier [à fournir]
            $table->unsignedBigInteger('size')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('kind', 20); // NoticeKind
            $table->string('title_fr');
            $table->string('title_en')->nullable();
            $table->text('body_fr')->nullable();
            $table->text('body_en')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamp('push_sent_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['is_published', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notices');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('service_requirements');
        Schema::dropIfExists('service_steps');
        Schema::dropIfExists('services');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('billing_provider', 32)->default('pnlcs');
            $table->string('billing_service_id', 191);
            $table->string('provider', 32);
            $table->string('provider_resource_id', 191)->nullable();
            $table->string('status', 32)->default('pending');
            $table->json('metadata')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['billing_provider', 'billing_service_id']);
            $table->unique(['provider', 'provider_resource_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('provisioning_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_mapping_id')->nullable()
                ->constrained()->nullOnDelete();
            $table->string('idempotency_key', 128)->unique();
            $table->string('provider', 32);
            $table->string('operation', 48);
            $table->string('status', 32)->default('queued');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('max_attempts')->default(5);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('error_code', 128)->nullable();
            $table->string('provider_reference', 191)->nullable();
            $table->timestamps();
            $table->index(['status', 'next_attempt_at']);
        });

        Schema::create('webhook_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 32);
            $table->string('event_id', 191);
            $table->char('payload_sha256', 64);
            $table->string('verification_method', 64)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('processing_status', 32)->default('received');
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->string('failure_code', 128)->nullable();
            $table->timestamps();
            $table->unique(['provider', 'event_id']);
            $table->index(['processing_status', 'received_at']);
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_user_id')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->string('event', 128);
            $table->string('subject_type', 128)->nullable();
            $table->string('subject_id', 191)->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['actor_user_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('provisioning_operations');
        Schema::dropIfExists('service_mappings');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('integration_outbox_events')) {
            Schema::create('integration_outbox_events', function (Blueprint $table) {
                $table->id();
                $table->string('event_type', 80)->index();
                $table->string('aggregate_type', 80);
                $table->unsignedBigInteger('aggregate_id');
                $table->string('idempotency_key', 160)->unique();
                $table->string('correlation_id', 100)->index();
                $table->string('target_url', 500);
                $table->json('payload');
                $table->string('status', 20)->default('pending')->index();
                $table->unsignedInteger('attempts')->default(0);
                $table->unsignedInteger('max_attempts')->default(5);
                $table->text('last_error')->nullable();
                $table->timestamp('next_retry_at')->nullable()->index();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();

                $table->index(['aggregate_type', 'aggregate_id']);
            });
        }

        if (!Schema::hasTable('integration_idempotency_keys')) {
            Schema::create('integration_idempotency_keys', function (Blueprint $table) {
                $table->id();
                $table->string('idempotency_key', 160)->unique();
                $table->string('endpoint', 160);
                $table->string('correlation_id', 100)->index();
                $table->unsignedSmallInteger('response_status');
                $table->json('response_body');
                $table->timestamp('processed_at');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_idempotency_keys');
        Schema::dropIfExists('integration_outbox_events');
    }
};

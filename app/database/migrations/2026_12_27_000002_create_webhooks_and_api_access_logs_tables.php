<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('webhook_endpoints')) {
            Schema::create('webhook_endpoints', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('name', 120);
                $table->string('url', 500);
                $table->text('secret');
                $table->json('events');
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_triggered_at')->nullable();
                $table->unsignedSmallInteger('last_status_code')->nullable();
                $table->unsignedSmallInteger('failure_count')->default(0);
                $table->timestamps();

                $table->index('is_active');
            });
        }

        if (! Schema::hasTable('webhook_deliveries')) {
            Schema::create('webhook_deliveries', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignId('webhook_endpoint_id')->constrained('webhook_endpoints')->cascadeOnDelete();
                $table->string('event', 80);
                $table->unsignedSmallInteger('status_code')->nullable();
                $table->unsignedInteger('duration_ms')->nullable();
                $table->string('response_excerpt', 500)->nullable();
                $table->unsignedTinyInteger('attempt')->default(1);
                $table->timestamp('created_at')->useCurrent();

                $table->index(['webhook_endpoint_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('api_access_logs')) {
            Schema::create('api_access_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('api_token_id')->nullable()->constrained('api_tokens')->nullOnDelete();
                $table->string('method', 10);
                $table->string('endpoint', 255);
                $table->unsignedSmallInteger('status_code');
                $table->string('ip_address', 45)->nullable();
                $table->unsignedInteger('duration_ms')->default(0);
                $table->timestamp('created_at')->useCurrent();

                $table->index(['api_token_id', 'created_at']);
                $table->index('created_at');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('api_access_logs');
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhook_endpoints');
    }
};

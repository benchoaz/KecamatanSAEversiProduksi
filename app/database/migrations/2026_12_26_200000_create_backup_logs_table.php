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
        if (! Schema::hasTable('backup_logs')) {
            Schema::create('backup_logs', function (Blueprint $table) {
                $table->id();
                $table->string('trigger_type', 32)->default('daily');
                $table->string('filename')->nullable();
                $table->unsignedBigInteger('size_bytes')->nullable();
                $table->char('sha256_checksum', 64)->nullable();
                $table->unsignedInteger('duration_ms')->nullable();
                $table->string('local_status', 20)->default('skipped');
                $table->string('offsite_status', 20)->default('skipped');
                $table->string('encryption_type', 20)->default('none');
                $table->string('status', 20)->default('success');
                $table->text('error_message')->nullable();
                $table->json('meta')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'created_at'], 'idx_backup_logs_status_created');
                $table->index(['trigger_type', 'created_at'], 'idx_backup_logs_trigger_created');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('backup_logs');
    }
};

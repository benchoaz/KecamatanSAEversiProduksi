<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_trusted_numbers')) {
            Schema::create('ai_trusted_numbers', function (Blueprint $table) {
                $table->id();
                $table->string('phone_number', 25)->unique();
                $table->string('lid_identifier', 64)->nullable()->index();
                $table->string('name', 120);
                $table->string('position', 120)->nullable();
                $table->enum('role', ['super_admin', 'editor', 'contributor'])->default('editor');
                $table->string('pin_hash', 255)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamp('last_command_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ai_global_memories')) {
            Schema::create('ai_global_memories', function (Blueprint $table) {
                $table->id();
                $table->string('topic_key', 100)->index();
                $table->string('category', 40)->default('pengumuman')->index();
                $table->string('title', 180);
                $table->text('content');
                $table->unsignedTinyInteger('priority')->default(5);
                $table->string('status', 24)->default('active')->index();
                $table->timestamp('valid_from')->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->foreignId('supersedes_id')->nullable()->constrained('ai_global_memories')->nullOnDelete();
                $table->string('source_type', 24)->default('whatsapp');
                $table->foreignId('source_trusted_number_id')->nullable()->constrained('ai_trusted_numbers')->nullOnDelete();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('approved_by', 120)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ai_command_logs')) {
            Schema::create('ai_command_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('trusted_number_id')->nullable()->constrained('ai_trusted_numbers')->nullOnDelete();
                $table->string('phone_number', 25)->index();
                $table->text('raw_message');
                $table->string('parsed_action', 50);
                $table->json('parsed_payload')->nullable();
                $table->foreignId('target_memory_id')->nullable()->constrained('ai_global_memories')->nullOnDelete();
                $table->string('execution_status', 24)->index();
                $table->text('response_summary')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_command_logs');
        Schema::dropIfExists('ai_global_memories');
        Schema::dropIfExists('ai_trusted_numbers');
    }
};

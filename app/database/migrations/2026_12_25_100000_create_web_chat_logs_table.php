<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('web_chat_logs')) {
            return;
        }

        Schema::create('web_chat_logs', function (Blueprint $table) {
            $table->id();
            $table->string('session_id', 64)->index();
            $table->string('channel', 24)->default('website'); // website | web_mobile | app
            $table->string('ip_hash', 64)->nullable();
            $table->text('message');
            $table->longText('response')->nullable();
            $table->string('source_engine', 32)->default('ai_sapa_besuk'); // ai_sapa_besuk | faq_fallback | error
            $table->string('ai_model', 32)->nullable();
            $table->string('intent', 64)->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->boolean('success')->default(true);
            $table->timestamps();

            $table->index(['channel', 'created_at'], 'idx_web_chat_channel_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_chat_logs');
    }
};

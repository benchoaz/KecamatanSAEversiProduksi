<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wa_news_sessions')) {
            Schema::create('wa_news_sessions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('trusted_number_id');
                $table->string('phone', 30);
                $table->unsignedBigInteger('berita_id')->nullable();
                $table->string('state', 30)->default('collecting_input');
                $table->json('raw_inputs')->nullable();
                $table->json('media_paths')->nullable();
                $table->json('extracted_5w1h')->nullable();
                $table->json('ai_draft')->nullable();
                $table->unsignedTinyInteger('clarification_round')->default(0);
                $table->json('selected_website_ids')->nullable();
                $table->json('selected_social_ids')->nullable();
                $table->string('last_message_hash', 64)->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();

                $table->index(['phone', 'state']);
                $table->foreign('trusted_number_id')
                    ->references('id')
                    ->on('ai_trusted_numbers')
                    ->onDelete('cascade');
                $table->foreign('berita_id')
                    ->references('id')
                    ->on('berita')
                    ->onDelete('set null');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_news_sessions');
    }
};

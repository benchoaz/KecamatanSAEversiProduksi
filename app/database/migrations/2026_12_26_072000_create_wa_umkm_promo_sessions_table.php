<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ai_trusted_numbers')) {
            Schema::table('ai_trusted_numbers', function (Blueprint $table) {
                if (! Schema::hasColumn('ai_trusted_numbers', 'can_create_umkm_promo')) {
                    $table->boolean('can_create_umkm_promo')->default(true)->after('can_auto_publish_news');
                }
                if (! Schema::hasColumn('ai_trusted_numbers', 'can_auto_publish_umkm_promo')) {
                    $table->boolean('can_auto_publish_umkm_promo')->default(false)->after('can_create_umkm_promo');
                }
            });
        }

        if (! Schema::hasTable('wa_umkm_promo_sessions')) {
            Schema::create('wa_umkm_promo_sessions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('trusted_number_id')->nullable()->index();
                $table->string('phone', 32)->index();
                $table->string('umkm_id', 36)->nullable()->index();
                $table->unsignedBigInteger('campaign_id')->nullable()->index();
                $table->string('state', 40)->default('choose_mode')->index();
                $table->string('mode', 32)->default('guided_promo');
                $table->json('raw_inputs')->nullable();
                $table->json('media_paths')->nullable();
                $table->json('extracted_data')->nullable();
                $table->json('ai_draft')->nullable();
                $table->string('last_message_hash', 64)->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_umkm_promo_sessions');

        if (Schema::hasTable('ai_trusted_numbers')) {
            Schema::table('ai_trusted_numbers', function (Blueprint $table) {
                if (Schema::hasColumn('ai_trusted_numbers', 'can_auto_publish_umkm_promo')) {
                    $table->dropColumn('can_auto_publish_umkm_promo');
                }
                if (Schema::hasColumn('ai_trusted_numbers', 'can_create_umkm_promo')) {
                    $table->dropColumn('can_create_umkm_promo');
                }
            });
        }
    }
};

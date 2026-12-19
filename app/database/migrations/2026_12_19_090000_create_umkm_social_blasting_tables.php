<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('app_profiles', 'umkm_ai_provider')) {
                $table->string('umkm_ai_provider', 40)->default('gemini')->after('document_ai_extra_modes');
            }
            if (! Schema::hasColumn('app_profiles', 'umkm_ai_key')) {
                $table->text('umkm_ai_key')->nullable()->after('umkm_ai_provider');
            }
            if (! Schema::hasColumn('app_profiles', 'is_umkm_ai_active')) {
                $table->boolean('is_umkm_ai_active')->default(false)->after('umkm_ai_key');
            }
            if (! Schema::hasColumn('app_profiles', 'umkm_blast_cooldown_days')) {
                $table->unsignedSmallInteger('umkm_blast_cooldown_days')->default(7)->after('is_umkm_ai_active');
            }
            if (! Schema::hasColumn('app_profiles', 'umkm_blast_admin_wa')) {
                $table->string('umkm_blast_admin_wa', 25)->nullable()->after('umkm_blast_cooldown_days');
            }
        });

        Schema::table('umkm', function (Blueprint $table) {
            if (! Schema::hasColumn('umkm', 'allow_social_promo')) {
                $table->boolean('allow_social_promo')->default(true)->after('is_verified');
            }
            if (! Schema::hasColumn('umkm', 'last_blasted_at')) {
                $table->timestamp('last_blasted_at')->nullable()->after('allow_social_promo');
            }
            if (! Schema::hasColumn('umkm', 'blast_count')) {
                $table->unsignedInteger('blast_count')->default(0)->after('last_blasted_at');
            }
        });

        if (! Schema::hasTable('social_media_accounts')) {
            Schema::create('social_media_accounts', function (Blueprint $table) {
                $table->id();
                $table->string('platform', 30);
                $table->string('account_name', 150);
                $table->string('external_account_id', 120)->nullable();
                $table->text('access_token')->nullable();
                $table->text('refresh_token')->nullable();
                $table->timestamp('token_expires_at')->nullable();
                $table->boolean('is_active')->default(false);
                $table->string('audit_status', 30)->default('manual_pack');
                $table->json('meta')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('umkm_blast_campaigns')) {
            Schema::create('umkm_blast_campaigns', function (Blueprint $table) {
                $table->id();
                // umkm.id is UUID string(36), do NOT use foreignId()
                $table->string('umkm_id', 36)->index();
                $table->unsignedBigInteger('umkm_product_id')->nullable()->index();
                $table->string('title', 180);
                $table->string('status', 30)->default('draft');
                $table->timestamp('scheduled_at')->nullable();
                $table->string('poster_square_path', 255)->nullable();
                $table->string('poster_vertical_path', 255)->nullable();
                $table->json('captions')->nullable();
                $table->text('tiktok_video_script')->nullable();
                $table->string('ai_source', 40)->nullable();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('umkm_blast_targets')) {
            Schema::create('umkm_blast_targets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('campaign_id')->constrained('umkm_blast_campaigns')->cascadeOnDelete();
                $table->string('platform', 30);
                $table->string('mode', 25)->default('manual_pack');
                $table->string('status', 30)->default('pending');
                $table->string('external_post_id', 120)->nullable();
                $table->string('permalink_url', 500)->nullable();
                $table->text('error_message')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('umkm_blast_clicks')) {
            Schema::create('umkm_blast_clicks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('campaign_id')->nullable()->constrained('umkm_blast_campaigns')->nullOnDelete();
                $table->string('umkm_id', 36)->index();
                $table->string('source_platform', 30)->default('direct');
                $table->string('event_type', 30)->default('view_product');
                $table->char('ip_hash', 64)->nullable();
                $table->string('user_agent', 180)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['umkm_id', 'event_type', 'source_platform'], 'idx_umkm_click_stats');
            });
        }

        // Data hygiene: map fictional seed village names to real Kecamatan Besuk villages
        if (Schema::hasTable('umkm')) {
            $villageMap = [
                'Desa Sidomulyo' => 'Besuk Agung',
                'Desa Karangrejo' => 'Sindetanyar',
                'Desa Sumberrejo' => 'Bago',
                'Desa Besuk' => 'Besuk Kidul',
            ];
            foreach ($villageMap as $fake => $real) {
                DB::table('umkm')->where('desa', $fake)->update(['desa' => $real]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('umkm_blast_clicks');
        Schema::dropIfExists('umkm_blast_targets');
        Schema::dropIfExists('umkm_blast_campaigns');
        Schema::dropIfExists('social_media_accounts');

        Schema::table('umkm', function (Blueprint $table) {
            $cols = array_filter(['allow_social_promo', 'last_blasted_at', 'blast_count'], fn ($c) => Schema::hasColumn('umkm', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('app_profiles', function (Blueprint $table) {
            $cols = array_filter([
                'umkm_ai_provider',
                'umkm_ai_key',
                'is_umkm_ai_active',
                'umkm_blast_cooldown_days',
                'umkm_blast_admin_wa',
            ], fn ($c) => Schema::hasColumn('app_profiles', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};

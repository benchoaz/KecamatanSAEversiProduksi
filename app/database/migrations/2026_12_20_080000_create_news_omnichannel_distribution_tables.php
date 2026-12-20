<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Extend tabel berita (aman untuk data lama: nullable / default)
        if (Schema::hasTable('berita')) {
            Schema::table('berita', function (Blueprint $table) {
                if (! Schema::hasColumn('berita', 'five_w_one_h')) {
                    $table->json('five_w_one_h')->nullable()->after('konten');
                }
                if (! Schema::hasColumn('berita', 'gallery_images')) {
                    $table->json('gallery_images')->nullable()->after('thumbnail');
                }
                if (! Schema::hasColumn('berita', 'social_captions')) {
                    $table->json('social_captions')->nullable()->after('five_w_one_h');
                }
                if (! Schema::hasColumn('berita', 'input_channel')) {
                    $table->string('input_channel', 20)->default('web')->after('source_type');
                }
                if (! Schema::hasColumn('berita', 'source_trusted_number_id')) {
                    $table->unsignedBigInteger('source_trusted_number_id')->nullable()->after('author_id');
                }
                if (! Schema::hasColumn('berita', 'reviewed_by')) {
                    $table->unsignedBigInteger('reviewed_by')->nullable()->after('source_trusted_number_id');
                }
                if (! Schema::hasColumn('berita', 'reviewed_at')) {
                    $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
                }
                if (! Schema::hasColumn('berita', 'rejection_reason')) {
                    $table->text('rejection_reason')->nullable()->after('reviewed_at');
                }
                if (! Schema::hasColumn('berita', 'scheduled_at')) {
                    $table->timestamp('scheduled_at')->nullable()->after('published_at');
                }
            });
        }

        // 2. Extend tabel ai_trusted_numbers untuk izin berita WA
        if (Schema::hasTable('ai_trusted_numbers')) {
            Schema::table('ai_trusted_numbers', function (Blueprint $table) {
                if (! Schema::hasColumn('ai_trusted_numbers', 'can_create_news')) {
                    $table->boolean('can_create_news')->default(false)->after('is_active');
                }
                if (! Schema::hasColumn('ai_trusted_numbers', 'can_auto_publish_news')) {
                    $table->boolean('can_auto_publish_news')->default(false)->after('can_create_news');
                }
            });
        }

        // 3. Tabel target website tujuan distribusi (1-ke-N)
        if (! Schema::hasTable('news_distribution_targets')) {
            Schema::create('news_distribution_targets', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->string('adapter_type', 40)->default('laravel_cms_session');
                $table->string('base_url');
                $table->string('login_path')->nullable();
                $table->string('create_path')->nullable();
                $table->string('store_path')->nullable();
                $table->string('auth_type', 40)->default('session_login');
                $table->text('credentials_encrypted')->nullable();
                $table->json('default_config')->nullable();
                $table->json('cached_categories')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_default_selected')->default(false);
                $table->timestamp('last_health_check_at')->nullable();
                $table->string('last_health_status', 30)->nullable();
                $table->text('last_health_message')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        // 4. Tabel log distribusi per berita & per kanal (website / medsos)
        if (! Schema::hasTable('news_distribution_logs')) {
            Schema::create('news_distribution_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('berita_id');
                $table->string('channel_type', 20); // website | social_media
                $table->unsignedBigInteger('target_id');
                $table->string('target_name_snapshot');
                $table->string('idempotency_key', 120)->unique();
                $table->string('status', 30)->default('pending'); // pending, queued, publishing, published, failed, manual_required
                $table->string('remote_post_id')->nullable();
                $table->string('remote_url')->nullable();
                $table->json('payload_snapshot')->nullable();
                $table->text('response_excerpt')->nullable();
                $table->text('error_message')->nullable();
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->timestamp('published_at')->nullable();
                $table->timestamps();

                $table->index(['berita_id', 'channel_type']);
                $table->index('status');
                $table->foreign('berita_id')->references('id')->on('berita')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('news_distribution_logs');
        Schema::dropIfExists('news_distribution_targets');

        if (Schema::hasTable('ai_trusted_numbers')) {
            Schema::table('ai_trusted_numbers', function (Blueprint $table) {
                $cols = array_filter(
                    ['can_create_news', 'can_auto_publish_news'],
                    fn ($col) => Schema::hasColumn('ai_trusted_numbers', $col)
                );
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('berita')) {
            Schema::table('berita', function (Blueprint $table) {
                $cols = array_filter(
                    [
                        'five_w_one_h',
                        'gallery_images',
                        'social_captions',
                        'input_channel',
                        'source_trusted_number_id',
                        'reviewed_by',
                        'reviewed_at',
                        'rejection_reason',
                        'scheduled_at',
                    ],
                    fn ($col) => Schema::hasColumn('berita', $col)
                );
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};

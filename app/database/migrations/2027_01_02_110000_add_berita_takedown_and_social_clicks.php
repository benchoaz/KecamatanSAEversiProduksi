<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('berita') && in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE `berita` MODIFY COLUMN `status` ENUM('draft', 'scheduled', 'published') NOT NULL DEFAULT 'draft'");
        }

        if (Schema::hasTable('news_distribution_logs')) {
            Schema::table('news_distribution_logs', function (Blueprint $table) {
                if (! Schema::hasColumn('news_distribution_logs', 'takedown_status')) {
                    $table->string('takedown_status', 32)->nullable()->after('status');
                }
                if (! Schema::hasColumn('news_distribution_logs', 'takedown_reason')) {
                    $table->string('takedown_reason', 255)->nullable()->after('takedown_status');
                }
                if (! Schema::hasColumn('news_distribution_logs', 'takedown_at')) {
                    $table->timestamp('takedown_at')->nullable()->after('takedown_reason');
                }
                if (! Schema::hasColumn('news_distribution_logs', 'takedown_by')) {
                    $table->unsignedBigInteger('takedown_by')->nullable()->after('takedown_at');
                }
                if (! Schema::hasColumn('news_distribution_logs', 'first_comment_id')) {
                    $table->string('first_comment_id', 100)->nullable()->after('remote_post_id');
                }
            });
        }

        if (! Schema::hasTable('news_social_clicks')) {
            Schema::create('news_social_clicks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('berita_id');
                $table->date('click_date');
                $table->string('source_channel', 20); // fb | ig | tiktok | wa | other
                $table->unsignedInteger('clicks_count')->default(0);
                $table->timestamps();

                $table->unique(['berita_id', 'click_date', 'source_channel'], 'nsc_berita_date_channel_uniq');
                $table->index(['click_date', 'source_channel'], 'nsc_date_channel_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('berita') && in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::table('berita')->where('status', 'scheduled')->update(['status' => 'draft']);
            DB::statement("ALTER TABLE `berita` MODIFY COLUMN `status` ENUM('draft', 'published') NOT NULL DEFAULT 'draft'");
        }

        Schema::dropIfExists('news_social_clicks');

        if (Schema::hasTable('news_distribution_logs')) {
            Schema::table('news_distribution_logs', function (Blueprint $table) {
                foreach (['takedown_status', 'takedown_reason', 'takedown_at', 'takedown_by', 'first_comment_id'] as $col) {
                    if (Schema::hasColumn('news_distribution_logs', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};

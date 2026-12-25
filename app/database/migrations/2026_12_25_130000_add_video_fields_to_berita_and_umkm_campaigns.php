<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('berita', function (Blueprint $table) {
            if (! Schema::hasColumn('berita', 'youtube_url')) {
                $table->string('youtube_url', 255)->nullable()->after('thumbnail');
            }
            if (! Schema::hasColumn('berita', 'social_video_path')) {
                $table->string('social_video_path', 255)->nullable()->after('youtube_url');
            }
            if (! Schema::hasColumn('berita', 'social_video_delete_at')) {
                $table->timestamp('social_video_delete_at')->nullable()->after('social_video_path');
            }
        });

        Schema::table('umkm_blast_campaigns', function (Blueprint $table) {
            if (! Schema::hasColumn('umkm_blast_campaigns', 'youtube_url')) {
                $table->string('youtube_url', 255)->nullable()->after('poster_vertical_path');
            }
            if (! Schema::hasColumn('umkm_blast_campaigns', 'social_video_path')) {
                $table->string('social_video_path', 255)->nullable()->after('youtube_url');
            }
            if (! Schema::hasColumn('umkm_blast_campaigns', 'social_video_delete_at')) {
                $table->timestamp('social_video_delete_at')->nullable()->after('social_video_path');
            }
        });
    }

    public function down(): void
    {
        foreach (['berita', 'umkm_blast_campaigns'] as $tbl) {
            Schema::table($tbl, function (Blueprint $table) use ($tbl) {
                foreach (['youtube_url', 'social_video_path', 'social_video_delete_at'] as $col) {
                    if (Schema::hasColumn($tbl, $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};

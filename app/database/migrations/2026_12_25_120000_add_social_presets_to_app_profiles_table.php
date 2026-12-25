<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('app_profiles', 'social_default_hashtags')) {
                $table->string('social_default_hashtags', 500)->nullable()->after('umkm_blast_admin_wa');
            }
            if (! Schema::hasColumn('app_profiles', 'social_default_mentions')) {
                $table->string('social_default_mentions', 500)->nullable()->after('social_default_hashtags');
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_profiles', function (Blueprint $table) {
            foreach (['social_default_hashtags', 'social_default_mentions'] as $col) {
                if (Schema::hasColumn('app_profiles', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

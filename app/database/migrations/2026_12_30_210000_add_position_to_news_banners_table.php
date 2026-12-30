<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('news_banners') && ! Schema::hasColumn('news_banners', 'position')) {
            Schema::table('news_banners', function (Blueprint $table) {
                $table->string('position', 30)->default('auto')->after('link_url');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('news_banners') && Schema::hasColumn('news_banners', 'position')) {
            Schema::table('news_banners', function (Blueprint $table) {
                $table->dropColumn('position');
            });
        }
    }
};

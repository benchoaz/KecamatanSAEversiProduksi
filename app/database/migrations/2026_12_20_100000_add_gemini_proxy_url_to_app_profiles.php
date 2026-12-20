<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('app_profiles', 'gemini_api_base_url')) {
                $table->string('gemini_api_base_url', 255)->nullable()->after('google_api_key');
            }
            if (! Schema::hasColumn('app_profiles', 'zhipu_api_key')) {
                $table->text('zhipu_api_key')->nullable()->after('dashscope_api_key');
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_profiles', function (Blueprint $table) {
            if (Schema::hasColumn('app_profiles', 'gemini_api_base_url')) {
                $table->dropColumn('gemini_api_base_url');
            }
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('app_profiles', 'is_web_chat_active')) {
            Schema::table('app_profiles', function (Blueprint $table) {
                $table->boolean('is_web_chat_active')->default(true)->after('is_ai_active');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('app_profiles', 'is_web_chat_active')) {
            Schema::table('app_profiles', function (Blueprint $table) {
                $table->dropColumn('is_web_chat_active');
            });
        }
    }
};

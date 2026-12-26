<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('announcements') && ! Schema::hasColumn('announcements', 'ticker_speed')) {
            Schema::table('announcements', function (Blueprint $table) {
                $table->string('ticker_speed', 20)->default('slow')->after('display_mode');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('announcements') && Schema::hasColumn('announcements', 'ticker_speed')) {
            Schema::table('announcements', function (Blueprint $table) {
                $table->dropColumn('ticker_speed');
            });
        }
    }
};

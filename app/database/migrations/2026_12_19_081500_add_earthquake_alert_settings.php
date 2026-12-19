<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('waha_n8n_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('waha_n8n_settings', 'is_earthquake_alert_enabled')) {
                $table->boolean('is_earthquake_alert_enabled')->default(false)->after('weather_alert_daily_limit');
            }
            if (! Schema::hasColumn('waha_n8n_settings', 'earthquake_min_magnitude')) {
                $table->decimal('earthquake_min_magnitude', 3, 1)->default(5.0)->after('is_earthquake_alert_enabled');
            }
            if (! Schema::hasColumn('waha_n8n_settings', 'earthquake_max_distance_km')) {
                $table->unsignedSmallInteger('earthquake_max_distance_km')->default(300)->after('earthquake_min_magnitude');
            }
            if (! Schema::hasColumn('waha_n8n_settings', 'last_earthquake_check')) {
                $table->timestamp('last_earthquake_check')->nullable()->after('earthquake_max_distance_km');
            }
        });

        Schema::table('wa_broadcast_groups', function (Blueprint $table) {
            if (! Schema::hasColumn('wa_broadcast_groups', 'receive_earthquake_alert')) {
                $table->boolean('receive_earthquake_alert')->default(true)->after('is_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('wa_broadcast_groups', function (Blueprint $table) {
            if (Schema::hasColumn('wa_broadcast_groups', 'receive_earthquake_alert')) {
                $table->dropColumn('receive_earthquake_alert');
            }
        });

        Schema::table('waha_n8n_settings', function (Blueprint $table) {
            $cols = [];
            foreach (['is_earthquake_alert_enabled', 'earthquake_min_magnitude', 'earthquake_max_distance_km', 'last_earthquake_check'] as $c) {
                if (Schema::hasColumn('waha_n8n_settings', $c)) {
                    $cols[] = $c;
                }
            }
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};

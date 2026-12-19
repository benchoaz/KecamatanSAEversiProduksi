<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wa_broadcast_groups')) {
            Schema::create('wa_broadcast_groups', function (Blueprint $table) {
                $table->id();
                $table->string('group_jid', 120)->unique();
                $table->string('group_name', 180);
                $table->string('category', 40)->default('trantibum');
                $table->unsignedInteger('participant_count')->nullable();
                $table->boolean('is_active')->default(false);
                $table->timestamp('last_synced_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('bmkg_alert_logs')) {
            Schema::create('bmkg_alert_logs', function (Blueprint $table) {
                $table->id();
                $table->string('source_type', 30)->default('nowcast');
                $table->string('alert_guid', 191);
                $table->char('content_hash', 64);
                $table->string('severity', 30)->nullable();
                $table->string('urgency', 30)->nullable();
                $table->string('headline', 255);
                $table->string('area_matched', 255)->nullable();
                $table->timestamp('effective_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->json('raw_payload')->nullable();
                $table->string('broadcast_status', 30)->default('pending');
                $table->unsignedInteger('sent_groups_count')->default(0);
                $table->unsignedInteger('failed_groups_count')->default(0);
                $table->timestamps();

                $table->unique(['source_type', 'alert_guid', 'content_hash'], 'uniq_bmkg_alert_dedup');
            });
        }

        if (! Schema::hasTable('wa_broadcast_deliveries')) {
            Schema::create('wa_broadcast_deliveries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('bmkg_alert_log_id')
                    ->nullable()
                    ->constrained('bmkg_alert_logs')
                    ->cascadeOnDelete();
                $table->foreignId('wa_broadcast_group_id')
                    ->nullable()
                    ->constrained('wa_broadcast_groups')
                    ->nullOnDelete();
                $table->string('group_jid', 120);
                $table->string('message_type', 30)->default('nowcast');
                $table->string('status', 20);
                $table->text('provider_response')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('waha_n8n_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('waha_n8n_settings', 'weather_alert_scope')) {
                $table->string('weather_alert_scope', 30)->default('kecamatan')->after('is_weather_alert_enabled');
            }
            if (! Schema::hasColumn('waha_n8n_settings', 'weather_alert_min_severity')) {
                $table->string('weather_alert_min_severity', 20)->default('Moderate')->after('weather_alert_scope');
            }
            if (! Schema::hasColumn('waha_n8n_settings', 'weather_alert_daily_limit')) {
                $table->unsignedSmallInteger('weather_alert_daily_limit')->default(6)->after('weather_alert_min_severity');
            }
        });
    }

    public function down(): void
    {
        Schema::table('waha_n8n_settings', function (Blueprint $table) {
            $columns = [];
            foreach (['weather_alert_scope', 'weather_alert_min_severity', 'weather_alert_daily_limit'] as $col) {
                if (Schema::hasColumn('waha_n8n_settings', $col)) {
                    $columns[] = $col;
                }
            }
            if (! empty($columns)) {
                $table->dropColumn($columns);
            }
        });

        Schema::dropIfExists('wa_broadcast_deliveries');
        Schema::dropIfExists('bmkg_alert_logs');
        Schema::dropIfExists('wa_broadcast_groups');
    }
};

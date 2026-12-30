<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ai_trusted_numbers')) {
            Schema::table('ai_trusted_numbers', function (Blueprint $table) {
                if (! Schema::hasColumn('ai_trusted_numbers', 'user_id')) {
                    $table->unsignedBigInteger('user_id')->nullable()->after('id');
                    $table->index('user_id');
                    if (Schema::hasTable('users')) {
                        $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
                    }
                }
                if (! Schema::hasColumn('ai_trusted_numbers', 'telegram_chat_id')) {
                    $table->string('telegram_chat_id', 32)->nullable()->unique()->after('lid_identifier');
                }
                if (! Schema::hasColumn('ai_trusted_numbers', 'scopes')) {
                    $table->json('scopes')->nullable()->after('role');
                }
                if (! Schema::hasColumn('ai_trusted_numbers', 'on_duty')) {
                    $table->boolean('on_duty')->default(true)->after('is_active');
                }
                if (! Schema::hasColumn('ai_trusted_numbers', 'pin_failed_attempts')) {
                    $table->unsignedTinyInteger('pin_failed_attempts')->default(0)->after('pin_hash');
                }
                if (! Schema::hasColumn('ai_trusted_numbers', 'pin_locked_until')) {
                    $table->timestamp('pin_locked_until')->nullable()->after('pin_failed_attempts');
                }
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'force_logout_at')) {
                    $table->timestamp('force_logout_at')->nullable()->after('last_login');
                }
            });
        }

        if (Schema::hasTable('master_layanan')) {
            Schema::table('master_layanan', function (Blueprint $table) {
                if (! Schema::hasColumn('master_layanan', 'handler_scope')) {
                    $table->string('handler_scope', 40)->default('pelayanan_capil')->after('desa_sla_hours');
                }
                if (! Schema::hasColumn('master_layanan', 'requires_camat_sign')) {
                    $table->boolean('requires_camat_sign')->default(false)->after('handler_scope');
                }
            });
        }

        if (Schema::hasTable('service_nodes')) {
            Schema::table('service_nodes', function (Blueprint $table) {
                if (! Schema::hasColumn('service_nodes', 'handler_scope')) {
                    $table->string('handler_scope', 40)->nullable()->after('requirement_text');
                }
                if (! Schema::hasColumn('service_nodes', 'requires_camat_sign')) {
                    $table->boolean('requires_camat_sign')->nullable()->after('handler_scope');
                }
            });
        }

        if (Schema::hasTable('public_services')) {
            Schema::table('public_services', function (Blueprint $table) {
                if (! Schema::hasColumn('public_services', 'camat_approved_at')) {
                    $table->timestamp('camat_approved_at')->nullable()->after('handled_at');
                }
                if (! Schema::hasColumn('public_services', 'camat_approved_by_trusted_id')) {
                    $table->unsignedBigInteger('camat_approved_by_trusted_id')->nullable()->after('camat_approved_at');
                }
            });
        }

        if (Schema::hasTable('app_profiles')) {
            Schema::table('app_profiles', function (Blueprint $table) {
                if (! Schema::hasColumn('app_profiles', 'wa_manager_enabled')) {
                    $table->boolean('wa_manager_enabled')->default(true)->after('is_operator_notification_enabled');
                }
                if (! Schema::hasColumn('app_profiles', 'wa_quiet_hours_enabled')) {
                    $table->boolean('wa_quiet_hours_enabled')->default(true)->after('wa_manager_enabled');
                }
                if (! Schema::hasColumn('app_profiles', 'wa_morning_digest_time')) {
                    $table->string('wa_morning_digest_time', 5)->default('07:35')->after('wa_quiet_hours_enabled');
                }
                if (! Schema::hasColumn('app_profiles', 'wa_closing_digest_enabled')) {
                    $table->boolean('wa_closing_digest_enabled')->default(true)->after('wa_morning_digest_time');
                }
            });
        }

        if (! Schema::hasTable('wa_decision_message_links')) {
            Schema::create('wa_decision_message_links', function (Blueprint $table) {
                $table->id();
                $table->string('wa_message_id', 120)->index();
                $table->string('phone', 30)->index();
                $table->string('scope', 40)->index();
                $table->string('subject_type', 50);
                $table->unsignedBigInteger('subject_id');
                $table->string('decision_group_key', 90)->index();
                $table->timestamp('resolved_at')->nullable();
                $table->unsignedBigInteger('resolved_by_trusted_id')->nullable();
                $table->string('resolution_action', 40)->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();

                $table->index(['subject_type', 'subject_id']);
            });
        }

        if (! Schema::hasTable('wa_silent_digest_items')) {
            Schema::create('wa_silent_digest_items', function (Blueprint $table) {
                $table->id();
                $table->string('scope', 40)->index();
                $table->string('subject_type', 50);
                $table->unsignedBigInteger('subject_id');
                $table->string('priority', 20)->default('normal');
                $table->string('title', 180);
                $table->text('summary');
                $table->json('payload')->nullable();
                $table->timestamp('dispatched_at')->nullable()->index();
                $table->timestamps();

                $table->index(['subject_type', 'subject_id']);
            });
        }

        if (! Schema::hasTable('security_controls')) {
            Schema::create('security_controls', function (Blueprint $table) {
                $table->id();
                $table->string('type', 32)->index();
                $table->string('target', 64)->index();
                $table->string('reason', 255)->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedBigInteger('created_by_trusted_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('security_controls');
        Schema::dropIfExists('wa_silent_digest_items');
        Schema::dropIfExists('wa_decision_message_links');

        if (Schema::hasTable('app_profiles')) {
            Schema::table('app_profiles', function (Blueprint $table) {
                foreach (['wa_closing_digest_enabled', 'wa_morning_digest_time', 'wa_quiet_hours_enabled', 'wa_manager_enabled'] as $col) {
                    if (Schema::hasColumn('app_profiles', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('public_services')) {
            Schema::table('public_services', function (Blueprint $table) {
                foreach (['camat_approved_by_trusted_id', 'camat_approved_at'] as $col) {
                    if (Schema::hasColumn('public_services', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('service_nodes')) {
            Schema::table('service_nodes', function (Blueprint $table) {
                foreach (['requires_camat_sign', 'handler_scope'] as $col) {
                    if (Schema::hasColumn('service_nodes', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('master_layanan')) {
            Schema::table('master_layanan', function (Blueprint $table) {
                foreach (['requires_camat_sign', 'handler_scope'] as $col) {
                    if (Schema::hasColumn('master_layanan', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (Schema::hasColumn('users', 'force_logout_at')) {
                    $table->dropColumn('force_logout_at');
                }
            });
        }

        if (Schema::hasTable('ai_trusted_numbers')) {
            Schema::table('ai_trusted_numbers', function (Blueprint $table) {
                if (Schema::hasColumn('ai_trusted_numbers', 'user_id')) {
                    try {
                        $table->dropForeign(['user_id']);
                    } catch (Throwable) {
                    }
                    try {
                        $table->dropIndex(['user_id']);
                    } catch (Throwable) {
                    }
                    $table->dropColumn('user_id');
                }
                if (Schema::hasColumn('ai_trusted_numbers', 'telegram_chat_id')) {
                    try {
                        $table->dropUnique(['telegram_chat_id']);
                    } catch (Throwable) {
                    }
                    $table->dropColumn('telegram_chat_id');
                }
                foreach (['pin_locked_until', 'pin_failed_attempts', 'on_duty', 'scopes'] as $col) {
                    if (Schema::hasColumn('ai_trusted_numbers', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};

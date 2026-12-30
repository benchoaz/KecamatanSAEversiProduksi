<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('wa_decision_message_links') && ! Schema::hasColumn('wa_decision_message_links', 'subject_uuid')) {
            Schema::table('wa_decision_message_links', function (Blueprint $table) {
                $table->string('subject_uuid', 64)->nullable()->after('subject_id')->index();
            });
        }

        if (Schema::hasTable('wa_silent_digest_items') && ! Schema::hasColumn('wa_silent_digest_items', 'subject_uuid')) {
            Schema::table('wa_silent_digest_items', function (Blueprint $table) {
                $table->string('subject_uuid', 64)->nullable()->after('subject_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('wa_decision_message_links') && Schema::hasColumn('wa_decision_message_links', 'subject_uuid')) {
            Schema::table('wa_decision_message_links', function (Blueprint $table) {
                try {
                    $table->dropIndex(['subject_uuid']);
                } catch (Throwable) {
                }
                $table->dropColumn('subject_uuid');
            });
        }

        if (Schema::hasTable('wa_silent_digest_items') && Schema::hasColumn('wa_silent_digest_items', 'subject_uuid')) {
            Schema::table('wa_silent_digest_items', function (Blueprint $table) {
                try {
                    $table->dropIndex(['subject_uuid']);
                } catch (Throwable) {
                }
                $table->dropColumn('subject_uuid');
            });
        }
    }
};

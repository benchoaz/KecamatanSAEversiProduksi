<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_services', function (Blueprint $table) {
            if (! Schema::hasColumn('public_services', 'urgency')) {
                $table->string('urgency', 20)->default('normal')->after('privacy_type');
            }
            if (! Schema::hasColumn('public_services', 'is_sensitive')) {
                $table->boolean('is_sensitive')->default(false)->after('urgency');
            }
            if (! Schema::hasColumn('public_services', 'intake_hash')) {
                $table->string('intake_hash', 64)->nullable()->after('is_sensitive');
            }
            if (! Schema::hasColumn('public_services', 'first_responded_at')) {
                $table->timestamp('first_responded_at')->nullable()->after('responded_at');
            }
            if (! Schema::hasColumn('public_services', 'sla_reminded_at')) {
                $table->timestamp('sla_reminded_at')->nullable()->after('first_responded_at');
            }
            if (! Schema::hasColumn('public_services', 'sla_escalated_at')) {
                $table->timestamp('sla_escalated_at')->nullable()->after('sla_reminded_at');
            }
            if (! Schema::hasColumn('public_services', 'sla_breached_at')) {
                $table->timestamp('sla_breached_at')->nullable()->after('sla_escalated_at');
            }
            if (! Schema::hasColumn('public_services', 'reopened_count')) {
                $table->unsignedSmallInteger('reopened_count')->default(0)->after('sla_breached_at');
            }
            $table->index(['category', 'status', 'urgency', 'created_at'], 'ps_complaint_sla_idx');
        });

        Schema::table('public_service_attachments', function (Blueprint $table) {
            if (! Schema::hasColumn('public_service_attachments', 'file_sha256')) {
                $table->string('file_sha256', 64)->nullable()->after('file_type');
            }
            if (! Schema::hasColumn('public_service_attachments', 'uploaded_by_role')) {
                $table->string('uploaded_by_role', 20)->default('pelapor')->after('file_sha256');
            }
        });

        if (! Schema::hasTable('complaint_access_logs')) {
            Schema::create('complaint_access_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('public_service_id')->constrained('public_services')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action', 40);
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('accessed_at')->useCurrent();

                $table->index(['public_service_id', 'accessed_at']);
            });
        }

        Schema::table('app_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('app_profiles', 'whatsapp_complaint_backup')) {
                $table->string('whatsapp_complaint_backup', 120)->nullable()->after('whatsapp_complaint');
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_profiles', function (Blueprint $table) {
            if (Schema::hasColumn('app_profiles', 'whatsapp_complaint_backup')) {
                $table->dropColumn('whatsapp_complaint_backup');
            }
        });

        Schema::dropIfExists('complaint_access_logs');

        Schema::table('public_service_attachments', function (Blueprint $table) {
            foreach (['uploaded_by_role', 'file_sha256'] as $col) {
                if (Schema::hasColumn('public_service_attachments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('public_services', function (Blueprint $table) {
            $table->dropIndex('ps_complaint_sla_idx');
            foreach (['reopened_count', 'sla_breached_at', 'sla_escalated_at', 'sla_reminded_at', 'first_responded_at', 'intake_hash', 'is_sensitive', 'urgency'] as $col) {
                if (Schema::hasColumn('public_services', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

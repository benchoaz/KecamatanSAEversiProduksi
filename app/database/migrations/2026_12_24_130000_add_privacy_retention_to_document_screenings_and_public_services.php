<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('document_screenings')) {
            Schema::table('document_screenings', function (Blueprint $table) {
                if (! Schema::hasColumn('document_screenings', 'file_sha256')) {
                    $table->char('file_sha256', 64)->nullable()->index()->after('file_mime');
                }
                if (! Schema::hasColumn('document_screenings', 'purge_after_at')) {
                    $table->timestamp('purge_after_at')->nullable()->index()->after('keputusan_at');
                }
                if (! Schema::hasColumn('document_screenings', 'pii_purged_at')) {
                    $table->timestamp('pii_purged_at')->nullable()->after('purge_after_at');
                }
            });
        }

        if (Schema::hasTable('public_services')) {
            Schema::table('public_services', function (Blueprint $table) {
                if (! Schema::hasColumn('public_services', 'result_downloaded_at')) {
                    $table->timestamp('result_downloaded_at')->nullable()->after('result_file_path');
                }
                if (! Schema::hasColumn('public_services', 'result_download_count')) {
                    $table->unsignedSmallInteger('result_download_count')->default(0)->after('result_downloaded_at');
                }
                if (! Schema::hasColumn('public_services', 'result_expires_at')) {
                    $table->timestamp('result_expires_at')->nullable()->after('result_download_count');
                }
                if (! Schema::hasColumn('public_services', 'result_purged_at')) {
                    $table->timestamp('result_purged_at')->nullable()->after('result_expires_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('document_screenings')) {
            Schema::table('document_screenings', function (Blueprint $table) {
                $cols = [];
                foreach (['file_sha256', 'purge_after_at', 'pii_purged_at'] as $col) {
                    if (Schema::hasColumn('document_screenings', $col)) {
                        $cols[] = $col;
                    }
                }
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('public_services')) {
            Schema::table('public_services', function (Blueprint $table) {
                $cols = [];
                foreach (['result_downloaded_at', 'result_download_count', 'result_expires_at', 'result_purged_at'] as $col) {
                    if (Schema::hasColumn('public_services', $col)) {
                        $cols[] = $col;
                    }
                }
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};

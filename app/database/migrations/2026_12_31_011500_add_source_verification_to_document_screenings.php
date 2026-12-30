<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('document_screenings')) {
            return;
        }

        Schema::table('document_screenings', function (Blueprint $table) {
            if (! Schema::hasColumn('document_screenings', 'verifikasi_sumber_json')) {
                $table->json('verifikasi_sumber_json')->nullable()->after('keputusan_catatan');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('document_screenings')) {
            return;
        }

        Schema::table('document_screenings', function (Blueprint $table) {
            if (Schema::hasColumn('document_screenings', 'verifikasi_sumber_json')) {
                $table->dropColumn('verifikasi_sumber_json');
            }
        });
    }
};

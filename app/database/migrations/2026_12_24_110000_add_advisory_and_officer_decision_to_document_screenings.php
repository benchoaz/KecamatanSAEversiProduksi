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
            if (! Schema::hasColumn('document_screenings', 'kelengkapan_bukti')) {
                $table->json('kelengkapan_bukti')->nullable()->after('ekstraksi_json');
            }
            if (! Schema::hasColumn('document_screenings', 'ai_tokens_used')) {
                $table->unsignedInteger('ai_tokens_used')->nullable()->after('consensus_provider');
            }
            if (! Schema::hasColumn('document_screenings', 'keputusan_petugas')) {
                $table->string('keputusan_petugas', 32)->nullable()->index()->after('ai_tokens_used');
            }
            if (! Schema::hasColumn('document_screenings', 'keputusan_catatan')) {
                $table->text('keputusan_catatan')->nullable()->after('keputusan_petugas');
            }
            if (! Schema::hasColumn('document_screenings', 'keputusan_oleh')) {
                $table->unsignedBigInteger('keputusan_oleh')->nullable()->after('keputusan_catatan');
            }
            if (! Schema::hasColumn('document_screenings', 'keputusan_at')) {
                $table->timestamp('keputusan_at')->nullable()->after('keputusan_oleh');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('document_screenings')) {
            return;
        }

        Schema::table('document_screenings', function (Blueprint $table) {
            $cols = [];
            foreach ([
                'kelengkapan_bukti',
                'ai_tokens_used',
                'keputusan_petugas',
                'keputusan_catatan',
                'keputusan_oleh',
                'keputusan_at',
            ] as $col) {
                if (Schema::hasColumn('document_screenings', $col)) {
                    $cols[] = $col;
                }
            }
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};

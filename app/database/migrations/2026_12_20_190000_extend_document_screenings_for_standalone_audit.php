<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Extend document_screenings to support standalone forensic audits (nullable public_service_id)
        if (Schema::hasTable('document_screenings')) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement('ALTER TABLE document_screenings MODIFY public_service_id BIGINT UNSIGNED NULL');
            } elseif (DB::getDriverName() === 'pgsql') {
                DB::statement('ALTER TABLE document_screenings ALTER COLUMN public_service_id DROP NOT NULL');
            }

            Schema::table('document_screenings', function (Blueprint $table) {
                if (! Schema::hasColumn('document_screenings', 'uploaded_file_path')) {
                    $table->string('uploaded_file_path', 500)->nullable()->after('attachment_id');
                }
                if (! Schema::hasColumn('document_screenings', 'original_filename')) {
                    $table->string('original_filename', 255)->nullable()->after('uploaded_file_path');
                }
                if (! Schema::hasColumn('document_screenings', 'file_mime')) {
                    $table->string('file_mime', 100)->nullable()->after('original_filename');
                }
                if (! Schema::hasColumn('document_screenings', 'status_final')) {
                    $table->string('status_final', 32)->nullable()->index()->after('tingkat_kecurigaan');
                }
                if (! Schema::hasColumn('document_screenings', 'tipe_dokumen_fisik')) {
                    $table->string('tipe_dokumen_fisik', 32)->nullable()->after('bentuk_dokumen');
                }
                if (! Schema::hasColumn('document_screenings', 'lapisan0_json')) {
                    $table->json('lapisan0_json')->nullable()->after('result_json');
                }
                if (! Schema::hasColumn('document_screenings', 'forensik_json')) {
                    $table->json('forensik_json')->nullable()->after('lapisan0_json');
                }
                if (! Schema::hasColumn('document_screenings', 'ekstraksi_json')) {
                    $table->json('ekstraksi_json')->nullable()->after('forensik_json');
                }
                if (! Schema::hasColumn('document_screenings', 'consensus_used')) {
                    $table->boolean('consensus_used')->default(false)->after('ekstraksi_json');
                }
                if (! Schema::hasColumn('document_screenings', 'consensus_provider')) {
                    $table->string('consensus_provider', 50)->nullable()->after('consensus_used');
                }
            });
        }

        // 2. Optional AI 3 Consensus (Z.AI / Groq / OpenRouter) isolated encrypted credentials
        Schema::table('app_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('app_profiles', 'document_ai_consensus_provider')) {
                $table->string('document_ai_consensus_provider', 32)->default('none')->after('document_ai_extra_modes');
            }
            if (! Schema::hasColumn('app_profiles', 'document_ai_consensus_key')) {
                $table->text('document_ai_consensus_key')->nullable()->after('document_ai_consensus_provider');
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_profiles', function (Blueprint $table) {
            $cols = [];
            foreach (['document_ai_consensus_provider', 'document_ai_consensus_key'] as $col) {
                if (Schema::hasColumn('app_profiles', $col)) {
                    $cols[] = $col;
                }
            }
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        if (Schema::hasTable('document_screenings')) {
            Schema::table('document_screenings', function (Blueprint $table) {
                $cols = [];
                foreach ([
                    'uploaded_file_path',
                    'original_filename',
                    'file_mime',
                    'status_final',
                    'tipe_dokumen_fisik',
                    'lapisan0_json',
                    'forensik_json',
                    'ekstraksi_json',
                    'consensus_used',
                    'consensus_provider',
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
    }
};

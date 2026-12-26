<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $targets = [
            'berita' => [
                'idx_berita_status_published' => ['status', 'published_at'],
            ],
            'umkm' => [
                'idx_umkm_blast_rotation' => ['status', 'allow_social_promo', 'last_blasted_at'],
            ],
            'whatsapp_logs' => [
                'idx_walogs_phone_created' => ['phone', 'created_at'],
            ],
        ];

        foreach ($targets as $tableName => $indexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            foreach ($indexes as $indexName => $columns) {
                $ok = true;
                foreach ($columns as $col) {
                    if (! Schema::hasColumn($tableName, $col)) {
                        $ok = false;
                        break;
                    }
                }
                if (! $ok) {
                    continue;
                }

                $exists = DB::select("SHOW INDEX FROM `{$tableName}` WHERE Key_name = ?", [$indexName]);
                if (empty($exists)) {
                    Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName) {
                        $table->index($columns, $indexName);
                    });
                }
            }
        }
    }

    public function down(): void
    {
        $targets = [
            'berita' => ['idx_berita_status_published'],
            'umkm' => ['idx_umkm_blast_rotation'],
            'whatsapp_logs' => ['idx_walogs_phone_created'],
        ];

        foreach ($targets as $tableName => $indexNames) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            foreach ($indexNames as $indexName) {
                $exists = DB::select("SHOW INDEX FROM `{$tableName}` WHERE Key_name = ?", [$indexName]);
                if (! empty($exists)) {
                    Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                        $table->dropIndex($indexName);
                    });
                }
            }
        }
    }
};

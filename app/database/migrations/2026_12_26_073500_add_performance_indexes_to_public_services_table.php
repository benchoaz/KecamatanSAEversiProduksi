<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('public_services')) {
            return;
        }

        $indexes = [
            'idx_ps_tracking_code' => ['tracking_code'],
            'idx_ps_whatsapp_suffix' => ['whatsapp_suffix'],
            'idx_ps_status_cat_created' => ['status', 'category', 'created_at'],
        ];

        foreach ($indexes as $name => $columns) {
            $allColumnsExist = true;
            foreach ($columns as $col) {
                if (! Schema::hasColumn('public_services', $col)) {
                    $allColumnsExist = false;
                    break;
                }
            }
            if (! $allColumnsExist) {
                continue;
            }

            $exists = DB::select('SHOW INDEX FROM public_services WHERE Key_name = ?', [$name]);
            if (empty($exists)) {
                Schema::table('public_services', function (Blueprint $table) use ($columns, $name) {
                    $table->index($columns, $name);
                });
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('public_services')) {
            return;
        }

        foreach (['idx_ps_tracking_code', 'idx_ps_whatsapp_suffix', 'idx_ps_status_cat_created'] as $name) {
            $exists = DB::select('SHOW INDEX FROM public_services WHERE Key_name = ?', [$name]);
            if (! empty($exists)) {
                Schema::table('public_services', function (Blueprint $table) use ($name) {
                    $table->dropIndex($name);
                });
            }
        }
    }
};

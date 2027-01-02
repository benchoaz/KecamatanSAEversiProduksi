<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('umkm') || ! Schema::hasColumn('umkm', 'source')) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE `umkm` MODIFY COLUMN `source` ENUM('admin', 'self-service', 'whatsapp') NOT NULL DEFAULT 'self-service'");
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('umkm') || ! Schema::hasColumn('umkm', 'source')) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::table('umkm')->where('source', 'whatsapp')->update(['source' => 'admin']);
            DB::statement("ALTER TABLE `umkm` MODIFY COLUMN `source` ENUM('admin', 'self-service') NOT NULL DEFAULT 'self-service'");
        }
    }
};

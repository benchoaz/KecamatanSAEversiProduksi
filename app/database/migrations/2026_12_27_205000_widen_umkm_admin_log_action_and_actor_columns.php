<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('umkm_admin_log')) {
            return;
        }

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE `umkm_admin_log` MODIFY COLUMN `action` VARCHAR(50) NOT NULL DEFAULT 'verify'");
            DB::statement("ALTER TABLE `umkm_admin_log` MODIFY COLUMN `actor` VARCHAR(100) NOT NULL DEFAULT 'system'");
        }
    }

    public function down(): void
    {
        // Keep widened VARCHAR columns on rollback to avoid truncating audit logs.
    }
};

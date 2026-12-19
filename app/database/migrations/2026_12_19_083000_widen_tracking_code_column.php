<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('public_services') && Schema::hasColumn('public_services', 'tracking_code')) {
            DB::statement('ALTER TABLE `public_services` MODIFY `tracking_code` VARCHAR(16) NULL');
        }
    }

    public function down(): void
    {
        // Keep widened column on rollback to avoid truncating 8-character tracking codes.
    }
};

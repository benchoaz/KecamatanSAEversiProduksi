<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('umkm')) {
            return;
        }

        Schema::table('umkm', function (Blueprint $table) {
            if (! Schema::hasColumn('umkm', 'instagram_handle')) {
                $table->string('instagram_handle', 64)->nullable()->after('tiktok_url');
            }
            if (! Schema::hasColumn('umkm', 'tiktok_handle')) {
                $table->string('tiktok_handle', 64)->nullable()->after('instagram_handle');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('umkm')) {
            return;
        }

        Schema::table('umkm', function (Blueprint $table) {
            $drop = [];
            if (Schema::hasColumn('umkm', 'instagram_handle')) {
                $drop[] = 'instagram_handle';
            }
            if (Schema::hasColumn('umkm', 'tiktok_handle')) {
                $drop[] = 'tiktok_handle';
            }
            if (! empty($drop)) {
                $table->dropColumn($drop);
            }
        });
    }
};

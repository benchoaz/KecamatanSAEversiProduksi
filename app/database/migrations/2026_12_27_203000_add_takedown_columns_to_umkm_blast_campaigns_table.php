<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('umkm_blast_campaigns')) {
            return;
        }

        Schema::table('umkm_blast_campaigns', function (Blueprint $table) {
            if (! Schema::hasColumn('umkm_blast_campaigns', 'withdrawn_at')) {
                $table->timestamp('withdrawn_at')->nullable()->after('approved_at');
            }
            if (! Schema::hasColumn('umkm_blast_campaigns', 'withdrawn_by')) {
                $table->string('withdrawn_by', 100)->nullable()->after('withdrawn_at');
            }
            if (! Schema::hasColumn('umkm_blast_campaigns', 'withdrawn_reason')) {
                $table->string('withdrawn_reason', 255)->nullable()->after('withdrawn_by');
            }
            if (! Schema::hasColumn('umkm_blast_campaigns', 'takedown_completed_at')) {
                $table->timestamp('takedown_completed_at')->nullable()->after('withdrawn_reason');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('umkm_blast_campaigns')) {
            return;
        }

        Schema::table('umkm_blast_campaigns', function (Blueprint $table) {
            foreach (['takedown_completed_at', 'withdrawn_reason', 'withdrawn_by', 'withdrawn_at'] as $col) {
                if (Schema::hasColumn('umkm_blast_campaigns', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

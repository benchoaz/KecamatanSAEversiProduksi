<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('document_screenings') && ! Schema::hasColumn('document_screenings', 'bundle_key')) {
            Schema::table('document_screenings', function (Blueprint $table) {
                $table->string('bundle_key', 48)->nullable()->index()->after('attachment_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('document_screenings') && Schema::hasColumn('document_screenings', 'bundle_key')) {
            Schema::table('document_screenings', function (Blueprint $table) {
                $table->dropIndex(['bundle_key']);
                $table->dropColumn('bundle_key');
            });
        }
    }
};

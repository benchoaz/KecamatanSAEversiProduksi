<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wa_complaint_message_links')) {
            Schema::create('wa_complaint_message_links', function (Blueprint $table) {
                $table->id();
                $table->string('wa_message_id', 120)->index();
                $table->string('phone', 25)->index();
                $table->string('actor_type', 20)->default('operator'); // operator | partner
                $table->foreignId('public_service_id')->constrained('public_services')->cascadeOnDelete();
                $table->unsignedBigInteger('disposition_id')->nullable()->index();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['phone', 'actor_type', 'created_at'], 'wa_cmp_links_phone_actor_idx');
            });
        }

        Schema::table('app_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('app_profiles', 'complaint_ai_provider')) {
                $table->string('complaint_ai_provider', 30)->nullable()->after('umkm_ai_provider');
            }
            if (! Schema::hasColumn('app_profiles', 'complaint_ai_key')) {
                $table->text('complaint_ai_key')->nullable()->after('complaint_ai_provider');
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_profiles', function (Blueprint $table) {
            foreach (['complaint_ai_key', 'complaint_ai_provider'] as $col) {
                if (Schema::hasColumn('app_profiles', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('wa_complaint_message_links');
    }
};

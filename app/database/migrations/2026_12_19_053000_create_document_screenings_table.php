<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('document_screenings')) {
            Schema::create('document_screenings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('public_service_id')
                    ->constrained('public_services')
                    ->cascadeOnDelete();
                $table->foreignId('attachment_id')
                    ->nullable()
                    ->constrained('public_service_attachments')
                    ->nullOnDelete();
                $table->foreignId('screened_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->string('provider', 50);
                $table->string('model_used', 100)->nullable();
                $table->unsignedTinyInteger('attachments_count')->default(1);
                $table->json('input_context')->nullable();
                $table->string('jenis_dokumen', 255)->nullable();
                $table->string('bentuk_dokumen', 32)->nullable();
                $table->string('tingkat_kecurigaan', 16)->index();
                $table->unsignedTinyInteger('skor')->default(0);
                $table->unsignedTinyInteger('keyakinan')->default(0);
                $table->text('ringkasan')->nullable();
                $table->json('result_json');
                $table->timestamps();
            });
        }

        Schema::table('public_service_attachments', function (Blueprint $table) {
            if (! Schema::hasColumn('public_service_attachments', 'ai_suspicion_level')) {
                $table->string('ai_suspicion_level', 16)->nullable()->after('ai_status');
            }
            if (! Schema::hasColumn('public_service_attachments', 'ai_score')) {
                $table->unsignedTinyInteger('ai_score')->nullable()->after('ai_suspicion_level');
            }
            if (! Schema::hasColumn('public_service_attachments', 'ai_confidence')) {
                $table->unsignedTinyInteger('ai_confidence')->nullable()->after('ai_score');
            }
            if (! Schema::hasColumn('public_service_attachments', 'ai_screening_json')) {
                $table->json('ai_screening_json')->nullable()->after('ai_confidence');
            }
        });

        Schema::table('app_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('app_profiles', 'document_ai_extra_modes')) {
                $table->text('document_ai_extra_modes')->nullable()->after('validation_sop_text');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_screenings');

        Schema::table('public_service_attachments', function (Blueprint $table) {
            $cols = [];
            foreach (['ai_suspicion_level', 'ai_score', 'ai_confidence', 'ai_screening_json'] as $col) {
                if (Schema::hasColumn('public_service_attachments', $col)) {
                    $cols[] = $col;
                }
            }
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('app_profiles', function (Blueprint $table) {
            if (Schema::hasColumn('app_profiles', 'document_ai_extra_modes')) {
                $table->dropColumn('document_ai_extra_modes');
            }
        });
    }
};

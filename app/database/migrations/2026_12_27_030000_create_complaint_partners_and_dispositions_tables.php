<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('complaint_partners')) {
            Schema::create('complaint_partners', function (Blueprint $table) {
                $table->id();
                $table->string('role_type', 50)->index(); // kades, polsek, koramil, puskesmas, bidan_desa, kua, diknas, mui, atau custom
                $table->string('role_label', 100);
                $table->string('name', 120);
                $table->string('institution_name', 150);
                $table->foreignId('desa_id')->nullable()->constrained('desa')->nullOnDelete();
                $table->string('whatsapp_number', 25);
                $table->string('secondary_whatsapp', 25)->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('working_hours_only')->default(false);
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['is_active', 'role_type']);
            });
        }

        if (! Schema::hasTable('complaint_dispositions')) {
            Schema::create('complaint_dispositions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('public_service_id')->constrained('public_services')->cascadeOnDelete();
                $table->foreignId('complaint_partner_id')->nullable()->constrained('complaint_partners')->nullOnDelete();
                $table->string('dispatch_code', 12)->unique();
                $table->string('partner_wa_message_id', 120)->nullable()->index();
                $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('instruction_note')->nullable();
                $table->boolean('hide_reporter_identity')->default(false);
                $table->string('status', 30)->default('dikirim'); // dikirim, diterima, diproses, selesai, ditolak
                $table->text('raw_partner_input')->nullable();
                $table->text('partner_response')->nullable();
                $table->string('partner_evidence_path', 255)->nullable();
                $table->string('partner_evidence_sha256', 64)->nullable();
                $table->timestamp('dispatched_at')->useCurrent();
                $table->timestamp('acknowledged_at')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamp('reminded_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'dispatched_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_dispositions');
        Schema::dropIfExists('complaint_partners');
    }
};

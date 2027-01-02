<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('agendas')) {
            Schema::create('agendas', function (Blueprint $table) {
                $table->id();
                $table->string('title', 180);
                $table->string('slug', 200)->unique();
                $table->string('category', 40)->default('kegiatan');
                $table->text('description')->nullable();
                $table->date('agenda_date');
                $table->time('start_time');
                $table->time('end_time')->nullable();
                $table->string('location', 180);
                $table->string('organizer', 120)->nullable();
                $table->boolean('is_public')->default(true);
                $table->string('status', 20)->default('scheduled');
                $table->string('source_channel', 20)->default('web');

                // Kesiapan integrasi Tahap 2 (Peminjaman Fasilitas)
                $table->string('facility_slug', 140)->nullable();
                $table->unsignedBigInteger('facility_id')->nullable()->index();
                $table->boolean('blocks_facility_slot')->default(false);
                $table->unsignedBigInteger('facility_booking_id')->nullable()->index();

                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['is_public', 'status', 'agenda_date', 'start_time'], 'idx_agendas_public_schedule');
                $table->index('agenda_date', 'idx_agendas_date');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('agendas');
    }
};

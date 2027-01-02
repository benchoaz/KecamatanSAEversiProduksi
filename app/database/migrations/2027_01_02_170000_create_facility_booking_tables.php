<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('facilities')) {
            Schema::create('facilities', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('slug', 140)->unique();
                $table->string('category', 40)->default('lainnya');
                $table->text('description')->nullable();
                $table->string('location_detail', 255)->nullable();
                $table->unsignedInteger('capacity')->nullable();
                $table->string('cover_image_path', 255)->nullable();
                $table->json('gallery_images')->nullable();
                $table->time('open_time')->default('08:00:00');
                $table->time('close_time')->default('21:00:00');
                $table->boolean('allow_night_slot')->default(true);
                $table->unsignedSmallInteger('buffer_minutes')->default(60);
                $table->unsignedSmallInteger('min_lead_days')->default(2);
                $table->unsignedSmallInteger('max_advance_days')->default(60);
                $table->unsignedSmallInteger('max_duration_days')->default(1);
                $table->boolean('require_letter')->default(true);
                $table->json('amenities')->nullable();
                $table->text('rules_text')->nullable();
                $table->string('status', 20)->default('aktif')->index();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('facility_bookings')) {
            Schema::create('facility_bookings', function (Blueprint $table) {
                $table->id();
                $table->char('uuid', 36)->unique();
                $table->string('booking_code', 24)->unique();
                $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
                $table->string('booking_type', 20)->default('public_request');
                $table->string('source_channel', 20)->default('web');
                $table->string('status', 24)->default('pending');
                $table->dateTime('start_at');
                $table->dateTime('end_at');
                $table->dateTime('effective_end_at');
                $table->string('applicant_type', 30)->default('perorangan');
                $table->string('applicant_name', 120);
                $table->string('organization_name', 150)->nullable();
                $table->string('applicant_phone', 25)->index();
                $table->foreignId('desa_id')->nullable()->constrained('desa')->nullOnDelete();
                $table->string('outside_region_label', 120)->nullable();
                $table->string('event_title', 180);
                $table->string('event_category', 60)->nullable();
                $table->unsignedInteger('estimated_attendees')->nullable();
                $table->json('requested_amenities')->nullable();
                $table->text('event_notes')->nullable();
                $table->string('letter_file_path', 255)->nullable();
                $table->boolean('is_public_activity')->default(true);
                $table->timestamp('agreed_rules_at')->nullable();
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->text('decision_note')->nullable();
                $table->text('post_event_note')->nullable();
                $table->timestamp('reminded_h1_at')->nullable();
                $table->timestamps();

                $table->index(['facility_id', 'status', 'start_at', 'effective_end_at'], 'idx_facility_overlap');
            });
        }

        if (! Schema::hasTable('facility_booking_logs')) {
            Schema::create('facility_booking_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('facility_booking_id')->constrained('facility_bookings')->cascadeOnDelete();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('actor_label', 80);
                $table->string('action', 30);
                $table->string('from_status', 24)->nullable();
                $table->string('to_status', 24);
                $table->text('note')->nullable();
                $table->json('meta')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_booking_logs');
        Schema::dropIfExists('facility_bookings');
        Schema::dropIfExists('facilities');
    }
};

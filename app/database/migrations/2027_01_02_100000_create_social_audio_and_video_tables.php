<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('social_audio_tracks')) {
            Schema::create('social_audio_tracks', function (Blueprint $table) {
                $table->id();
                $table->string('title', 120);
                $table->string('slug', 140)->unique();
                $table->string('file_path', 255);
                $table->string('mime_type', 64)->default('audio/mpeg');
                $table->unsignedBigInteger('size_bytes')->default(0);
                $table->decimal('duration_sec', 6, 2)->nullable();
                $table->unsignedSmallInteger('bpm')->nullable();
                $table->string('mood_category', 40)->default('upbeat_liputan');
                $table->string('domain_scope', 20)->default('all'); // all | berita | umkm
                $table->decimal('default_volume_db', 4, 1)->default(-14.0);
                $table->string('license_source', 120);
                $table->string('license_note', 255)->nullable();
                $table->boolean('is_default_mode_a')->default(false);
                $table->boolean('is_default_mode_b')->default(false);
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('uploaded_by')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['is_active', 'domain_scope', 'mood_category'], 'sat_active_scope_mood_idx');
            });
        }

        if (! Schema::hasTable('social_voice_profiles')) {
            Schema::create('social_voice_profiles', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('slug', 120)->unique();
                $table->string('provider', 32)->default('gemini_tts');
                $table->string('voice_name', 64);
                $table->string('gender_hint', 16)->nullable(); // wanita | pria | netral
                $table->string('domain_scope', 20)->default('all'); // all | berita | umkm
                $table->text('style_instruction');
                $table->decimal('speaking_rate', 3, 2)->default(1.00);
                $table->string('sample_preview_path', 255)->nullable();
                $table->boolean('is_default_berita')->default(false);
                $table->boolean('is_default_umkm')->default(false);
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['is_active', 'domain_scope', 'sort_order'], 'svp_active_scope_order_idx');
            });
        }

        if (! Schema::hasTable('social_video_renders')) {
            Schema::create('social_video_renders', function (Blueprint $table) {
                $table->id();
                $table->string('renderable_type', 120);
                $table->unsignedBigInteger('renderable_id');
                $table->string('mode', 32)->default('montage_beat'); // montage_beat | editorial_vo | raw_overlay
                $table->string('status', 32)->default('queued'); // queued | rendering | ready | failed
                $table->json('timeline_json')->nullable();
                $table->string('bgm_preset', 64)->nullable();
                $table->unsignedBigInteger('audio_track_id')->nullable();
                $table->string('voice_source', 24)->default('none'); // none | gemini_tts | mic_record | upload
                $table->unsignedBigInteger('voice_profile_id')->nullable();
                $table->string('output_video_path', 255)->nullable();
                $table->string('cover_image_path', 255)->nullable();
                $table->decimal('duration_sec', 5, 2)->nullable();
                $table->unsignedBigInteger('size_bytes')->nullable();
                $table->decimal('lufs_measured', 5, 2)->nullable();
                $table->boolean('faststart_verified')->default(false);
                $table->text('error_message')->nullable();
                $table->unsignedBigInteger('requested_by')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('delete_after_at')->nullable();
                $table->timestamps();

                $table->index(['renderable_type', 'renderable_id', 'status'], 'svr_morph_status_idx');
                $table->index(['status', 'delete_after_at'], 'svr_status_delete_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('social_video_renders');
        Schema::dropIfExists('social_voice_profiles');
        Schema::dropIfExists('social_audio_tracks');
    }
};

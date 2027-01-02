<?php

/*
|--------------------------------------------------------------------------
| Unified Short-Video & Dynamic Audio Studio Configuration
|--------------------------------------------------------------------------
| Berisi guardrail teknis render, katalog voice teknis Gemini TTS, serta
| kategori mood awal. Daftar soundtrack (BGM) dan profil suara (VO) aktual
| disimpan 100% dinamis di tabel `social_audio_tracks` dan
| `social_voice_profiles` agar dapat dikelola admin tanpa deploy kode.
*/

return [
    'enabled' => true,

    'queue_name' => 'video_render',

    // Output portrait 9:16 ramah RAM di container kecamatan-video-worker (448 MiB)
    'output' => [
        'width' => 720,
        'height' => 1280,
        'fps_montage' => 24,
        'fps_raw' => 30,
        'max_photos' => 12,
        'max_clips' => 2,
        'max_duration_sec' => 30,
        'min_duration_sec' => 6,
        'max_size_bytes' => 25 * 1024 * 1024,
        'wa_max_bytes' => 15_500_000,
        'render_timeout_sec' => 130,
        'max_input_px' => 1440,
    ],

    // Guardrails upload audio kustom (soundtrack BGM & voice over eksternal)
    'audio' => [
        'max_upload_mb' => 10,
        'max_bgm_duration_sec' => 240,
        'min_bgm_duration_sec' => 10,
        'target_lufs' => -16.0,
        'true_peak_db' => -1.0,
        'default_bgm_volume_db_mode_a' => -14.0,
        'default_bgm_volume_db_with_vo' => -18.0,
        'default_fade_out_sec' => 1.5,
        'allowed_extensions' => ['mp3', 'wav', 'm4a', 'ogg', 'webm', 'opus'],
        'allowed_mimes' => [
            'audio/mpeg',
            'audio/mp3',
            'audio/wav',
            'audio/x-wav',
            'audio/wave',
            'audio/mp4',
            'audio/x-m4a',
            'audio/m4a',
            'audio/aac',
            'audio/ogg',
            'application/ogg',
            'audio/opus',
            'audio/webm',
            'video/webm',
        ],
    ],

    // Model Gemini TTS (hanya memakai kunci AI Studio UMKM/Medsos yang terisolasi)
    'tts_model' => env('SOCIAL_TTS_MODEL', env('UMKM_TTS_MODEL', 'gemini-2.5-flash-preview-tts')),

    // Katalog teknis voice Gemini TTS yang dapat dipilih Admin saat membuat/edit SocialVoiceProfile
    'gemini_tts_voices' => [
        'Aoede' => [
            'label' => 'Aoede — Hangat & Ekspresif',
            'gender' => 'wanita',
            'character' => 'Cocok untuk promosi kuliner, produk harian, & liputan ramah.',
        ],
        'Kore' => [
            'label' => 'Kore — Jelas & Lugas',
            'gender' => 'wanita',
            'character' => 'Cocok untuk pembawa berita, info layanan publik, & edukasi.',
        ],
        'Charon' => [
            'label' => 'Charon — Tenang & Berwibawa',
            'gender' => 'pria',
            'character' => 'Cocok untuk narasi resmi pemerintahan, seremonial, & jasa.',
        ],
        'Puck' => [
            'label' => 'Puck — Enerjik & Muda',
            'gender' => 'pria',
            'character' => 'Cocok untuk promo cepat, bazar, festival, & konten TikTok dinamis.',
        ],
        'Fenrir' => [
            'label' => 'Fenrir — Tegas & Mantap',
            'gender' => 'pria',
            'character' => 'Cocok untuk berita lapangan, pengumuman penting, & sorotan kegiatan.',
        ],
        'Leda' => [
            'label' => 'Leda — Ramah & Lembut',
            'gender' => 'wanita',
            'character' => 'Cocok untuk profil desa, kerajinan, kisah warga, & sosial.',
        ],
        'Orus' => [
            'label' => 'Orus — Formal & Bersahaja',
            'gender' => 'pria',
            'character' => 'Cocok untuk laporan pembangunan, monev, & ringkasan mingguan.',
        ],
        'Zephyr' => [
            'label' => 'Zephyr — Cerah & Ringan',
            'gender' => 'wanita',
            'character' => 'Cocok untuk showcase UMKM, wisata lokal, & info santai.',
        ],
    ],

    // Kategori mood soundtrack awal (extensible)
    'mood_categories' => [
        'upbeat_liputan' => 'Upbeat Liputan / Kegiatan',
        'resmi_pemerintahan' => 'Resmi / Pemerintahan',
        'hangat_umkm' => 'Hangat / Profil & Jasa',
        'ceria_kuliner' => 'Ceria / Kuliner & Bazar',
        'haru_sosial' => 'Tenang / Sosial & Edukasi',
        'custom_event' => 'Acara Khusus / Jingle',
    ],

    // Tema visual default (dapat di-override dinamis oleh tema appProfile)
    'theme' => [
        'primary_hex' => '#0B3B2E',
        'accent_hex' => '#D4A72C',
        'dark_hex' => '#101816',
    ],
];

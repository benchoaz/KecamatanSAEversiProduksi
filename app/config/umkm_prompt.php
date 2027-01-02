<?php

/*
|--------------------------------------------------------------------------
| UMKM Prompt Studio (Prompt Generator Foto & Video Produk)
|--------------------------------------------------------------------------
| Prompt dirakit di server (tanpa render AI), lalu disalin operator ke
| aplikasi AI di luar sistem. Nama aplikasi, URL, dan batas karakter
| sering berubah: ubah di sini, jangan di kode.
*/

return [
    'enabled' => env('UMKM_PROMPT_ENABLED', true),

    // Kuota harian tombol "Sempurnakan dengan AI" (memakai API key AI Promosi UMKM terisolasi).
    'ai_daily_quota' => (int) env('UMKM_PROMPT_AI_DAILY_QUOTA', 100),
    'ai_timeout_seconds' => 20,
    'history_limit' => 5,

    'engines' => [
        'seedance' => [
            'label' => 'Dreamina (Seedance 2.0 / Seedream 4.0)',
            'vendor' => 'CapCut / ByteDance',
            'url' => 'https://dreamina.capcut.com/',
            'image' => true,
            'video' => true,
            'negative_separate' => false,
            'max_chars' => 1500,
            'note' => 'Kuat untuk video produk (@Image1) & foto kemasan tajam (Seedream 4.0). Login akun CapCut/TikTok/Google.',
            'steps' => [
                'image' => [
                    'Unduh foto acuan produk di atas.',
                    'Buka Dreamina, pilih menu AI Image, lalu unggah foto acuan sebagai referensi.',
                    'Tempel prompt, pilih rasio yang sama dengan pilihan Anda, lalu klik Generate.',
                    'Pilih hasil yang label kemasannya paling mirip aslinya, lalu unduh.',
                ],
                'video' => [
                    'Unduh foto acuan produk di atas.',
                    'Buka Dreamina, pilih menu AI Video, lalu mode Image to Video. Unggah foto acuan sebagai frame pertama.',
                    'Tempel prompt, atur rasio dan durasi sesuai pilihan Anda, lalu klik Generate.',
                    'Periksa apakah label kemasan tetap terbaca. Jika berubah, generate ulang atau ganti variasi prompt.',
                    'Unduh video MP4 (maksimal 20 MB) untuk diunggah di Langkah 3.',
                ],
            ],
        ],
        'kling' => [
            'label' => 'Kling AI (2.1 / 3.x)',
            'vendor' => 'Kuaishou',
            'url' => 'https://app.klingai.com/',
            'image' => true,
            'video' => true,
            'negative_separate' => true,
            'max_chars' => 2000,
            'note' => 'Gerakan kamera, interaksi tangan & efek fisik (uap, embun, kain) paling realistis. Punya kolom Negative Prompt.',
            'steps' => [
                'image' => [
                    'Unduh foto acuan produk di atas.',
                    'Buka Kling AI, pilih AI Images, lalu unggah foto acuan sebagai referensi.',
                    'Tempel prompt ke kolom Prompt dan negative prompt ke kolom Negative Prompt.',
                    'Pilih rasio sesuai pilihan Anda, Generate, lalu unduh hasil terbaik.',
                ],
                'video' => [
                    'Unduh foto acuan produk di atas.',
                    'Buka Kling AI, pilih AI Videos, lalu Image to Video. Unggah foto acuan.',
                    'Tempel prompt ke kolom Prompt dan negative prompt ke kolom Negative Prompt.',
                    'Atur durasi dan rasio sesuai pilihan Anda, lalu Generate.',
                    'Unduh video MP4 (maksimal 20 MB) untuk diunggah di Langkah 3.',
                ],
            ],
        ],
        'veo' => [
            'label' => 'Google Flow (Veo 3.1)',
            'vendor' => 'Google',
            'url' => 'https://labs.google/fx/tools/flow',
            'image' => false,
            'video' => true,
            'negative_separate' => false,
            'max_chars' => 1800,
            'note' => 'Video sinematik dengan audio natif sinkron (musik/ASMR). Login akun Google.',
            'steps' => [
                'video' => [
                    'Unduh foto acuan produk di atas.',
                    'Buka Google Flow, buat proyek baru, pilih mode Frames to Video lalu unggah foto acuan sebagai frame awal.',
                    'Tempel prompt, pilih rasio sesuai pilihan Anda, lalu buat video.',
                    'Periksa label kemasan dan suara. Jika kurang pas, buat ulang dengan variasi prompt lain.',
                    'Unduh video MP4 (maksimal 20 MB) untuk diunggah di Langkah 3.',
                ],
            ],
        ],
        'nano_banana' => [
            'label' => 'Gemini (Nano Banana Pro)',
            'vendor' => 'Google',
            'url' => 'https://gemini.google.com/',
            'image' => true,
            'video' => false,
            'negative_separate' => false,
            'max_chars' => 1500,
            'note' => 'Paling rapi mengganti latar & cahaya foto tanpa mengubah tulisan di kemasan. Mendukung perbaikan lewat chat.',
            'steps' => [
                'image' => [
                    'Unduh foto acuan produk di atas.',
                    'Buka Gemini, pilih fitur buat/edit gambar, lalu lampirkan foto acuan.',
                    'Tempel prompt dan kirim.',
                    'Jika ada bagian yang berubah, balas dengan perintah singkat, misalnya: "kembalikan tulisan label seperti foto asli".',
                    'Unduh gambar untuk diunggah di Langkah 3.',
                ],
            ],
        ],
        'sora' => [
            'label' => 'OpenAI Sora 2',
            'vendor' => 'OpenAI',
            'url' => 'https://sora.chatgpt.com/',
            'image' => false,
            'video' => true,
            'negative_separate' => false,
            'max_chars' => 1800,
            'note' => 'Sangat kuat di fisika nyata (cairan, uap, berat benda, pantulan kaca). Login akun ChatGPT.',
            'steps' => [
                'video' => [
                    'Unduh foto acuan produk di atas.',
                    'Buka Sora 2, lampirkan foto acuan sebagai frame awal (Image to Video).',
                    'Tempel prompt, pilih rasio dan durasi sesuai pilihan Anda, lalu Generate.',
                    'Periksa label kemasan dan kelancaran gerakan. Unduh MP4 untuk Langkah 3.',
                ],
            ],
        ],
        'wan' => [
            'label' => 'Wan AI (Wan 2.2 / 2.6)',
            'vendor' => 'Alibaba / Open Weights',
            'url' => 'https://wan.video/',
            'image' => true,
            'video' => true,
            'negative_separate' => true,
            'max_chars' => 1800,
            'note' => 'Ramah kuota gratis/hemat dengan struktur prompt terpisah koma & kolom Negative Prompt.',
            'steps' => [
                'image' => [
                    'Unduh foto acuan produk di atas.',
                    'Buka Wan AI (atau platform penyedia Wan 2.2/2.6), pilih Image Generation & unggah foto referensi.',
                    'Tempel prompt ke kolom Prompt dan negative prompt ke kolom Negative Prompt.',
                    'Unduh hasil terbaik untuk Langkah 3.',
                ],
                'video' => [
                    'Unduh foto acuan produk di atas.',
                    'Buka Wan AI, pilih Image to Video lalu unggah foto acuan sebagai frame pertama.',
                    'Tempel prompt dan negative prompt, atur rasio & durasi, lalu Generate.',
                    'Unduh MP4 (maks. 20 MB) untuk Langkah 3.',
                ],
            ],
        ],
        'generic' => [
            'label' => 'Aplikasi AI lain',
            'vendor' => 'Meta AI, ChatGPT, Runway, CapCut, dll.',
            'url' => null,
            'image' => true,
            'video' => true,
            'negative_separate' => true,
            'max_chars' => 2000,
            'note' => 'Format umum berlabel (Subjek, Latar, Cahaya, Kamera). Cocok untuk hampir semua aplikasi.',
            'steps' => [
                'image' => [
                    'Unduh foto acuan produk di atas.',
                    'Buka aplikasi AI pilihan Anda dan unggah foto acuan sebagai referensi (bukan hanya teks).',
                    'Tempel prompt. Jika ada kolom Negative Prompt, tempel juga negative prompt.',
                    'Unduh hasil yang paling mirip produk asli.',
                ],
                'video' => [
                    'Unduh foto acuan produk di atas.',
                    'Buka aplikasi AI pilihan Anda, pilih mode Image to Video, lalu unggah foto acuan.',
                    'Tempel prompt. Jika ada kolom Negative Prompt, tempel juga negative prompt.',
                    'Unduh video MP4 (maksimal 20 MB) untuk diunggah di Langkah 3.',
                ],
            ],
        ],
    ],

    // Kata klise yang tidak menambah informasi visual (anti-slop).
    'banned_words' => [
        'stunning', 'masterpiece', 'epic', 'best quality', 'high quality', 'ultra realistic',
        'ultra-realistic', 'hyper realistic', 'hyperrealistic', '8k', '16k', 'award-winning',
        'award winning', 'trending on artstation', 'breathtaking', 'mind-blowing', 'amazing',
        'beautiful', 'gorgeous', 'perfect', 'insanely detailed', 'octane render', 'unreal engine',
    ],

    // Klaim yang tidak boleh muncul di prompt visual (regulasi & kejujuran).
    'claim_words' => [
        'halal', 'bpom', 'pirt', 'p-irt', 'sni', 'certified', 'certificate', 'discount', 'diskon',
        'promo price', 'sale', '% off', 'free shipping', 'gratis ongkir', 'testimonial', 'doctor',
        'dokter', 'cure', 'cures', 'heals', 'menyembuhkan', 'best seller', 'no.1', 'number one',
    ],

    // Studio Voice Over & Text Overlay Video (Tahap 1 & Tahap 2)
    'video_studio' => [
        'enabled' => env('UMKM_VIDEO_STUDIO_ENABLED', true),
        'tts_model' => env('UMKM_TTS_MODEL', 'gemini-2.5-flash-preview-tts'),
        'queue_name' => 'video_render',
        'max_duration_sec' => 20,
        'output_width' => 720,
        'output_height' => 1280,
        'render_timeout_sec' => 90,
        'tts_voices' => [
            'ceria_kuliner' => [
                'label' => 'Ceria & Menggugah (Kuliner)',
                'voice_name' => 'Aoede',
                'direction' => 'Bacakan dengan nada ceria, hangat, bersemangat, dan menggugah selera dalam Bahasa Indonesia alami:',
            ],
            'ramah_jelas' => [
                'label' => 'Ramah & Jelas (Produk Harian)',
                'voice_name' => 'Kore',
                'direction' => 'Bacakan dengan nada ramah, tempo sedang, dan artikulasi sangat jelas dalam Bahasa Indonesia alami:',
            ],
            'tegas_percaya' => [
                'label' => 'Tegas & Terpercaya (Jasa / Kerajinan)',
                'voice_name' => 'Charon',
                'direction' => 'Bacakan dengan nada profesional, mantap, dan meyakinkan dalam Bahasa Indonesia alami:',
            ],
        ],
        'text_styles' => [
            'besuk_emerald' => 'Khas Daerah (Emerald & Emas)',
            'kuliner_warm' => 'Kuliner Hangat (Gelap Kontras)',
            'minimal_clean' => 'Minimalis Bersih (Putih)',
        ],
    ],
];

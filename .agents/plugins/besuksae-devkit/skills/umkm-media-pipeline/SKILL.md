---
name: umkm-media-pipeline
description: >-
  Runbook untuk mengembangkan, menguji, dan men-debug pipeline Promosi & Blasting UMKM
  (Poster Carousel Anti-Banner Kaku, Prompt 5-Angle, Gemini TTS Voice-Over PCM-ke-WAV,
  FFmpeg Video Overlay di queue video_render, distribusi Meta Graph API v21.0 FB/IG,
  TikTok Open API v2, dan Takedown Promosi). Gunakan skill ini saat menyentuh fitur
  Studio UMKM, blasting medsos, voice over, atau video render UMKM.
---

# UMKM Media Studio & Social Distribution Pipeline

Skill ini memandu pengembangan dan pemecahan masalah pada ekosistem promosi otomatis UMKM Kecamatan Besuk.

## Peta Service Utama (`app/app/Services/`)

- **Prompt & AI Copywriting**:
  - `UmkmPromptGeneratorService.php` & `UmkmFiveAnglePromptService.php` (konfigurasi di `app/config/umkm_prompt.php`).
  - `UmkmMarketingAiService.php` & `UmkmHashtagService.php`.
- **Visual & Video Studio**:
  - `UmkmPhotoStudioService.php` & `UmkmPosterService.php` (font di `app/Services/Fonts/PlusJakartaSans-*.ttf`).
  - `UmkmVoiceOverService.php`: Sintesis suara Bahasa Indonesia via Gemini TTS (`gemini-2.5-flash-preview-tts`, API key terisolasi `AppProfile::first()->umkm_ai_key`), mengonversi PCM 24kHz 16-bit mono mentah menjadi file `.wav` murni di PHP.
  - `UmkmVideoOverlayService.php` & `UmkmVideoRenderService.php`: Merender video MP4 + 3 slot teks overlay (Hook ≤ 42 char, Info ≤ 48 char, CTA) + mixing audio VO menggunakan FFmpeg.
- **Distribusi & Penarikan (Takedown)**:
  - `UmkmBlastingService.php` & `UmkmTakedownService.php`.
  - `SocialMedia/MetaGraphService.php` (Graph API `v21.0` — Facebook Page & Instagram Business).
  - `SocialMedia/TikTokPostingService.php` (TikTok Login Kit OAuth v2 & Video Upload API).

## Batasan Teknis & Operasional Wajib

1. **Isolasi Memori FFmpeg (`video-worker`)**:
   - Job render video WAJIB dikirim ke queue `video_render` (dijalankan oleh container `kecamatan-video-worker` dengan `mem_limit: 448m`, `cpus: 1.0`, `--tries=1`, `--timeout=150`).
   - DILARANG menjalankan proses FFmpeg sinkron di dalam HTTP request PHP-FPM (`kecamatan-app` dibatasi 384 MB) atau di queue `whatsapp`.
2. **Isolasi API Key AI UMKM**:
   - Studio UMKM memakai `is_umkm_ai_active` dan `umkm_ai_key` pada `AppProfile`, terpisah dari kunci chatbot layanan publik agar lonjakan render promosi tidak menghabiskan kuota pelayanan warga.
   - Selalu sediakan fallback deterministik anti-slop (`buildDefaultScript()`, `buildDefaultOverlayTexts()`) jika Gemini TTS dinonaktifkan atau kuota habis.
3. **Persyaratan Meta Graph & TikTok**:
   - **Meta Graph API**: URL foto/video (`$imageUrl` / `$videoUrl`) yang dikirim ke endpoint Facebook/Instagram HARUS berupa URL publik HTTPS yang bisa dijangkau crawler Meta (`https://kecamatanbesuk.web.id/storage/...`), bukan `localhost` atau IP internal Docker.
   - **TikTok API**: `client_secret` disimpan terenkripsi (`Crypt::encryptString`) di `SocialMediaAccount->meta['client_secret_enc']` dengan fallback `.env` `TIKTOK_CLIENT_SECRET`. Gunakan `->withOptions(['force_ip_resolve' => 'v4'])`.

## Verifikasi Unit Test Studio UMKM

Setiap kali mengubah service UMKM, jalankan suite test UMKM di WSL:

```powershell
wsl -e bash -lc "cd /mnt/c/BesukSAE/app && php vendor/bin/phpunit tests/Unit/UmkmCarouselPosterTest.php tests/Unit/UmkmFiveAnglePromptServiceTest.php tests/Unit/UmkmHashtagServiceTest.php tests/Unit/UmkmMarketingAiServiceTest.php tests/Unit/UmkmPromptAiRefineTest.php tests/Unit/UmkmPromptGeneratorServiceTest.php tests/Unit/UmkmTakedownServiceTest.php tests/Unit/UmkmVideoStudioTest.php"
```

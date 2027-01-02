@extends('layouts.kecamatan')

@php
    $profile = appProfile();
@endphp

@section('title', 'Pengaturan WhatsApp Bot')

@section('content')
    <div class="container-fluid px-4 py-4">
        <!-- Header -->
        <div class="d-flex align-items-center gap-3 mb-4">
            <div class="flex-shrink-0 bg-success bg-opacity-10 rounded-3 p-3">
                <i class="fab fa-whatsapp text-success fs-3"></i>
            </div>
            <div>
                <h1 class="fw-bold fs-4 mb-0">Pengaturan WhatsApp Bot</h1>
                <p class="text-muted small mb-0">Update nomor WhatsApp bot yang ditampilkan di halaman depan.</p>
            </div>
            <div class="ms-auto d-flex flex-wrap gap-2">
                <a href="{{ route('kecamatan.settings.bot.trusted-memory.index') }}"
                   class="btn btn-sm fw-semibold" style="background-color: #0f5c4d; color: #ffffff; border: 1px solid #0b473b;">
                    <i class="fas fa-user-shield me-1"></i> Nomor Khusus &amp; Memori AI
                </a>
                <a href="{{ route('kecamatan.settings.bot.ai-manager-audit.index') }}"
                   class="btn btn-sm fw-semibold" style="background-color: #ffffff; color: #0f172a; border: 1px solid #cbd5e1;">
                    <i class="fas fa-clipboard-check me-1"></i> Audit &amp; Observability AI
                </a>
                <button type="button" onclick="syncMemory()" class="btn btn-outline-indigo btn-sm">
                    <i class="fas fa-sync me-1"></i> Sinkronkan Memori AI
                </button>
                <a href="{{ route('kecamatan.settings.bot.provider') }}"
                   class="btn btn-outline-primary btn-sm">
                    <i class="fas fa-plug me-1"></i> Konfigurasi Provider WA
                </a>
            </div>
        </div>

        @if(session('success'))
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil!',
                        text: "{{ session('success') }}",
                        timer: 3000,
                        showConfirmButton: false,
                    });
                });
            </script>
        @endif

        <!-- Bot Settings Form -->
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-white py-4 px-4 border-bottom border-light">
                <div class="d-flex align-items-center gap-2">
                    <i class="fas fa-mobile-alt text-success"></i>
                    <h5 class="mb-0 fw-bold">Nomor WhatsApp Bot</h5>
                </div>
            </div>
            <div class="card-body p-4">
                <form action="{{ route('kecamatan.settings.bot.update') }}" method="POST">
                    @csrf
                    @method('PUT')

                    <div class="row g-4">
                        <div class="col-md-6">
                            <label class="form-label text-slate-700 fw-semibold">
                                <i class="fab fa-whatsapp text-success me-1"></i>
                                Nomor WhatsApp Bot
                            </label>
                            <input type="text" name="bot_number"
                                value="{{ old('bot_number', $settings->bot_number ? '0' . substr(preg_replace('/^62/', '', $settings->bot_number), 0) : '') }}"
                                class="form-control bg-white border-slate-200 rounded-3 @error('bot_number') is-invalid @enderror"
                                placeholder="08xxxxxxxxxx">
                            @error('bot_number')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="form-text text-slate-400">
                                Format: 08xxxxxxxxxx (akan dikonversi ke 628xxx)
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label text-slate-700 fw-semibold">
                                <i class="fas fa-user-shield text-primary me-1"></i>
                                Nomor WhatsApp Operator (Admin)
                            </label>
                            <input type="text" name="operator_number"
                                value="{{ old('operator_number', $settings->operator_number ? '0' . substr(preg_replace('/^62/', '', $settings->operator_number), 0) : '') }}"
                                class="form-control bg-white border-slate-200 rounded-3 @error('operator_number') is-invalid @enderror"
                                placeholder="08xxxxxxxxxx">
                            @error('operator_number')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="form-text text-slate-400">
                                Nomor ini akan menerima notifikasi setiap ada warga yang mengajukan layanan/pengaduan. (Mengambil nomor dari Profil jika kosong)
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label text-slate-700 fw-semibold d-block">Status Bot</label>
                            <div class="d-flex align-items-center gap-3 mt-1">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="bot_enabled" value="1" {{ $settings->bot_enabled ? 'checked' : '' }} style="width: 50px; height: 25px;">
                                </div>
                                <span class="text-slate-600">
                                    {{ $settings->bot_enabled ? 'Bot Aktif' : 'Bot Nonaktif' }}
                                </span>
                            </div>
                        </div>
                        <div class="col-md-12">
                            <hr class="my-4 text-light">
                        </div>

                        <!-- Konfigurasi Asisten AI -->
                        <div class="col-md-12 mt-2 mb-2" id="ai-settings-container">
                            <div class="p-4 border border-indigo-100 bg-indigo-50 bg-opacity-30 rounded-4 shadow-sm">
                                <div class="d-flex align-items-center justify-content-between mb-4 border-bottom border-indigo-200 pb-2">
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="fas fa-brain text-indigo-600 fs-5"></i>
                                        <h6 class="mb-0 fw-bold text-indigo-900">Otak Asisten AI (Otomatis Menjawab Pesan)</h6>
                                    </div>
                                    <div class="d-flex flex-wrap align-items-center gap-4">
                                        <div class="form-check form-switch mb-0">
                                            <label class="form-check-label small fw-bold me-2" for="is_ai_active">Aktifkan AI (WA & Otak)</label>
                                            <input class="form-check-input" type="checkbox" name="is_ai_active" id="is_ai_active" value="1" {{ ($profile->is_ai_active ?? true) ? 'checked' : '' }} style="width: 2.5em; height: 1.25em;">
                                        </div>
                                        <div class="form-check form-switch mb-0">
                                            <label class="form-check-label small fw-bold me-2 text-teal-700" for="is_web_chat_active">Chat AI Website</label>
                                            <input class="form-check-input" type="checkbox" name="is_web_chat_active" id="is_web_chat_active" value="1" {{ ($profile->is_web_chat_active ?? true) ? 'checked' : '' }} style="width: 2.5em; height: 1.25em;">
                                        </div>
                                    </div>
                                </div>

                                <div class="row g-4">
                                    <div class="col-md-6">
                                        <label class="form-label text-slate-700 fw-semibold">Nama Bot AI (Persona)</label>
                                        <input type="text" name="ai_bot_name" value="{{ old('ai_bot_name', $profile->ai_bot_name ?? 'Kecamatan SAE Assistant') }}" class="form-control bg-white border-slate-200 rounded-3 text-sm" placeholder="Contoh: Admin Cantik, Si Pintar, dll">
                                        <div class="form-text text-slate-400 small">Nama ini akan digunakan AI untuk memperkenalkan diri.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label text-slate-700 fw-semibold">Instruksi Tambahan (System Prompt)</label>
                                        <textarea name="ai_bot_instruction" class="form-control bg-white border-slate-200 rounded-3 text-sm" rows="1" placeholder="Contoh: Gunakan bahasa yang sangat sopan dan ramah.">{{ old('ai_bot_instruction', $profile->ai_bot_instruction) }}</textarea>
                                        <div class="form-text text-slate-400 small">Instruksi khusus untuk mengatur gaya bicara AI.</div>
                                    </div>

                                    <div class="col-md-12">
                                        <label class="form-label text-slate-700 fw-semibold">Pilih Provider AI</label>
                                        <select name="ai_provider" class="form-select bg-white border-slate-200 rounded-3 text-sm mb-4">
                                            <option value="gemini" {{ ($profile->ai_provider ?? 'gemini') == 'gemini' ? 'selected' : '' }}>Google Gemini (Utama — Auto-Fallback ke Z.AI jika diisi)</option>
                                            <option value="zai" {{ in_array($profile->ai_provider ?? '', ['zai', 'zhipu'], true) ? 'selected' : '' }}>Z.AI (GLM-4.5 / GLM-4.7)</option>
                                            <option value="openai" {{ ($profile->ai_provider ?? '') == 'openai' ? 'selected' : '' }}>OpenAI (ChatGPT)</option>
                                            <option value="anthropic" {{ ($profile->ai_provider ?? '') == 'anthropic' ? 'selected' : '' }}>Anthropic (Claude)</option>
                                            <option value="deepseek" {{ ($profile->ai_provider ?? '') == 'deepseek' ? 'selected' : '' }}>DeepSeek</option>
                                            <option value="xai" {{ ($profile->ai_provider ?? '') == 'xai' ? 'selected' : '' }}>xAI (Grok)</option>
                                            <option value="openrouter" {{ ($profile->ai_provider ?? '') == 'openrouter' ? 'selected' : '' }}>OpenRouter</option>
                                            <option value="dashscope" {{ ($profile->ai_provider ?? '') == 'dashscope' ? 'selected' : '' }}>Alibaba DashScope (Qwen)</option>
                                        </select>

                                        <!-- STATUS KUOTA AI (VERSI ELEGAN & RAPI) -->
                                        <div class="card border-0 rounded-4 overflow-hidden mb-4 shadow-sm" style="background: linear-gradient(135deg, #f8fafc 0%, #eff6ff 100%); border: 1px solid #e2e8f0 !important;">
                                            <div class="card-body p-0">
                                                <div class="row g-0">
                                                    <div class="col-md-auto bg-primary d-flex align-items-center justify-content-center" style="width: 80px; background: linear-gradient(to bottom, #4f46e5, #6366f1) !important;">
                                                        <div class="text-center">
                                                            <i class="fas fa-microchip text-white fs-3 mb-1 d-block animate__animated animate__pulse animate__infinite"></i>
                                                            <span class="text-white fw-bold" style="font-size: 0.6rem; opacity: 0.8; letter-spacing: 1px;">AI CORE</span>
                                                        </div>
                                                    </div>
                                                    <div class="col p-4">
                                                        <div class="d-flex justify-content-between align-items-start mb-3">
                                                            <div>
                                                                <h6 class="text-slate-800 fw-bold mb-1">Status Kapasitas AI</h6>
                                                                <p class="text-slate-500 small mb-0">Estimasi ketersediaan token untuk merespon warga.</p>
                                                            </div>
                                                            <div class="text-end">
                                                                <span class="badge px-3 py-2 rounded-pill fw-bold" style="background: #dcfce7; color: #15803d; border: 1px solid #86efac;">
                                                                    <i class="fas fa-check-circle me-1"></i> Sistem Optimal
                                                                </span>
                                                            </div>
                                                        </div>
                                                        
                                                        <div class="progress rounded-pill bg-white shadow-inner mb-2" style="height: 14px; border: 1px solid #f1f5f9;">
                                                            <div class="progress-bar bg-gradient-primary rounded-pill progress-bar-striped progress-bar-animated" role="progressbar" style="width: 85%; background: linear-gradient(45deg, #4f46e5, #818cf8) !important;" aria-valuenow="85" aria-valuemin="0" aria-valuemax="100"></div>
                                                        </div>
                                                        
                                                        <div class="d-flex justify-content-between align-items-center mt-3">
                                                            <div class="d-flex gap-4">
                                                                <div>
                                                                    <span class="text-slate-400 d-block small mb-1">Sisa Estimasi</span>
                                                                    <span class="text-slate-800 fw-bold">~850.240 <span class="text-slate-400 fw-normal small">Token</span></span>
                                                                </div>
                                                                <div class="border-start ps-4">
                                                                    <span class="text-slate-400 d-block small mb-1">Total Respon</span>
                                                                    <span class="text-slate-800 fw-bold">1.240 <span class="text-slate-400 fw-normal small">Pesan</span></span>
                                                                </div>
                                                            </div>
                                                            <div class="text-end">
                                                                <a href="https://aistudio.google.com/app/billing" target="_blank" class="btn btn-primary btn-sm rounded-pill px-4 fw-bold shadow-sm" style="font-size: 0.75rem;">
                                                                    <i class="fas fa-shopping-cart me-2"></i> Beli Kuota Baru
                                                                </a>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label text-slate-700 small fw-bold"><i class="fab fa-google text-danger"></i> Google API Key (Gemini — Utama)</label>
                                        <div class="input-group">
                                            <input type="password" id="gemini_api_key" name="google_api_key" value="{{ old('google_api_key', $profile->google_api_key) }}" class="form-control bg-white border-slate-200 text-sm" placeholder="AIzaSy...">
                                            <button type="button" class="btn btn-outline-success" onclick="testApiKey('gemini')"><i class="fas fa-check-circle"></i> Test</button>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label text-slate-700 small fw-bold"><i class="fas fa-bolt text-primary"></i> Z.AI API Key (GLM — Cadangan Otomatis)</label>
                                        <div class="input-group">
                                            <input type="password" id="zai_api_key" name="zhipu_api_key" value="{{ old('zhipu_api_key', $profile->zhipu_api_key) }}" class="form-control bg-white border-slate-200 text-sm" placeholder="Masukkan Z.AI API Key (docs.z.ai)...">
                                            <button type="button" class="btn btn-outline-success" onclick="testApiKey('zai')"><i class="fas fa-check-circle"></i> Test</button>
                                        </div>
                                        <div class="form-text text-muted small">Otomatis mengambil alih jika Gemini sedang diblokir/habis kuota. Endpoint: <code>api.z.ai/api/paas/v4</code></div>
                                    </div>
                                    <div class="col-md-12">
                                        <label class="form-label text-slate-700 small fw-bold"><i class="fas fa-route text-info"></i> Gemini API Proxy / Base URL (Opsi A — Cloudflare Worker, Opsional)</label>
                                        <input type="url" id="gemini_api_base_url" name="gemini_api_base_url" value="{{ old('gemini_api_base_url', $profile->gemini_api_base_url) }}" class="form-control bg-white border-slate-200 text-sm" placeholder="https://gemini-proxy.nama-akun.workers.dev (kosongkan jika langsung ke Google)">
                                        <div class="form-text text-muted small">Isi dengan URL Cloudflare Worker bila IP VPS ditolak Google <em>(400 User location is not supported)</em>.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label text-slate-700 small fw-bold">OpenAI API Key (ChatGPT)</label>
                                        <div class="input-group">
                                            <input type="password" id="openai_api_key" name="openai_api_key" value="{{ old('openai_api_key', $profile->openai_api_key) }}" class="form-control bg-white border-slate-200 text-sm" placeholder="sk-...">
                                            <button type="button" class="btn btn-outline-success" onclick="testApiKey('openai')"><i class="fas fa-check-circle"></i> Test</button>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label text-slate-700 small fw-bold">DeepSeek API Key</label>
                                        <div class="input-group">
                                            <input type="password" id="deepseek_api_key" name="deepseek_api_key" value="{{ old('deepseek_api_key', $profile->deepseek_api_key) }}" class="form-control bg-white border-slate-200 text-sm" placeholder="sk-...">
                                            <button type="button" class="btn btn-outline-success" onclick="testApiKey('deepseek')"><i class="fas fa-check-circle"></i> Test</button>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label text-slate-700 small fw-bold">xAI API Key (Grok)</label>
                                        <div class="input-group">
                                            <input type="password" id="xai_api_key" name="xai_api_key" value="{{ old('xai_api_key', $profile->xai_api_key) }}" class="form-control bg-white border-slate-200 text-sm" placeholder="xai-...">
                                            <button type="button" class="btn btn-outline-success" onclick="testApiKey('xai')"><i class="fas fa-check-circle"></i> Test</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Broadcast Groups & Extreme Weather Alerts (BMKG CAP × GOWA) --}}
                        <div class="col-md-12 mt-2 mb-2" id="bmkg-weather-section">
                            <style>
                                #bmkg-weather-section select.form-select {
                                    appearance: none !important;
                                    -webkit-appearance: none !important;
                                    -moz-appearance: none !important;
                                    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%23475569' d='M2.2 4.2a.75.75 0 0 1 1.06 0L6 6.94l2.74-2.74a.75.75 0 1 1 1.06 1.06L6.53 8.53a.75.75 0 0 1-1.06 0L2.2 5.26a.75.75 0 0 1 0-1.06Z'/%3E%3C/svg%3E") !important;
                                    background-position: right 0.75rem center !important;
                                    background-repeat: no-repeat !important;
                                    background-size: 12px 12px !important;
                                    padding-right: 2.2rem !important;
                                    white-space: nowrap !important;
                                    line-height: 1.4 !important;
                                }
                                #bmkg-weather-section .table > thead > tr > th {
                                    background: #f1f5f9 !important;
                                    color: #334155 !important;
                                    font-weight: 700;
                                    font-size: 0.72rem;
                                    letter-spacing: 0.04em;
                                    text-transform: uppercase;
                                    border-bottom: 1px solid #cbd5e1;
                                }
                            </style>
                            <div class="p-4 border border-success border-opacity-25 bg-white rounded-4 shadow-sm">
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3 border-bottom pb-3">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="rounded-3 d-flex align-items-center justify-content-center" style="width:42px;height:42px;background:#ecfdf5;color:#0f5c4d;">
                                            <i class="fas fa-cloud-showers-heavy fs-5"></i>
                                        </div>
                                        <div>
                                            <h6 class="mb-0 fw-bold text-slate-800">Broadcast &amp; Peringatan Dini Cuaca Ekstrem (BMKG)</h6>
                                            <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                                                <span class="badge rounded-pill" style="background:#e6f4f1;color:#0f5c4d;font-weight:600;">
                                                    <i class="fas fa-map-marker-alt me-1"></i>Wilayah Pantau: Kec. {{ $targetRegion['kecamatan'] ?? $profile->short_region_name }}
                                                </span>
                                                <span class="text-slate-500 small">
                                                    Cek terakhir: {{ $settings->last_weather_alert_check ? $settings->last_weather_alert_check->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : 'Belum pernah' }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-check form-switch mb-0">
                                        <label class="form-check-label small fw-bold text-slate-700 me-2" for="is_weather_alert_enabled">Aktifkan Alert Cuaca</label>
                                        <input class="form-check-input" type="checkbox" name="is_weather_alert_enabled" id="is_weather_alert_enabled" value="1" {{ ($settings->is_weather_alert_enabled) ? 'checked' : '' }} style="width: 2.5em; height: 1.25em;">
                                    </div>
                                </div>

                                {{-- One-way Anti-Spam & Anti-Group-Reply Civic Notice --}}
                                <div class="d-flex align-items-start gap-2 rounded-3 p-3 mb-4" style="background:#f8fafc;border:1px solid #e2e8f0;">
                                    <i class="fas fa-shield-alt mt-1" style="color:#0f5c4d;"></i>
                                    <div class="small text-slate-700" style="line-height:1.5;">
                                        <strong>Mode Satu Arah &amp; Anti-Spam:</strong> Bot hanya membroadcast <strong>Peringatan Dini Cuaca Ekstrem</strong> resmi dari BMKG (CAP XML) ke grup yang dicentang, dengan jeda kirim acak dan deduplikasi otomatis. Bot <strong>tidak akan pernah membalas chat atau pertanyaan di dalam grup</strong>.
                                    </div>
                                </div>

                                <div class="row g-3 mb-4">
                                    @php
                                        $kecamatanLabel = $targetRegion['kecamatan'] ?? $profile->short_region_name;
                                        $kabupatenLabel = $targetRegion['kabupaten'] ?? $profile->short_parent_region_name;
                                        $firstPresetCode = array_key_first($adm4Presets) ?: '';
                                        $activeAdm4 = old('bmkg_adm4_code', $profile->bmkg_adm4_code ?: $firstPresetCode);
                                        $activeAdm4Desa = $adm4Presets[$activeAdm4] ?? ($adm4Presets[$firstPresetCode] ?? null);
                                        $presetCount = count($adm4Presets);
                                    @endphp
                                    <div class="col-md-6">
                                        <label class="form-label text-slate-700 fw-semibold small">Kode Wilayah BMKG (ADM4 Desa Acuan)</label>
                                        <input type="text"
                                            id="bmkg_adm4_code"
                                            name="bmkg_adm4_code"
                                            list="bmkg-adm4-presets"
                                            value="{{ $activeAdm4 }}"
                                            class="form-control bg-white border-slate-300 rounded-3"
                                            placeholder="{{ $firstPresetCode ? 'Contoh: '.$firstPresetCode : 'Contoh: 35.xx.xx.2001' }}">
                                        <datalist id="bmkg-adm4-presets">
                                            @foreach($adm4Presets as $code => $desaName)
                                                <option value="{{ $code }}">{{ $desaName }} — Kec. {{ $kecamatanLabel }}</option>
                                            @endforeach
                                        </datalist>
                                        <div class="form-text text-slate-500 small">
                                            Menentukan lokasi prakiraan cuaca real-time.@if($presetCount > 0) Tersedia saran {{ $presetCount }} desa Kec. {{ $kecamatanLabel }}@if($activeAdm4 && $activeAdm4Desa) (aktif: <code>{{ $activeAdm4 }}</code> — {{ $activeAdm4Desa }})@endif.@else Isi sesuai kode wilayah Kemendagri/BMKG (ADM4) desa acuan.@endif
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label text-slate-700 fw-semibold small">Cakupan Filter Wilayah Peringatan</label>
                                        <select name="weather_alert_scope" id="weather_alert_scope" class="form-select bg-white border-slate-300 rounded-3">
                                            <option value="kecamatan" {{ old('weather_alert_scope', $settings->weather_alert_scope ?? 'kecamatan') === 'kecamatan' ? 'selected' : '' }}>
                                                Ketat — Khusus Kec. {{ $kecamatanLabel }} (Direkomendasikan)
                                            </option>
                                            <option value="kabupaten" {{ old('weather_alert_scope', $settings->weather_alert_scope ?? 'kecamatan') === 'kabupaten' ? 'selected' : '' }}>
                                                Luas — Seluruh Kab. {{ $kabupatenLabel }}
                                            </option>
                                        </select>
                                        <div class="form-text text-slate-500 small">
                                            Nama wilayah mengikuti Pengaturan Profil Aplikasi agar selalu akurat.
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label text-slate-700 fw-semibold small">Ambang Keparahan Minimum (CAP BMKG)</label>
                                        <select name="weather_alert_min_severity" id="weather_alert_min_severity" class="form-select bg-white border-slate-300 rounded-3">
                                            <option value="Moderate" {{ old('weather_alert_min_severity', $settings->weather_alert_min_severity ?? 'Moderate') === 'Moderate' ? 'selected' : '' }}>
                                                Moderate (Waspada — Hujan sedang/lebat)
                                            </option>
                                            <option value="Severe" {{ old('weather_alert_min_severity', $settings->weather_alert_min_severity ?? 'Moderate') === 'Severe' ? 'selected' : '' }}>
                                                Severe (Waspada Tinggi — Cuaca ekstrem signifikan)
                                            </option>
                                            <option value="Extreme" {{ old('weather_alert_min_severity', $settings->weather_alert_min_severity ?? 'Moderate') === 'Extreme' ? 'selected' : '' }}>
                                                Extreme (Darurat — Bahaya tinggi)
                                            </option>
                                        </select>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label text-slate-700 fw-semibold small">Batas Maksimal Broadcast / Hari</label>
                                        <input type="number"
                                            min="1"
                                            max="20"
                                            name="weather_alert_daily_limit"
                                            value="{{ old('weather_alert_daily_limit', $settings->weather_alert_daily_limit ?? 6) }}"
                                            class="form-control bg-white border-slate-300 rounded-3">
                                        <div class="form-text text-slate-500 small">
                                            Mencegah spam grup. Peringatan level <strong>Extreme</strong> tetap diprioritaskan.
                                        </div>
                                    </div>
                                </div>

                                {{-- BMKG TEWS Earthquake Alert Subsection --}}
                                <div class="p-3 rounded-3 mb-4" style="background:#f8fafc;border:1px solid #e2e8f0;">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                                        <div>
                                            <div class="fw-bold small text-slate-800"><i class="fas fa-house-damage me-1 text-danger"></i> Peringatan Gempa Bumi Dirasakan (BMKG TEWS)</div>
                                            <div class="text-slate-500" style="font-size:0.75rem;">
                                                Menggunakan rumus jarak Haversine dari koordinat Kec. {{ $targetRegion['kecamatan'] ?? $profile->short_region_name }}.
                                                Cek terakhir: {{ $settings->last_earthquake_check ? $settings->last_earthquake_check->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : 'Belum pernah' }}
                                            </div>
                                        </div>
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input" type="checkbox" name="is_earthquake_alert_enabled" id="is_earthquake_alert_enabled" value="1" {{ ($settings->is_earthquake_alert_enabled) ? 'checked' : '' }} style="width:2.3em;height:1.15em;">
                                            <label class="form-check-label small fw-semibold text-slate-700 ms-1" for="is_earthquake_alert_enabled">Aktifkan Alert Gempa</label>
                                        </div>
                                    </div>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label text-slate-700 fw-semibold small mb-1">Magnitudo Minimum (M)</label>
                                            <input type="number" step="0.1" min="2.0" max="9.5" name="earthquake_min_magnitude" value="{{ old('earthquake_min_magnitude', $settings->earthquake_min_magnitude ?? 5.0) }}" class="form-control form-control-sm bg-white border-slate-300 rounded-3">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label text-slate-700 fw-semibold small mb-1">Radius Jarak Maksimum Haversine (km)</label>
                                            <input type="number" min="50" max="2000" name="earthquake_max_distance_km" value="{{ old('earthquake_max_distance_km', $settings->earthquake_max_distance_km ?? 300) }}" class="form-control form-control-sm bg-white border-slate-300 rounded-3">
                                        </div>
                                    </div>
                                </div>

                                {{-- Action Toolbar --}}
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                                    <label class="form-label text-slate-800 fw-bold mb-0">
                                        <i class="fab fa-whatsapp text-success me-1"></i> Target Grup WhatsApp Broadcast
                                    </label>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="button" id="btn-test-bmkg" onclick="testBmkgConnection()" class="btn btn-outline-secondary btn-sm rounded-3">
                                            <i class="fas fa-cloud-sun-rain me-1"></i> Uji Ambil Data BMKG
                                        </button>
                                        <button type="button" id="btn-load-wa-groups" onclick="loadWhatsappGroups()" class="btn btn-sm rounded-3 text-white" style="background:#0f5c4d;">
                                            <i class="fas fa-sync-alt me-1"></i> Muat Daftar Grup dari WhatsApp
                                        </button>
                                    </div>
                                </div>

                                {{-- Hidden marker so controller knows structured checkboxes were rendered --}}
                                <input type="hidden" name="wa_groups_present" value="1">

                                <div class="table-responsive border rounded-3 mb-3">
                                    <table class="table table-hover align-middle mb-0 small">
                                        <thead style="background:#f8fafc;">
                                            <tr class="text-slate-600">
                                                <th style="width:52px;" class="text-center">Aktif</th>
                                                <th>Nama Grup &amp; JID</th>
                                                <th style="width:200px;">Kategori</th>
                                                <th style="width:110px;" class="text-center">Anggota</th>
                                                <th style="width:120px;" class="text-end">Uji Kirim</th>
                                            </tr>
                                        </thead>
                                        <tbody id="wa-groups-tbody">
                                            @forelse($broadcastGroups as $gi => $group)
                                                <tr>
                                                    <td class="text-center">
                                                        <input type="hidden" name="wa_groups[{{ $gi }}][group_jid]" value="{{ $group->group_jid }}">
                                                        <input type="hidden" name="wa_groups[{{ $gi }}][group_name]" value="{{ $group->group_name }}">
                                                        <input type="hidden" name="wa_groups[{{ $gi }}][participant_count]" value="{{ $group->participant_count }}">
                                                        <input type="checkbox"
                                                            class="form-check-input"
                                                            name="wa_groups[{{ $gi }}][is_active]"
                                                            value="1"
                                                            {{ $group->is_active ? 'checked' : '' }}
                                                            style="width:1.25em;height:1.25em;">
                                                    </td>
                                                    <td>
                                                        <div class="fw-semibold text-slate-800">{{ $group->group_name }}</div>
                                                        <code class="text-slate-500" style="font-size:0.75rem;">{{ $group->group_jid }}</code>
                                                    </td>
                                                    <td>
                                                        <select name="wa_groups[{{ $gi }}][category]" class="form-select form-select-sm border-slate-300">
                                                            <option value="trantibum" {{ $group->category === 'trantibum' ? 'selected' : '' }}>Trantibum / Siaga</option>
                                                            <option value="desa" {{ $group->category === 'desa' ? 'selected' : '' }}>Perangkat Desa</option>
                                                            <option value="internal" {{ $group->category === 'internal' ? 'selected' : '' }}>Internal Kecamatan</option>
                                                            <option value="warga" {{ $group->category === 'warga' ? 'selected' : '' }}>Grup Warga</option>
                                                        </select>
                                                    </td>
                                                    <td class="text-center text-slate-600">
                                                        {{ $group->participant_count !== null ? $group->participant_count.' orang' : '-' }}
                                                    </td>
                                                    <td class="text-end">
                                                        <button type="button"
                                                            class="btn btn-outline-success btn-sm rounded-3"
                                                            data-jid="{{ $group->group_jid }}"
                                                            data-name="{{ $group->group_name }}"
                                                            onclick="sendTestWeatherBroadcast(this.dataset.jid, this.dataset.name)">
                                                            <i class="fas fa-paper-plane me-1"></i>Tes
                                                        </button>
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr id="wa-groups-empty-row">
                                                    <td colspan="5" class="text-center py-4 text-slate-500">
                                                        Belum ada grup tersimpan. Klik <strong>Muat Daftar Grup dari WhatsApp</strong> untuk memilih grup otomatis dari GOWA, atau tambahkan JID manual di bawah.
                                                    </td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label text-slate-600 small fw-semibold mb-1">Tambah JID Grup Manual (Opsional / Cadangan)</label>
                                    <input type="text"
                                        name="manual_group_jids"
                                        value="{{ old('manual_group_jids') }}"
                                        class="form-control form-control-sm bg-white border-slate-300 rounded-3"
                                        placeholder="Contoh: 120363426296814733@g.us (pisahkan dengan koma jika lebih dari satu)">
                                    <div class="form-text text-slate-500 small">
                                        Grup baru dari sinkronisasi GOWA otomatis dalam posisi <strong>nonaktif</strong> hingga Anda mencentangnya secara sadar dan menekan <strong>Simpan Pengaturan</strong>.
                                    </div>
                                </div>

                                {{-- Recent Deliveries Log --}}
                                @if(isset($recentDeliveries) && $recentDeliveries->count() > 0)
                                    <div class="pt-3 border-top mt-3">
                                        <div class="small fw-bold text-slate-700 mb-2">
                                            <i class="fas fa-history me-1 text-slate-500"></i> 5 Riwayat Pengiriman Broadcast Terakhir
                                        </div>
                                        <div class="table-responsive">
                                            <table class="table table-sm align-middle mb-0 small text-slate-600">
                                                <thead>
                                                    <tr>
                                                        <th>Waktu (WIB)</th>
                                                        <th>Jenis</th>
                                                        <th>Target Grup</th>
                                                        <th class="text-end">Status</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($recentDeliveries as $dlv)
                                                        <tr>
                                                            <td>{{ $dlv->sent_at ? $dlv->sent_at->timezone('Asia/Jakarta')->format('d/m H:i') : $dlv->created_at->timezone('Asia/Jakarta')->format('d/m H:i') }}</td>
                                                            <td>
                                                                @if($dlv->message_type === 'test')
                                                                    <span class="badge fw-semibold" style="background:#e2e8f0;color:#1e293b;">Uji Coba</span>
                                                                @elseif($dlv->message_type === 'earthquake')
                                                                    <span class="badge fw-semibold" style="background:#fee2e2;color:#991b1b;">Gempa TEWS</span>
                                                                @else
                                                                    <span class="badge fw-semibold" style="background:#fef3c7;color:#92400e;">Cuaca Ekstrem</span>
                                                                @endif
                                                            </td>
                                                            <td>
                                                                {{ $dlv->group?->group_name ?? $dlv->group_jid }}
                                                            </td>
                                                            <td class="text-end">
                                                                @if($dlv->status === 'sent')
                                                                    <span class="badge bg-success text-white">Terkirim</span>
                                                                @else
                                                                    <span class="badge bg-danger text-white" title="{{ $dlv->provider_response }}">Gagal</span>
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div class="col-md-12">
                            <hr class="my-4 text-light">
                        </div>

                        {{-- =====================================================
                             BOT WHATSAPP SETTINGS (Moved from Profile)
                        ===================================================== --}}
                        <div class="col-md-12">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <i class="fas fa-link text-success fs-5"></i>
                                <h6 class="mb-0 fw-bold text-success">Menu Bot & Tautan Publik</h6>
                            </div>
                            <p class="text-slate-500 small mb-4">Konfigurasi link publik dan menu yang akan dikirim bot ke pengguna WhatsApp. Pastikan URL yang diinput sudah dapat diakses dari internet.</p>

                            {{-- Public URL --}}
                            <div class="mb-4">
                                <label class="form-label text-slate-700 fw-semibold">
                                    <i class="fas fa-globe text-success me-1"></i> URL Publik Aplikasi
                                </label>
                                <input type="text" name="public_url"
                                    value="{{ old('public_url', $profile->public_url) }}"
                                    class="form-control bg-white border-success border-opacity-25 rounded-3 @error('public_url') is-invalid @enderror"
                                    placeholder="Contoh: https://portal.kecamatan-anda.web.id">
                                @error('public_url')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <div class="form-text text-success text-opacity-75 small mt-1">
                                    <i class="fas fa-info-circle me-1"></i>
                                    URL ini akan digunakan bot di semua link yang dikirim ke pengguna (produk, layanan, pengaduan, dll). Jika kosong, sistem menggunakan APP_URL dari .env.
                                </div>
                            </div>

                            {{-- Menu Bot Editor --}}
                            <div>
                                <label class="form-label text-slate-700 fw-semibold d-flex align-items-center gap-2">
                                    <i class="fas fa-list-ul text-success"></i> Menu Bot WhatsApp
                                    <span class="badge bg-success bg-opacity-15 text-success small fw-normal">Dapat Dikustomisasi</span>
                                </label>
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <p class="text-slate-500 small mb-0">Atur urutan, label, deskripsi, dan visibilitas menu yang ditampilkan bot.</p>
                                    <div class="d-flex gap-2">
                                        <button type="button" onclick="resetToDefault()" class="btn btn-outline-secondary btn-sm rounded-3">
                                            <i class="fas fa-undo me-1"></i> Reset ke Default
                                        </button>
                                        <button type="button" onclick="addMenuRow()" class="btn btn-success btn-sm rounded-3">
                                            <i class="fas fa-plus me-1"></i> Tambah Item Menu
                                        </button>
                                    </div>
                                </div>

                                        <div id="bot-menu-container">
                                            @php
                                                $availableActions = [
                                                    'administrasi'  => 'Layanan Administrasi',
                                                    'umkm_produk'   => 'Produk UMKM',
                                                    'jasa'          => 'Cari Jasa',
                                                    'pengaduan'     => 'Pengaduan Warga',
                                                    'kelola_profil' => 'Kelola Profil',
                                                    'submenu'       => 'Buka Sub-Menu Baru (Berjenjang)',
                                                    'custom'        => 'Tautan Luar / Link',
                                                ];

                                                $defaultMenu = [
                                                    ['number'=>'1','label'=>'ADMINISTRASI','description'=>'Cek Syarat dan Status Berkas','action'=>'administrasi','enabled'=>true],
                                                    ['number'=>'2','label'=>'PRODUK UMKM','description'=>'Belanja Produk & Olahan Warga Lokal','action'=>'umkm_produk','enabled'=>true],
                                                    ['number'=>'3','label'=>'CARI JASA','description'=>'Tukang, ART, Ojek, Tenaga Harian','action'=>'jasa','enabled'=>true],
                                                    ['number'=>'4','label'=>'PENGADUAN','description'=>'Aspirasi dan Laporan Warga','action'=>'pengaduan','enabled'=>true],
                                                    ['number'=>'5','label'=>'KELOLA PROFIL','description'=>'Kelola Data Jasa / Toko UMKM Anda','action'=>'kelola_profil','enabled'=>true],
                                                ];
                                                $menuItems = $profile->whatsapp_bot_menu;
                                                if (is_string($menuItems)) {
                                                    $menuItems = json_decode($menuItems, true);
                                                }
                                                $menuItems = $menuItems ?: $defaultMenu;
                                            @endphp

                                            @foreach($menuItems as $i => $item)
                                            <div class="menu-item-row bg-slate-50 border border-slate-200 rounded-3 p-3 mb-3 d-flex flex-wrap align-items-center gap-3">
                                                {{-- Layout: Row 1 --}}
                                                <div class="d-flex align-items-center gap-3 w-100 mb-2">
                                                    {{-- Drag handle --}}
                                                    <span class="text-slate-300" style="cursor:grab;"><i class="fas fa-grip-vertical"></i></span>

                                                    {{-- Nomor --}}
                                                    <span class="badge bg-success text-white fw-bold px-3 py-2" style="font-size:1rem; min-width:2.2rem;">{{ $i+1 }}</span>

                                                    {{-- Label --}}
                                                    <input type="text"
                                                        name="whatsapp_bot_menu[{{ $i }}][label]"
                                                        value="{{ old('whatsapp_bot_menu.'.$i.'.label', $item['label'] ?? '') }}"
                                                        class="form-control form-control-sm fw-bold text-slate-800"
                                                        style="max-width:180px;"
                                                        placeholder="Contoh: ADMINISTRASI" required>

                                                    {{-- Description --}}
                                                    <input type="text"
                                                        name="whatsapp_bot_menu[{{ $i }}][description]"
                                                        value="{{ old('whatsapp_bot_menu.'.$i.'.description', $item['description'] ?? '') }}"
                                                        class="form-control form-control-sm text-slate-600 flex-grow-1"
                                                        placeholder="Penjelasan singkat menu">

                                                    {{-- Enabled toggle --}}
                                                    <div class="form-check form-switch mb-0" title="Aktif/Nonaktif">
                                                        <input class="form-check-input" type="checkbox"
                                                            name="whatsapp_bot_menu[{{ $i }}][enabled]"
                                                            value="1"
                                                            {{ ($item['enabled'] ?? true) ? 'checked' : '' }}
                                                            style="width:2em; height:1.1em;">
                                                    </div>

                                                    {{-- Delete Button --}}
                                                    <button type="button" onclick="removeMenuRow(this)" class="btn btn-link text-danger p-0 ms-1" title="Hapus Item">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                </div>

                                                {{-- Layout: Row 2 (Action Choice) --}}
                                                <div class="d-flex align-items-center gap-2 ps-5 w-100">
                                                    <label class="small text-slate-500 fw-semibold" style="min-width: 80px;">Tipe Aksi:</label>
                                                    <select name="whatsapp_bot_menu[{{ $i }}][action]" class="form-select form-select-sm border-slate-200 text-slate-700" style="max-width: 250px;" onchange="handleActionChange(this)">
                                                        @foreach($availableActions as $val => $text)
                                                            <option value="{{ $val }}" {{ ($item['action'] ?? 'custom') == $val ? 'selected' : '' }}>{{ $text }}</option>
                                                        @endforeach
                                                    </select>

                                                    {{-- Submenu button (only if action is submenu) --}}
                                                    <div class="submenu-container {{ ($item['action'] ?? '') == 'submenu' ? '' : 'd-none' }}">
                                                        <button type="button" onclick="editSubmenu(this)" class="btn btn-outline-success btn-sm rounded-pill px-3">
                                                            <i class="fas fa-sitemap me-1"></i> Atur Sub-Menu
                                                        </button>
                                                        {{-- Hidden storage for submenu JSON --}}
                                                        <input type="hidden" name="whatsapp_bot_menu[{{ $i }}][children]" value="{{ json_encode($item['children'] ?? []) }}" class="submenu-data">
                                                    </div>

                                                    {{-- Custom Link Input (only if action is custom) --}}
                                                    <div class="link-container flex-grow-1 {{ ($item['action'] ?? 'custom') == 'custom' ? '' : 'd-none' }}">
                                                        <input type="text" name="whatsapp_bot_menu[{{ $i }}][url]" value="{{ $item['url'] ?? '' }}" class="form-control form-control-sm border-slate-200" placeholder="https://...">
                                                    </div>
                                                </div>
                                            </div>
                                            @endforeach
                                        </div>

                                        {{-- Live Preview --}}
                                        <div class="row mt-4">
                                            <div class="col-md-12">
                                                <div class="p-3 bg-dark rounded-4 text-white small shadow-lg border border-slate-700" style="font-family: 'Inter', sans-serif; white-space: pre-wrap; font-size:0.85rem; max-height: 250px; overflow-y:auto; line-height: 1.5;" id="bot-preview">
                                                    <span class="text-slate-400">// Preview menu bot akan muncul di sini...</span>
                                                </div>
                                                <div class="form-text text-slate-400 small mt-1">
                                                    <i class="fas fa-eye me-1"></i> Preview otomatis menyesuaikan perubahan di atas.
                                                </div>
                                            </div>
                                        </div>

                                    </div>
                                </div>

                                <div class="col-md-12 text-end mt-4">
                                    <button type="submit" class="btn btn-primary px-5 py-2 rounded-4 fw-bold shadow-sm">
                                        <i class="fas fa-save me-1"></i> Simpan Pengaturan Bot
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

        <!-- Preview Banner -->
        <div class="card border-0 shadow-sm rounded-4 mt-4">
            <div class="card-header bg-white py-3 px-4 border-bottom border-light">
                <div class="d-flex align-items-center gap-2">
                    <i class="fas fa-eye text-primary"></i>
                    <h6 class="mb-0 fw-bold">Preview Banner</h6>
                </div>
            </div>
            <div class="card-body p-4">
                @if($settings->bot_number && $settings->bot_enabled)
                    <div class="alert alert-success d-flex align-items-center gap-3">
                        <i class="fab fa-whatsapp fa-2x"></i>
                        <div>
                            <strong>WhatsApp Bot Aktif</strong>
                            <div class="mb-0 text-dark">
                                Hubungi kami:
                                <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $settings->bot_number) }}"
                                    target="_blank" class="btn btn-success btn-sm ms-2">
                                    <i class="fab fa-whatsapp me-1"></i>
                                    Hubungi via WhatsApp
                                </a>
                            </div>
                        </div>
                    </div>
                @else
                    <div class="alert alert-secondary d-flex align-items-center gap-3">
                        <i class="fab fa-whatsapp fa-2x text-muted"></i>
                        <div>
                            <strong>Bot Nonaktif</strong>
                            <div class="mb-0 text-muted">Nomor belum dikonfigurasi atau bot dimatikan.</div>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <!-- Catatan -->
        <div class="mt-4 p-3 bg-info bg-opacity-10 rounded-3">
            <div class="d-flex gap-2">
                <i class="fas fa-info-circle text-info mt-1"></i>
                <div>
                    <strong>Catatan:</strong>
                    <ul class="mb-0 small text-muted">
                        <li>Nomor bot ini akan ditampilkan di halaman landing sebagai tombol "Hubungi via WhatsApp".</li>
                        <li>Pengaturan provider (<strong>GOWA</strong>, WAHA, Fonnte, UltraMsg) dapat diatur di halaman <em>Provider WA & Workflow</em>.</li>
                        <li>Jika menggunakan <strong>GOWA</strong>, webhook langsung diarahkan ke <code>/api/whatsapp/gowa-webhook</code> tanpa perlu n8n.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('modal')
    {{-- Submenu Editor Modal --}}
    <div class="modal fade" id="submenuModal" tabindex="-1" aria-labelledby="submenuModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-header border-light p-4">
                    <h5 class="modal-title fw-bold" id="submenuModalLabel">Atur Sub-Menu</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4 bg-slate-50">
                    <p class="text-muted small mb-3">Tentukan pilihan yang muncul saat pengguna memilih menu ini di WhatsApp.</p>

                    <div id="submenu-items-container">
                        {{-- Generated via JS --}}
                    </div>

                    <button type="button" onclick="addSubmenuRow()" class="btn btn-outline-success btn-sm w-100 mt-2 py-2 border-dashed">
                        <i class="fas fa-plus me-1"></i> Tambah Pilihan Baru
                    </button>
                </div>
                <div class="modal-footer border-light p-3">
                    <button type="button" class="btn btn-slate-200 text-slate-600 fw-bold px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="button" onclick="saveSubmenuChanges()" class="btn btn-success fw-bold px-4">Selesai & Simpan</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
window.defaultBotMenu = window.defaultBotMenu || [
    {number: '1', label: 'ADMINISTRASI', description: 'Cek Syarat dan Status Berkas', action: 'administrasi', enabled: true},
    {number: '2', label: 'PRODUK UMKM', description: 'Belanja Produk & Olahan Warga Lokal', action: 'umkm_produk', enabled: true},
    {number: '3', label: 'CARI JASA', description: 'Tukang, ART, Ojek, Tenaga Harian', action: 'jasa', enabled: true},
    {number: '4', label: 'PENGADUAN', description: 'Aspirasi dan Laporan Warga', action: 'pengaduan', enabled: false},
    {number: '5', label: 'KELOLA PROFIL', description: 'Kelola Data Jasa / Toko UMKM Anda', action: 'kelola_profil', enabled: true}
];
var defaultBotMenu = window.defaultBotMenu;

var activeSubmenuInput = null;

function updateBotPreview() {
    const regionTitle = '{{ strtoupper($profile->full_region_name ?: 'KECAMATAN') }}';
    const rows = document.querySelectorAll('#bot-menu-container > .menu-item-row');
    let num = 1;
    let preview = `MENU LAYANAN ${regionTitle}\n\nSilakan pilih layanan (Ketik angka):\n\n`;
    
    rows.forEach((row, index) => {
        // Update the visible badge number
        const badge = row.querySelector('.badge');
        if (badge) badge.innerText = index + 1;
        
        // Update name attributes for Laravel array input
        row.querySelectorAll('[name^="whatsapp_bot_menu"]').forEach(input => {
            const currentName = input.getAttribute('name');
            const newName = currentName.replace(/whatsapp_bot_menu\[\d+\]/, `whatsapp_bot_menu[${index}]`);
            input.setAttribute('name', newName);
        });

        // Build preview
        const enabled = row.querySelector('input[name*="[enabled]"]')?.checked ?? true;
        const label = row.querySelector('input[name*="[label]"]')?.value || '';
        const desc = row.querySelector('input[name*="[description]"]')?.value || '';
        
        if (enabled && label) {
            preview += `${num}. ${label} - ${desc}\n`;
            num++;
        }
    });

    preview += `\nKetik MENU kapan saja untuk kembali.`;
    document.getElementById('bot-preview').innerText = preview;
}

function handleActionChange(select) {
    const row = select.closest('.menu-item-row');
    const submenuContainer = row.querySelector('.submenu-container');
    const linkContainer = row.querySelector('.link-container');
    
    if (select.value === 'submenu') {
        submenuContainer.classList.remove('d-none');
        linkContainer.classList.add('d-none');
    } else if (select.value === 'custom') {
        submenuContainer.classList.add('d-none');
        linkContainer.classList.remove('d-none');
    } else {
        submenuContainer.classList.add('d-none');
        linkContainer.classList.add('d-none');
    }
}

function addMenuRow(data = null) {
    const container = document.getElementById('bot-menu-container');
    const index = container.querySelectorAll('.menu-item-row').length;
    
    const label = data ? data.label : '';
    const desc = data ? data.description : '';
    const action = data ? data.action : 'custom';
    const enabled = data ? (data.enabled ? 'checked' : '') : 'checked';
    const url = data ? (data.url || '') : '';
    const children = data ? (data.children || []) : [];
    
    const html = `
    <div class="menu-item-row bg-slate-50 border border-slate-200 rounded-3 p-3 mb-3 d-flex flex-wrap align-items-center gap-3 animate__animated animate__fadeInUp">
        <div class="d-flex align-items-center gap-3 w-100 mb-2">
            <span class="text-slate-300" style="cursor:grab;"><i class="fas fa-grip-vertical"></i></span>
            <span class="badge bg-success text-white fw-bold px-3 py-2" style="font-size:1rem; min-width:2.2rem;">${index + 1}</span>
            
            <input type="text" name="whatsapp_bot_menu[${index}][label]" value="${label}" 
                class="form-control form-control-sm fw-bold text-slate-800" style="max-width:180px;" placeholder="Contoh: ADMINISTRASI" required>
            
            <input type="text" name="whatsapp_bot_menu[${index}][description]" value="${desc}" 
                class="form-control form-control-sm text-slate-600 flex-grow-1" placeholder="Penjelasan singkat">
            
            <div class="form-check form-switch mb-0">
                <input class="form-check-input" type="checkbox" name="whatsapp_bot_menu[${index}][enabled]" value="1" ${enabled} style="width:2em; height:1.1em;">
            </div>
            
            <button type="button" onclick="removeMenuRow(this)" class="btn btn-link text-danger p-0 ms-1" title="Hapus Item">
                <i class="fas fa-trash-alt"></i>
            </button>
        </div>

        <div class="d-flex align-items-center gap-2 ps-5 w-100">
            <label class="small text-slate-500 fw-semibold" style="min-width: 80px;">Tipe Aksi:</label>
            <select name="whatsapp_bot_menu[${index}][action]" class="form-select form-select-sm border-slate-200 text-slate-700" style="max-width: 250px;" onchange="handleActionChange(this)">
                <option value="administrasi" ${action === 'administrasi' ? 'selected' : ''}>Layanan Administrasi</option>
                <option value="umkm_produk" ${action === 'umkm_produk' ? 'selected' : ''}>Produk UMKM</option>
                <option value="jasa" ${action === 'jasa' ? 'selected' : ''}>Cari Jasa</option>
                <option value="pengaduan" ${action === 'pengaduan' ? 'selected' : ''}>Pengaduan Warga</option>
                <option value="kelola_profil" ${action === 'kelola_profil' ? 'selected' : ''}>Kelola Profil</option>
                <option value="submenu" ${action === 'submenu' ? 'selected' : ''}>Buka Sub-Menu Baru (Berjenjang)</option>
                <option value="custom" ${action === 'custom' ? 'selected' : ''}>Tautan Luar / Link</option>
            </select>

            <div class="submenu-container ${action === 'submenu' ? '' : 'd-none'}">
                <button type="button" onclick="editSubmenu(this)" class="btn btn-outline-success btn-sm rounded-pill px-3">
                    <i class="fas fa-sitemap me-1"></i> Atur Sub-Menu
                </button>
                <input type="hidden" name="whatsapp_bot_menu[${index}][children]" value='${JSON.stringify(children)}' class="submenu-data">
            </div>

            <div class="link-container flex-grow-1 ${action === 'custom' ? '' : 'd-none'}">
                <input type="text" name="whatsapp_bot_menu[${index}][url]" value="${url}" class="form-control form-control-sm border-slate-200" placeholder="https://...">
            </div>
        </div>
    </div>`;
    
    container.insertAdjacentHTML('beforeend', html);
    updateBotPreview();
}

function removeMenuRow(btn) {
    if (confirm('Hapus item menu ini?')) {
        const row = btn.closest('.menu-item-row');
        row.classList.add('animate__fadeOutDown');
        setTimeout(() => {
            row.remove();
            updateBotPreview();
        }, 300);
    }
}

// --- SUBMENU MODAL LOGIC ---

function editSubmenu(btn) {
    activeSubmenuInput = btn.closest('.submenu-container').querySelector('.submenu-data');
    const container = document.getElementById('submenu-items-container');
    container.innerHTML = '';
    
    let children = [];
    try {
        children = JSON.parse(activeSubmenuInput.value || '[]');
    } catch(e) { children = []; }
    
    if (children.length === 0) {
        // Add 2 default empty rows if none exist
        addSubmenuRow();
        addSubmenuRow();
    } else {
        children.forEach(child => addSubmenuRow(child));
    }
    
    new bootstrap.Modal(document.getElementById('submenuModal')).show();
}

function addSubmenuRow(data = null) {
    const container = document.getElementById('submenu-items-container');
    const index = container.querySelectorAll('.submenu-item-row').length;
    
    const label = data ? data.label : '';
    const desc = data ? data.description : '';
    const action = data ? data.action : 'custom';
    const url = data ? (data.url || '') : '';
    
    const html = `
    <div class="submenu-item-row bg-white border border-slate-200 rounded-3 p-3 mb-2 d-flex align-items-center gap-2 shadow-sm">
        <span class="badge bg-light text-slate-400 fw-bold">${index + 1}</span>
        
        <input type="text" class="form-control form-control-sm fw-bold sub-label" value="${label}" placeholder="Label (Spt: STATUS)" style="max-width: 140px;">
        <input type="text" class="form-control form-control-sm sub-desc" value="${desc}" placeholder="Deskripsi singkat" class="flex-grow-1">
        
        <select class="form-select form-select-sm sub-action" style="max-width: 150px;" onchange="handleSubActionChange(this)">
            <option value="custom" ${action === 'custom' ? 'selected' : ''}>Link/Aksi</option>
            <option value="back" ${action === 'back' ? 'selected' : ''}>Kembali</option>
            <option value="administrasi" ${action === 'administrasi' ? 'selected' : ''}>Admin</option>
            <option value="umkm_produk" ${action === 'umkm_produk' ? 'selected' : ''}>UMKM</option>
            <option value="jasa" ${action === 'jasa' ? 'selected' : ''}>Jasa</option>
            <option value="pengaduan" ${action === 'pengaduan' ? 'selected' : ''}>Pengaduan</option>
        </select>
        
        <input type="text" class="form-control form-control-sm sub-url ${action === 'custom' ? '' : 'd-none'}" value="${url}" placeholder="URL" style="max-width: 120px;">
        
        <button type="button" onclick="this.closest('.submenu-item-row').remove()" class="btn btn-link text-danger p-0 ms-1">
            <i class="fas fa-times"></i>
        </button>
    </div>`;
    
    container.insertAdjacentHTML('beforeend', html);
}

function handleSubActionChange(select) {
    const urlInput = select.closest('.submenu-item-row').querySelector('.sub-url');
    if (select.value === 'custom') {
        urlInput.classList.remove('d-none');
    } else {
        urlInput.classList.add('d-none');
    }
}

function saveSubmenuChanges() {
    const container = document.getElementById('submenu-items-container');
    const rows = container.querySelectorAll('.submenu-item-row');
    const children = [];
    
    rows.forEach(row => {
        const label = row.querySelector('.sub-label').value;
        if (!label) return;
        
        children.push({
            label: label,
            description: row.querySelector('.sub-desc').value,
            action: row.querySelector('.sub-action').value,
            url: row.querySelector('.sub-url').value,
            enabled: true
        });
    });
    
    activeSubmenuInput.value = JSON.stringify(children);
    bootstrap.Modal.getInstance(document.getElementById('submenuModal')).hide();
    updateBotPreview();
}

function resetToDefault() {
    Swal.fire({
        title: 'Reset Menu?',
        text: "Semua menu yang Anda buat akan diganti dengan 5 menu standar aplikasi.",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#10b981',
        cancelButtonColor: '#ef4444',
        confirmButtonText: 'Ya, Reset Sekarang!',
        cancelButtonText: 'Batal'
    }).then((result) => {
        if (result.isConfirmed) {
            const container = document.getElementById('bot-menu-container');
            container.innerHTML = '';
            defaultBotMenu.forEach(item => addMenuRow(item));
        }
    });
}

// Run on page load
document.addEventListener('DOMContentLoaded', function() {
    updateBotPreview();

    // Listen to changes on root menu items
    const menuContainer = document.getElementById('bot-menu-container');
    if (menuContainer) {
        menuContainer.addEventListener('input', (e) => {
            if (e.target.closest('.menu-item-row')) updateBotPreview();
        });
        menuContainer.addEventListener('change', (e) => {
            if (e.target.closest('.menu-item-row')) updateBotPreview();
        });
    }
});

function testApiKey(provider) {
    const keyInput = document.getElementById(`${provider}_api_key`);
    const key = keyInput ? keyInput.value : '';
    
    if (!key) {
        Swal.fire('Oopss!', 'Silakan masukkan API Key terlebih dahulu sebelum menguji.', 'warning');
        return;
    }
    
    Swal.fire({
        title: 'Mengecek Koneksi...',
        text: 'Sedang menghubungi server ' + provider.toUpperCase(),
        allowOutsideClick: false,
        didOpen: () => { Swal.showLoading(); }
    });

    const payload = { provider: provider, api_key: key };
    if (provider === 'gemini') {
        const proxyInput = document.getElementById('gemini_api_base_url');
        if (proxyInput) {
            payload.gemini_api_base_url = proxyInput.value.trim();
        }
    }

    fetch("{{ route('kecamatan.settings.ai.test') }}", {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}'
        },
        body: JSON.stringify(payload)
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const msg = data.message || `Koneksi ke ${provider.toUpperCase()} sukses${data.model ? ' (' + data.model + ')' : ''}! API Key siap digunakan.`;
            Swal.fire('Berhasil!', msg, 'success');
        } else {
            Swal.fire('Gagal', data.message || 'API Key tidak valid.', 'error');
        }
    })
    .catch(e => {
        Swal.fire('Error', 'Gagal menghubungi server lokal.', 'error');
    });
}

function syncMemory() {
    Swal.fire({
        title: 'Sinkronkan Memori AI?',
        text: "Ini akan membersihkan cache instruksi lama dan memaksa AI untuk menggunakan data terbaru (seperti nama wilayah atau aturan baru).",
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#4f46e5',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Sinkronkan!',
        cancelButtonText: 'Batal',
        showLoaderOnConfirm: true,
        preConfirm: () => {
            return fetch("{{ route('kecamatan.settings.bot.sync-memory') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            })
            .then(response => {
                if (!response.ok) throw new Error(response.statusText);
                return response.json();
            })
            .catch(error => {
                Swal.showValidationMessage(`Request failed: ${error}`);
            });
        },
        allowOutsideClick: () => !Swal.isLoading()
    }).then((result) => {
        if (result.isConfirmed) {
            Swal.fire({
                icon: 'success',
                title: 'Sinkronisasi Berhasil',
                text: result.value.message,
                footer: result.value.n8n_status === 'success' ? 
                    '<span class="text-success"><i class="fas fa-check-circle me-1"></i> n8n terintegrasi & memori disegarkan.</span>' : 
                    '<span class="text-warning"><i class="fas fa-exclamation-triangle me-1"></i> Cache lokal bersih, namun n8n tidak merespon (cek konfigurasi webhook).</span>'
            });
        }
    });
}

function escapeHtmlSafe(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function loadWhatsappGroups() {
    const btn = document.getElementById('btn-load-wa-groups');
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Memuat Grup...';

    fetch("{{ route('kecamatan.settings.bot.whatsapp-groups') }}", {
        method: 'GET',
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(async r => {
        const data = await r.json();
        if (!r.ok) throw new Error(data.message || ('HTTP ' + r.status));
        return data;
    })
    .then(data => {
        const tbody = document.getElementById('wa-groups-tbody');
        const groups = Array.isArray(data.groups) ? data.groups : [];
        if (groups.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-slate-500">Tidak ada grup WhatsApp ditemukan pada akun GOWA ini.</td></tr>';
        } else {
            tbody.innerHTML = groups.map((g, idx) => {
                const jid = escapeHtmlSafe(g.group_jid);
                const name = escapeHtmlSafe(g.group_name);
                const cat = g.category || 'trantibum';
                const pCount = (g.participant_count !== null && g.participant_count !== undefined) ? g.participant_count : '';
                const pLabel = pCount !== '' ? (pCount + ' orang') : '-';
                const checked = g.is_active ? 'checked' : '';
                return `<tr>
                    <td class="text-center">
                        <input type="hidden" name="wa_groups[${idx}][group_jid]" value="${jid}">
                        <input type="hidden" name="wa_groups[${idx}][group_name]" value="${name}">
                        <input type="hidden" name="wa_groups[${idx}][participant_count]" value="${pCount}">
                        <input type="checkbox" class="form-check-input" name="wa_groups[${idx}][is_active]" value="1" ${checked} style="width:1.25em;height:1.25em;">
                    </td>
                    <td>
                        <div class="fw-semibold text-slate-800">${name}</div>
                        <code class="text-slate-500" style="font-size:0.75rem;">${jid}</code>
                    </td>
                    <td>
                        <select name="wa_groups[${idx}][category]" class="form-select form-select-sm border-slate-300">
                            <option value="trantibum" ${cat === 'trantibum' ? 'selected' : ''}>Trantibum / Siaga</option>
                            <option value="desa" ${cat === 'desa' ? 'selected' : ''}>Perangkat Desa</option>
                            <option value="internal" ${cat === 'internal' ? 'selected' : ''}>Internal Kecamatan</option>
                            <option value="warga" ${cat === 'warga' ? 'selected' : ''}>Grup Warga</option>
                        </select>
                    </td>
                    <td class="text-center text-slate-600">${pLabel}</td>
                    <td class="text-end">
                        <button type="button" class="btn btn-outline-success btn-sm rounded-3" data-jid="${jid}" data-name="${name}" onclick="sendTestWeatherBroadcast(this.dataset.jid, this.dataset.name)">
                            <i class="fas fa-paper-plane me-1"></i>Tes
                        </button>
                    </td>
                </tr>`;
            }).join('');
        }
        Swal.fire({
            icon: 'success',
            title: 'Daftar Grup Dimuat',
            text: data.message + ' Centang grup target lalu klik Simpan Pengaturan.'
        });
    })
    .catch(err => {
        Swal.fire('Gagal Memuat Grup', err.message || 'Pastikan GOWA aktif dan terhubung.', 'error');
    })
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = origHtml;
    });
}

function testBmkgConnection() {
    const adm4 = document.getElementById('bmkg_adm4_code').value;
    const scope = document.getElementById('weather_alert_scope').value;
    const minSeverity = document.getElementById('weather_alert_min_severity').value;

    Swal.fire({
        title: 'Mengambil Data BMKG...',
        text: 'Memeriksa prakiraan ADM4 & peringatan dini CAP XML.',
        allowOutsideClick: false,
        didOpen: () => { Swal.showLoading(); }
    });

    fetch("{{ route('kecamatan.settings.bot.weather.test-bmkg') }}", {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}'
        },
        body: JSON.stringify({ adm4, scope, min_severity: minSeverity })
    })
    .then(r => r.json())
    .then(data => {
        const f = data.forecast || {};
        const a = data.alerts || {};
        const alertList = Array.isArray(a.alerts) ? a.alerts : [];
        let html = '<div class="text-start small">';
        if (f.success) {
            html += `<div class="p-2 rounded mb-2" style="background:#ecfdf5;border:1px solid #a7f3d0;">
                <strong>Prakiraan Lokasi:</strong> ${escapeHtmlSafe(f.location)}<br>
                <strong>Kondisi Saat Ini:</strong> ${escapeHtmlSafe(f.current || '-')} (${escapeHtmlSafe(f.current_temp)}°C, Lembab ${escapeHtmlSafe(f.current_humidity)}%)
            </div>`;
        } else {
            html += `<div class="p-2 rounded mb-2" style="background:#fef2f2;border:1px solid #fecaca;">
                <strong>Prakiraan Gagal:</strong> ${escapeHtmlSafe(f.message || 'Tidak tersedia')}
            </div>`;
        }
        if (a.success) {
            if (alertList.length > 0) {
                html += `<div class="p-2 rounded" style="background:#fffbeb;border:1px solid #fde68a;">
                    <strong>${alertList.length} Peringatan Ekstrem Aktif:</strong><br>` +
                    alertList.map(it => {
                        const polyBadge = it.polygon_verified === true
                            ? ` <span class="badge bg-success text-white ms-1" style="font-size:0.65rem;">&#10003; Poligon GPS</span>`
                            : '';
                        return `• [${escapeHtmlSafe(it.severity)}] ${escapeHtmlSafe(it.title)}${polyBadge}`;
                    }).join('<br>') +
                    `</div>`;
            } else {
                html += `<div class="p-2 rounded" style="background:#f8fafc;border:1px solid #e2e8f0;">
                    <strong>Peringatan Ekstrem:</strong> Tidak ada alert aktif untuk Kec. ${escapeHtmlSafe((a.region && a.region.kecamatan) || 'Target')} saat ini.
                </div>`;
            }
        } else {
            html += `<div class="p-2 rounded" style="background:#fef2f2;border:1px solid #fecaca;">
                <strong>CAP BMKG Gagal:</strong> ${escapeHtmlSafe(a.message || 'Tidak tersedia')}
            </div>`;
        }
        const cc = data.cross_check || {};
        if (cc.success) {
            const probText = cc.next_3h_max_prob !== null && cc.next_3h_max_prob !== undefined ? `${escapeHtmlSafe(cc.next_3h_max_prob)}%` : '-';
            const mmText = cc.current_precipitation_mm !== null && cc.current_precipitation_mm !== undefined ? `${escapeHtmlSafe(cc.current_precipitation_mm)} mm/jam` : '-';
            html += `<div class="p-2 rounded mt-2" style="background:#eff6ff;border:1px solid #bfdbfe;">
                <strong>Pembanding Open-Meteo (GPS):</strong> ${escapeHtmlSafe(cc.current || '-')} (${escapeHtmlSafe(cc.current_temp ?? '-')}°C, Lembab ${escapeHtmlSafe(cc.current_humidity ?? '-')}%)<br>
                <span class="text-muted">Curah hujan saat ini: ${mmText} · Peluang hujan maks. 3 jam: ${probText}</span>
            </div>`;
        }
        const eq = data.earthquake || {};
        if (eq.success && eq.earthquake) {
            const g = eq.earthquake;
            html += `<div class="p-2 rounded mt-2" style="background:#f8fafc;border:1px solid #cbd5e1;">
                <strong>Gempa Terakhir (BMKG TEWS):</strong> M ${escapeHtmlSafe(g.magnitude)}, Kedalaman ${escapeHtmlSafe(g.kedalaman)}<br>
                ${escapeHtmlSafe(g.wilayah)} (${escapeHtmlSafe(g.distance_km ?? '-')} km dari Kec. ${escapeHtmlSafe((eq.region && eq.region.kecamatan) || 'Target')})<br>
                <span class="text-muted">${escapeHtmlSafe(g.tanggal)} ${escapeHtmlSafe(g.jam)} · Dirasakan: ${escapeHtmlSafe(g.dirasakan)}</span>
            </div>`;
        }
        html += `<div class="text-muted mt-2" style="font-size:0.75rem;">Sumber Resmi: BMKG (Badan Meteorologi, Klimatologi, dan Geofisika)</div></div>`;

        Swal.fire({
            icon: data.success ? 'success' : 'error',
            title: 'Hasil Uji Data BMKG',
            html: html,
            width: 540
        });
    })
    .catch(() => {
        Swal.fire('Error', 'Gagal menghubungi server lokal.', 'error');
    });
}

function sendTestWeatherBroadcast(groupJid, groupName) {
    Swal.fire({
        title: 'Kirim Pesan Uji Coba?',
        html: `Pesan uji coba satu arah berlabel <strong>[UJI COBA SISTEM]</strong> akan dikirim ke grup:<br><strong>${escapeHtmlSafe(groupName)}</strong><br><code class="small">${escapeHtmlSafe(groupJid)}</code>`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#0f5c4d',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Kirim Tes',
        cancelButtonText: 'Batal',
        showLoaderOnConfirm: true,
        preConfirm: () => {
            return fetch("{{ route('kecamatan.settings.bot.weather.test-broadcast') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ group_jid: groupJid })
            })
            .then(async r => {
                const data = await r.json();
                if (!r.ok || !data.success) throw new Error(data.message || ('HTTP ' + r.status));
                return data;
            })
            .catch(err => {
                Swal.showValidationMessage(err.message || 'Gagal mengirim pesan uji coba.');
            });
        },
        allowOutsideClick: () => !Swal.isLoading()
    }).then(result => {
        if (result.isConfirmed) {
            Swal.fire({
                icon: 'success',
                title: 'Terkirim!',
                text: result.value.message
            });
        }
    });
}
</script>
@endpush
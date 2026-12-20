@extends('layouts.kecamatan')

@section('title', 'Pengaturan Validasi & Layanan Publik')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<style>
    .da-scope {
        --da-bg: #f8fafc;
        --da-surface: #ffffff;
        --da-subtle: #f1f5f9;
        --da-ink: #0f172a;
        --da-ink-2: #334155;
        --da-muted: #475569;
        --da-border: #e2e8f0;
        --da-border-strong: #cbd5e1;
        --da-accent: #0f5c4d;
        --da-accent-hover: #0b473b;
        --da-accent-soft: #ecfdf5;
        --da-accent-border: #a7f3d0;
        --da-ok-ink: #166534;
        --da-ok-bg: #f0fdf4;
        --da-ok-border: #bbf7d0;
        --da-warn-ink: #9a3412;
        --da-warn-bg: #fff7ed;
        --da-warn-border: #fed7aa;
        --da-err-ink: #991b1b;
        --da-err-bg: #fef2f2;
        --da-err-border: #fecaca;
        --da-radius: 10px;
        --da-radius-sm: 6px;
        color: var(--da-ink);
    }

    .da-mono {
        font-family: 'IBM Plex Mono', ui-monospace, SFMono-Regular, Menlo, monospace;
        font-variant-numeric: tabular-nums;
    }

    .da-page-header {
        border-bottom: 1px solid var(--da-border);
        padding-bottom: 1rem;
        margin-bottom: 1.5rem;
    }

    .da-page-title {
        font-size: 1.45rem;
        font-weight: 700;
        letter-spacing: -0.02em;
        line-height: 1.25;
        color: var(--da-ink);
        margin: 0 0 0.25rem;
    }

    .da-page-sub {
        font-size: 0.875rem;
        color: var(--da-muted);
        margin: 0;
        max-width: 68ch;
    }

    .da-card {
        background: var(--da-surface);
        border: 1px solid var(--da-border);
        border-radius: var(--da-radius);
        overflow: hidden;
        height: 100%;
    }

    .da-card-header {
        padding: 1rem 1.25rem;
        border-bottom: 1px solid var(--da-border);
        background: var(--da-surface);
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 1rem;
    }

    .da-card-title {
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--da-ink);
        margin: 0;
        line-height: 1.3;
    }

    .da-card-desc {
        font-size: 0.8rem;
        color: var(--da-muted);
        margin: 0.2rem 0 0;
    }

    .da-card-body {
        padding: 1.25rem;
    }

    .da-notice-isolation {
        border: 1px solid var(--da-border);
        border-left: 3px solid var(--da-accent);
        background: var(--da-bg);
        border-radius: var(--da-radius-sm);
        padding: 0.85rem 1rem;
        margin-bottom: 1.25rem;
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--da-ink-2);
    }

    .da-notice-isolation strong {
        color: var(--da-ink);
        display: block;
        margin-bottom: 0.15rem;
    }

    .da-label {
        display: block;
        font-size: 0.78rem;
        font-weight: 600;
        color: var(--da-ink);
        margin-bottom: 0.35rem;
        letter-spacing: 0.01em;
    }

    .da-hint {
        font-size: 0.75rem;
        color: var(--da-muted);
        margin-top: 0.35rem;
        line-height: 1.45;
    }

    .da-input,
    .da-select,
    .da-textarea {
        width: 100%;
        background: var(--da-surface);
        border: 1px solid var(--da-border-strong);
        border-radius: var(--da-radius-sm);
        color: var(--da-ink);
        font-size: 0.875rem;
        padding: 0.55rem 0.75rem;
        transition: border-color 140ms ease, box-shadow 140ms ease;
    }

    .da-input:focus,
    .da-select:focus,
    .da-textarea:focus {
        outline: none;
        border-color: var(--da-accent);
        box-shadow: 0 0 0 3px rgba(15, 92, 77, 0.14);
    }

    .da-key-status {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        font-size: 0.75rem;
        font-weight: 600;
        padding: 0.25rem 0.55rem;
        border-radius: var(--da-radius-sm);
        border: 1px solid var(--da-border);
        background: var(--da-bg);
        color: var(--da-ink-2);
    }

    .da-key-status.is-saved {
        background: var(--da-ok-bg);
        border-color: var(--da-ok-border);
        color: var(--da-ok-ink);
    }

    .da-key-status.is-empty {
        background: var(--da-warn-bg);
        border-color: var(--da-warn-border);
        color: var(--da-warn-ink);
    }

    .da-btn-primary {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.45rem;
        background: var(--da-accent);
        color: #ffffff;
        border: 1px solid var(--da-accent);
        border-radius: var(--da-radius-sm);
        padding: 0.6rem 1.25rem;
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        transition: background-color 140ms ease, border-color 140ms ease;
    }

    .da-btn-primary:hover:not(:disabled) {
        background: var(--da-accent-hover);
        border-color: var(--da-accent-hover);
        color: #ffffff;
    }

    .da-btn-primary:focus-visible {
        outline: 2px solid var(--da-accent);
        outline-offset: 2px;
    }

    .da-btn-primary:disabled {
        opacity: 0.6;
        cursor: not-allowed;
    }

    .da-btn-secondary {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.4rem;
        background: var(--da-surface);
        color: var(--da-ink);
        border: 1px solid var(--da-border-strong);
        border-radius: var(--da-radius-sm);
        padding: 0.55rem 0.9rem;
        font-size: 0.8125rem;
        font-weight: 600;
        white-space: nowrap;
        cursor: pointer;
        transition: background-color 140ms ease, border-color 140ms ease;
    }

    .da-btn-secondary:hover:not(:disabled) {
        background: var(--da-bg);
        border-color: var(--da-ink-2);
    }

    .da-btn-secondary:focus-visible {
        outline: 2px solid var(--da-accent);
        outline-offset: 2px;
    }

    .da-btn-secondary:disabled {
        opacity: 0.6;
        cursor: not-allowed;
    }

    .da-test-feedback {
        margin-top: 0.5rem;
        padding: 0.55rem 0.75rem;
        border-radius: var(--da-radius-sm);
        font-size: 0.78rem;
        line-height: 1.45;
        border: 1px solid var(--da-border);
        display: none;
    }

    .da-test-feedback.is-ok {
        display: block;
        background: var(--da-ok-bg);
        border-color: var(--da-ok-border);
        color: var(--da-ok-ink);
    }

    .da-test-feedback.is-err {
        display: block;
        background: var(--da-err-bg);
        border-color: var(--da-err-border);
        color: var(--da-err-ink);
    }

    .da-switch-wrap {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        flex-shrink: 0;
    }

    .da-switch-wrap .form-check-input {
        width: 2.5em;
        height: 1.3em;
        cursor: pointer;
        margin: 0;
    }

    .da-switch-wrap .form-check-input:checked {
        background-color: var(--da-accent);
        border-color: var(--da-accent);
    }

    .da-switch-label {
        font-size: 0.75rem;
        font-weight: 600;
        color: var(--da-ink-2);
        min-width: 58px;
        text-align: right;
    }

    .da-shortcut {
        display: flex;
        align-items: center;
        gap: 0.85rem;
        background: var(--da-surface);
        border: 1px solid var(--da-border);
        border-radius: var(--da-radius);
        padding: 0.9rem 1rem;
        text-decoration: none;
        color: var(--da-ink);
        transition: border-color 140ms ease, background-color 140ms ease;
    }

    .da-shortcut:hover {
        border-color: var(--da-accent);
        background: var(--da-bg);
        color: var(--da-ink);
    }

    .da-shortcut-icon {
        width: 36px;
        height: 36px;
        border-radius: var(--da-radius-sm);
        border: 1px solid var(--da-border);
        background: var(--da-bg);
        color: var(--da-accent);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .da-shortcut-title {
        font-size: 0.875rem;
        font-weight: 600;
        margin: 0;
        color: var(--da-ink);
    }

    .da-shortcut-sub {
        font-size: 0.75rem;
        color: var(--da-muted);
        margin: 0.1rem 0 0;
    }

    .da-alert-err {
        background: var(--da-err-bg);
        border: 1px solid var(--da-err-border);
        border-left: 3px solid var(--da-err-ink);
        color: var(--da-err-ink);
        border-radius: var(--da-radius-sm);
        padding: 0.75rem 1rem;
        font-size: 0.8125rem;
        margin-bottom: 1.25rem;
    }

    .da-mode-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.76rem;
        margin-top: 0.5rem;
    }

    .da-mode-table th,
    .da-mode-table td {
        padding: 0.4rem 0.5rem;
        border-bottom: 1px solid var(--da-border);
        text-align: left;
        vertical-align: top;
    }

    .da-mode-table th {
        font-weight: 600;
        color: var(--da-muted);
        background: var(--da-bg);
        font-size: 0.7rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }

    .da-save-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 0.75rem;
        padding: 0.9rem 1.25rem;
        background: var(--da-bg);
        border: 1px solid var(--da-border);
        border-radius: var(--da-radius);
        margin-top: 1.25rem;
    }

    .da-divider {
        height: 1px;
        background: var(--da-border);
        margin: 1.15rem 0;
    }
</style>
@endpush

@section('content')
    <div class="container-fluid px-4 py-4 da-scope">
        <div class="da-page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
            <div>
                <h1 class="da-page-title">Pengaturan Validasi &amp; Layanan Publik</h1>
                <p class="da-page-sub">Konfigurasi AI khusus pemeriksa awal keaslian dokumen kependudukan dan prosedur standar verifikasi petugas.</p>
            </div>
            <a href="{{ route('kecamatan.pelayanan.inbox') }}" class="da-btn-secondary text-decoration-none">
                <i class="fas fa-inbox"></i> Buka Inbox Berkas
            </a>
        </div>

        @if($errors->any())
            <div class="da-alert-err" role="alert">
                <strong>Periksa kembali isian berikut:</strong>
                <ul class="mb-0 mt-1 ps-3">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('kecamatan.settings.pelayanan.update') }}" method="POST" autocomplete="off">
            @csrf
            @method('PUT')

            <div class="row g-4">
                {{-- Left: Isolated Document Screening AI --}}
                <div class="col-xl-7">
                    <div class="da-card">
                        <div class="da-card-header">
                            <div>
                                <h2 class="da-card-title">Pemeriksa Awal Keaslian Dokumen (AI Khusus)</h2>
                                <p class="da-card-desc">Menyaring dokumen mencurigakan berdasarkan logika data, konsistensi, dan modus pemalsuan M1–M6.</p>
                            </div>
                            <div class="da-switch-wrap form-check form-switch p-0 m-0">
                                <span class="da-switch-label" id="docAiSwitchLabel">
                                    {{ old('is_document_ai_active', $profile->is_document_ai_active) ? 'Aktif' : 'Nonaktif' }}
                                </span>
                                <input class="form-check-input" type="checkbox" name="is_document_ai_active" value="1"
                                    id="is_document_ai_active"
                                    {{ old('is_document_ai_active', $profile->is_document_ai_active) ? 'checked' : '' }}
                                    aria-label="Aktifkan Pemeriksa Awal Dokumen">
                            </div>
                        </div>

                        <div class="da-card-body">
                            <div class="da-notice-isolation">
                                <strong>API Key Terpisah dari AI Bot WhatsApp</strong>
                                Modul ini hanya membaca kunci khusus di halaman ini dan tidak pernah menggunakan kuota atau API Key milik AI Bot WhatsApp. Sistem otomatis menolak bila kunci yang dimasukkan sama dengan kunci Bot.
                            </div>

                            <div class="mb-3">
                                <label for="document_ai_provider" class="da-label">Provider AI Khusus Dokumen</label>
                                @php
                                    $selectedProvider = old('document_ai_provider', $profile->document_ai_provider ?? 'none');
                                    if (!in_array($selectedProvider, ['none', 'gemini', 'openai', 'anthropic'], true)) {
                                        $selectedProvider = 'none';
                                    }
                                @endphp
                                <select name="document_ai_provider" id="document_ai_provider" class="da-select">
                                    <option value="none" {{ $selectedProvider === 'none' ? 'selected' : '' }}>Nonaktifkan</option>
                                    <option value="gemini" {{ $selectedProvider === 'gemini' ? 'selected' : '' }}>Google Gemini — Rekomendasi (Mendukung Gambar &amp; PDF)</option>
                                    <option value="openai" {{ $selectedProvider === 'openai' ? 'selected' : '' }}>OpenAI GPT-4o (Gambar, PDF via konverter server)</option>
                                    <option value="anthropic" {{ $selectedProvider === 'anthropic' ? 'selected' : '' }}>Anthropic Claude (Mendukung Gambar &amp; PDF)</option>
                                </select>
                            </div>

                            <div id="ai_key_section" class="{{ $selectedProvider === 'none' ? 'd-none' : '' }}">
                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-1">
                                    <label for="document_ai_key" class="da-label mb-0">API Key Khusus Pemeriksa Dokumen</label>
                                    @if($hasDocumentAiKey)
                                        <span class="da-key-status is-saved da-mono">
                                            <i class="fas fa-lock"></i> Tersimpan: {{ $maskedDocumentAiKey }}
                                        </span>
                                    @else
                                        <span class="da-key-status is-empty">
                                            <i class="fas fa-exclamation-triangle"></i> Belum diatur
                                        </span>
                                    @endif
                                </div>

                                <div class="d-flex gap-2 align-items-stretch flex-wrap flex-sm-nowrap">
                                    <input type="password"
                                        name="document_ai_key"
                                        id="document_ai_key"
                                        value=""
                                        autocomplete="new-password"
                                        class="da-input da-mono"
                                        placeholder="{{ $hasDocumentAiKey ? 'Kosongkan untuk mempertahankan kunci tersimpan' : 'Tempel API Key khusus pemeriksa dokumen' }}">
                                    <button type="button" id="btnTestDocAi" class="da-btn-secondary">
                                        <i class="fas fa-plug"></i> Uji Koneksi
                                    </button>
                                </div>

                                <div id="testDocAiFeedback" class="da-test-feedback" role="status" aria-live="polite"></div>

                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-2">
                                    <p class="da-hint mb-0">
                                        Kunci disimpan terenkripsi dan tidak pernah ditampilkan kembali ke browser.
                                    </p>
                                    @if($hasDocumentAiKey)
                                        <label class="d-inline-flex align-items-center gap-2 small mb-0" style="cursor: pointer; color: var(--da-err-ink); font-weight: 600;">
                                            <input type="checkbox" name="clear_document_ai_key" value="1" class="form-check-input mt-0">
                                            Hapus kunci tersimpan
                                        </label>
                                    @endif
                                </div>
                            </div>

                            <div class="da-divider"></div>

                            <div>
                                <label class="da-label mb-1">Modus Pemalsuan Bawaan (Aktif)</label>
                                <div class="table-responsive">
                                    <table class="da-mode-table">
                                        <thead>
                                            <tr>
                                                <th style="width: 58px;">Kode</th>
                                                <th>Indikator</th>
                                                <th style="width: 110px;">Target</th>
                                                <th style="width: 78px;">Bobot</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr><td class="da-mono fw-semibold">M1</td><td>Nama/data diedit (font, jarak, ketajaman, warna berbeda)</td><td>Semua</td><td>Tinggi</td></tr>
                                            <tr><td class="da-mono fw-semibold">M2</td><td>KTP/KK model lama tanpa QR/barcode/chip atau tidak sesuai tahun</td><td>KTP, KK</td><td>Sedang</td></tr>
                                            <tr><td class="da-mono fw-semibold">M3</td><td>Fotokopi ditimpa (tepi tempelan, selisih hitam, bayangan garis)</td><td>Nikah, Akta</td><td>Tinggi</td></tr>
                                            <tr><td class="da-mono fw-semibold">M4</td><td>Fotokopi sebagai dokumen utama yang seharusnya asli/legalisir</td><td>Nikah, Akta</td><td>Sedang</td></tr>
                                            <tr><td class="da-mono fw-semibold">M5</td><td>Data antar dokumen tidak sinkron (nama, ejaan, tanggal, orang tua)</td><td>Semua</td><td>Tinggi</td></tr>
                                            <tr><td class="da-mono fw-semibold">M6</td><td>Foto/tanda tangan/cap tempel digital (tepi &amp; resolusi tidak natural)</td><td>Semua</td><td>Sedang</td></tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="mt-3">
                                <label for="document_ai_extra_modes" class="da-label">Modus Tambahan (Opsional — M7 dst.)</label>
                                <textarea name="document_ai_extra_modes"
                                    id="document_ai_extra_modes"
                                    class="da-textarea da-mono"
                                    rows="3"
                                    placeholder="M7. Cap desa tidak sesuai format: warna tinta, posisi tanda tangan, atau redaksi kop surat berbeda. (Domisili, bobot sedang)">{{ old('document_ai_extra_modes', $profile->document_ai_extra_modes) }}</textarea>
                                <p class="da-hint mb-0">
                                    Tambahkan pola modus baru yang ditemukan di lapangan. Teks ini otomatis disisipkan ke daftar modus saat pemeriksaan berjalan.
                                </p>
                            </div>

                            <div class="da-divider"></div>

                            <div>
                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                                    <label for="document_ai_consensus_provider" class="da-label mb-0">AI 3 Hakim Konsensus / Second Opinion (Opsional &amp; Gratis)</label>
                                    @if($hasConsensusKey ?? false)
                                        <span class="da-key-status is-saved da-mono">
                                            <i class="fas fa-lock"></i> Tersimpan: {{ $maskedConsensusKey }}
                                        </span>
                                    @else
                                        <span class="da-key-status">
                                            <i class="fas fa-circle-info"></i> Opsional
                                        </span>
                                    @endif
                                </div>
                                @php
                                    $selectedConsensus = old('document_ai_consensus_provider', $profile->document_ai_consensus_provider ?? 'none');
                                @endphp
                                <select name="document_ai_consensus_provider" id="document_ai_consensus_provider" class="da-select mb-2">
                                    <option value="none" {{ $selectedConsensus === 'none' ? 'selected' : '' }}>Nonaktif (Gunakan AI 1 + AI 2 Gemini saja)</option>
                                    <option value="zai" {{ $selectedConsensus === 'zai' ? 'selected' : '' }}>Z.AI — GLM-4.5-Flash (Rekomendasi Gratis, Beda Keluarga Model)</option>
                                    <option value="groq" {{ $selectedConsensus === 'groq' ? 'selected' : '' }}>Groq — Qwen Free Tier (Sangat Cepat)</option>
                                    <option value="openrouter" {{ $selectedConsensus === 'openrouter' ? 'selected' : '' }}>OpenRouter — Free Router (50 req/hari)</option>
                                </select>
                                <input type="password"
                                    name="document_ai_consensus_key"
                                    id="document_ai_consensus_key"
                                    value=""
                                    autocomplete="new-password"
                                    class="da-input da-mono"
                                    placeholder="{{ ($hasConsensusKey ?? false) ? 'Kosongkan untuk mempertahankan kunci tersimpan' : 'Tempel API Key Z.AI / Groq / OpenRouter (opsional)' }}">
                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-2">
                                    <p class="da-hint mb-0">
                                        Dipanggil otomatis hanya bila dokumen terdeteksi <strong>fotokopi</strong> atau skor risiko berada di zona abu-abu (30–75).
                                    </p>
                                    @if($hasConsensusKey ?? false)
                                        <label class="d-inline-flex align-items-center gap-2 small mb-0" style="cursor: pointer; color: var(--da-err-ink); font-weight: 600;">
                                            <input type="checkbox" name="clear_document_ai_consensus_key" value="1" class="form-check-input mt-0">
                                            Hapus kunci AI 3
                                        </label>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Right: SOP Verifikasi Petugas --}}
                <div class="col-xl-5">
                    <div class="da-card d-flex flex-column">
                        <div class="da-card-header">
                            <div>
                                <h2 class="da-card-title">Prosedur Standar Verifikasi (SOP)</h2>
                                <p class="da-card-desc">Tampil di bagian atas setiap halaman detail berkas sebagai panduan petugas.</p>
                            </div>
                        </div>
                        <div class="da-card-body d-flex flex-column flex-grow-1">
                            <div class="mb-3 d-flex flex-column flex-grow-1">
                                <label for="validation_sop_text" class="da-label">Daftar Langkah Verifikasi</label>
                                <textarea name="validation_sop_text"
                                    id="validation_sop_text"
                                    class="da-textarea flex-grow-1"
                                    rows="12"
                                    style="min-height: 280px;"
                                    placeholder="1. Periksa kesesuaian data dengan dokumen pendukung.&#10;2. Lakukan pengecekan database kependudukan/SIAK.&#10;3. Pastikan tidak ada data ganda atau ketidaksesuaian identitas.&#10;4. Bila hasil pemeriksaan awal AI berstatus SEDANG atau TINGGI, wajib verifikasi fisik asli atau eskalasi ke Disdukcapil.">{{ old('validation_sop_text', $profile->validation_sop_text) }}</textarea>
                            </div>
                            <div class="da-notice-isolation mb-0">
                                <strong>Prinsip Kewenangan Petugas</strong>
                                Pemeriksa AI berfungsi sebagai penyaring awal (bukan pengambil keputusan akhir). Setiap dokumen fotokopi, model lama, atau kualitas gambar rendah wajib menjalani verifikasi lapis kedua oleh petugas berwenang.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="da-save-bar">
                <span class="small" style="color: var(--da-muted);">
                    Perubahan hanya berlaku untuk modul Pemeriksa Awal Dokumen &amp; SOP Layanan; pengaturan AI Bot WhatsApp tidak berubah.
                </span>
                <button type="submit" class="da-btn-primary">
                    <i class="fas fa-save"></i> Simpan Pengaturan Layanan
                </button>
            </div>
        </form>

        <div class="row mt-4 g-3">
            <div class="col-md-4">
                <a href="{{ route('kecamatan.pelayanan.layanan.index') }}" class="da-shortcut">
                    <div class="da-shortcut-icon"><i class="fas fa-list-ul"></i></div>
                    <div>
                        <p class="da-shortcut-title">Daftar Layanan</p>
                        <p class="da-shortcut-sub">Atur persyaratan dan estimasi waktu tiap jenis layanan.</p>
                    </div>
                </a>
            </div>
            <div class="col-md-4">
                <a href="{{ route('kecamatan.pelayanan.faq.index') }}" class="da-shortcut">
                    <div class="da-shortcut-icon"><i class="fas fa-question-circle"></i></div>
                    <div>
                        <p class="da-shortcut-title">FAQ Administrasi</p>
                        <p class="da-shortcut-sub">Kelola referensi jawaban otomatis pertanyaan warga.</p>
                    </div>
                </a>
            </div>
            <div class="col-md-4">
                <a href="{{ route('kecamatan.pelayanan.visitor.index') }}" class="da-shortcut">
                    <div class="da-shortcut-icon"><i class="fas fa-book"></i></div>
                    <div>
                        <p class="da-shortcut-title">Buku Tamu Fisik</p>
                        <p class="da-shortcut-sub">Pantau catatan kehadiran masyarakat di kantor.</p>
                    </div>
                </a>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const providerSelect = document.getElementById('document_ai_provider');
            const keySection = document.getElementById('ai_key_section');
            const activeSwitch = document.getElementById('is_document_ai_active');
            const switchLabel = document.getElementById('docAiSwitchLabel');
            const testBtn = document.getElementById('btnTestDocAi');
            const keyInput = document.getElementById('document_ai_key');
            const feedback = document.getElementById('testDocAiFeedback');

            providerSelect?.addEventListener('change', function () {
                if (this.value === 'none') {
                    keySection.classList.add('d-none');
                } else {
                    keySection.classList.remove('d-none');
                }
            });

            activeSwitch?.addEventListener('change', function () {
                switchLabel.textContent = this.checked ? 'Aktif' : 'Nonaktif';
            });

            testBtn?.addEventListener('click', async function () {
                const provider = providerSelect.value;
                const apiKey = keyInput.value.trim();

                feedback.className = 'da-test-feedback';
                feedback.textContent = '';

                if (provider === 'none') {
                    feedback.className = 'da-test-feedback is-err';
                    feedback.textContent = 'Pilih provider AI terlebih dahulu sebelum menguji koneksi.';
                    return;
                }

                const originalHtml = testBtn.innerHTML;
                testBtn.disabled = true;
                testBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menguji...';

                try {
                    const response = await fetch('{{ route("kecamatan.settings.pelayanan.test-document-ai") }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({ provider, api_key: apiKey })
                    });
                    const data = await response.json();

                    if (response.ok && data.success) {
                        const modelNote = data.model ? ` (Model tersedia: ${data.model})` : '';
                        feedback.className = 'da-test-feedback is-ok';
                        feedback.textContent = (data.message || 'Koneksi berhasil.') + modelNote;
                    } else {
                        feedback.className = 'da-test-feedback is-err';
                        feedback.textContent = data.message || 'Uji koneksi gagal.';
                    }
                } catch (err) {
                    feedback.className = 'da-test-feedback is-err';
                    feedback.textContent = 'Gagal menghubungi server aplikasi saat menguji koneksi.';
                } finally {
                    testBtn.disabled = false;
                    testBtn.innerHTML = originalHtml;
                }
            });
        })();
    </script>
@endsection

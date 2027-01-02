@push('styles')
<style>
.ps-studio {
    --ps-accent: #0f5c4d;
    --ps-accent-hover: #0b473b;
    --ps-accent-soft: #eef6f4;
    --ps-bg: #ffffff;
    --ps-surface: #f8fafc;
    --ps-border: #e2e8f0;
    --ps-border-strong: #cbd5e1;
    --ps-text: #0f172a;
    --ps-muted: #475569;
    --ps-warn-bg: #fffbeb;
    --ps-warn-border: #fde68a;
    --ps-warn-text: #92400e;
    --ps-err-bg: #fef2f2;
    --ps-err-border: #fecaca;
    --ps-err-text: #991b1b;
    --ps-mono: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", monospace;
    width: min(560px, 100vw) !important;
    z-index: 1080 !important;
    color: var(--ps-text);
    background: var(--ps-bg);
}
.offcanvas-backdrop {
    z-index: 1075 !important;
    position: fixed !important;
    inset: 0 !important;
    width: 100vw !important;
    height: 100vh !important;
}
.ps-studio .ps-presets {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 14px;
}
.ps-studio .ps-preset-chip {
    border: 1px solid var(--ps-border-strong);
    background: var(--ps-surface);
    color: var(--ps-text);
    font-size: 0.72rem;
    font-weight: 600;
    padding: 5px 10px;
    border-radius: 999px;
    transition: background-color 120ms ease, border-color 120ms ease, color 120ms ease;
}
.ps-studio .ps-preset-chip:hover,
.ps-studio .ps-preset-chip.is-active {
    background: var(--ps-accent-soft);
    border-color: var(--ps-accent);
    color: var(--ps-accent);
}
.ps-studio .ps-mini-preview {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 8px;
    padding: 8px 10px;
    border: 1px solid var(--ps-border);
    border-radius: 8px;
    background: var(--ps-surface);
}
.ps-studio .ps-mini-thumb {
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    border-radius: 6px;
    object-fit: cover;
    border: 1px solid var(--ps-border);
    background: var(--ps-bg);
}
.ps-studio .ps-mini-thumb-empty {
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    border-radius: 6px;
    border: 1px dashed var(--ps-border-strong);
    background: var(--ps-bg);
    color: var(--ps-muted);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.9rem;
}
.ps-studio .ps-sticky-cta {
    position: sticky;
    bottom: -28px;
    margin: 14px -20px -18px;
    padding: 12px 20px;
    background: rgba(255, 255, 255, 0.96);
    border-top: 1px solid var(--ps-border);
    z-index: 5;
}
.ps-studio .ps-followup-card {
    border: 1px solid #cce3dd;
    background: var(--ps-accent-soft);
    border-radius: 8px;
    padding: 11px 12px;
    margin-top: 12px;
}
.ps-studio .ps-followup-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 6px 0;
    border-top: 1px solid rgba(15, 92, 77, 0.12);
}
.ps-studio .ps-followup-item:first-of-type {
    border-top: 0;
    padding-top: 2px;
}
.ps-studio .ps-header {
    border-bottom: 1px solid var(--ps-border);
    padding: 16px 20px;
}
.ps-studio .ps-title {
    font-size: 1.05rem;
    font-weight: 700;
    letter-spacing: -0.01em;
    color: var(--ps-text);
    margin: 0;
}
.ps-studio .ps-subtitle {
    font-size: 0.78rem;
    color: var(--ps-muted);
    margin: 2px 0 0;
}
.ps-studio .ps-stepper {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 6px;
    padding: 12px 20px;
    background: var(--ps-surface);
    border-bottom: 1px solid var(--ps-border);
}
.ps-studio .ps-step {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--ps-muted);
    padding: 6px 8px;
    border: 1px solid transparent;
    border-radius: 6px;
}
.ps-studio .ps-step-num {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 20px;
    height: 20px;
    flex: 0 0 20px;
    border-radius: 50%;
    font-size: 0.7rem;
    font-variant-numeric: tabular-nums;
    border: 1px solid var(--ps-border-strong);
    background: var(--ps-bg);
    color: var(--ps-muted);
}
.ps-studio .ps-step.is-active {
    color: var(--ps-text);
    background: var(--ps-bg);
    border-color: var(--ps-border);
}
.ps-studio .ps-step.is-active .ps-step-num {
    background: var(--ps-accent);
    border-color: var(--ps-accent);
    color: #ffffff;
}
.ps-studio .ps-step.is-done .ps-step-num {
    background: var(--ps-accent-soft);
    border-color: var(--ps-accent);
    color: var(--ps-accent);
}
.ps-studio .ps-body {
    padding: 18px 20px 28px;
}
.ps-studio .ps-section {
    padding-bottom: 18px;
    margin-bottom: 18px;
    border-bottom: 1px solid var(--ps-border);
}
.ps-studio .ps-section:last-child {
    border-bottom: 0;
    margin-bottom: 0;
    padding-bottom: 0;
}
.ps-studio .ps-section-head {
    display: flex;
    align-items: baseline;
    gap: 8px;
    margin-bottom: 12px;
}
.ps-studio .ps-section-tag {
    font-family: var(--ps-mono);
    font-size: 0.7rem;
    font-weight: 700;
    color: var(--ps-accent);
    background: var(--ps-accent-soft);
    padding: 2px 6px;
    border-radius: 4px;
    font-variant-numeric: tabular-nums;
}
.ps-studio .ps-section-title {
    font-size: 0.88rem;
    font-weight: 700;
    color: var(--ps-text);
    margin: 0;
}
.ps-studio .ps-label {
    font-size: 0.76rem;
    font-weight: 600;
    color: var(--ps-text);
    margin-bottom: 4px;
    display: block;
}
.ps-studio .ps-help {
    font-size: 0.72rem;
    color: var(--ps-muted);
    margin-top: 4px;
    line-height: 1.45;
}
.ps-studio .ps-segment {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 4px;
    padding: 3px;
    background: var(--ps-surface);
    border: 1px solid var(--ps-border);
    border-radius: 8px;
}
.ps-studio .ps-segment button {
    border: 1px solid transparent;
    background: transparent;
    color: var(--ps-muted);
    font-size: 0.78rem;
    font-weight: 600;
    padding: 7px 10px;
    border-radius: 6px;
    transition: background-color 120ms ease, color 120ms ease, border-color 120ms ease;
}
.ps-studio .ps-segment button:hover {
    color: var(--ps-text);
}
.ps-studio .ps-segment button.is-active {
    background: var(--ps-bg);
    color: var(--ps-accent);
    border-color: var(--ps-border);
}
.ps-studio .ps-segment button:focus-visible,
.ps-studio .ps-btn-primary:focus-visible,
.ps-studio .ps-btn-outline:focus-visible,
.ps-studio .ps-details > summary:focus-visible {
    outline: 2px solid var(--ps-accent);
    outline-offset: 2px;
}
.ps-studio .ps-btn-primary {
    background: var(--ps-accent);
    color: #ffffff;
    border: 1px solid var(--ps-accent);
    font-size: 0.84rem;
    font-weight: 600;
    padding: 9px 14px;
    border-radius: 8px;
    transition: background-color 120ms ease;
}
.ps-studio .ps-btn-primary:hover:not(:disabled) {
    background: var(--ps-accent-hover);
    border-color: var(--ps-accent-hover);
    color: #ffffff;
}
.ps-studio .ps-btn-primary:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}
.ps-studio .ps-btn-outline {
    background: var(--ps-bg);
    color: var(--ps-text);
    border: 1px solid var(--ps-border-strong);
    font-size: 0.76rem;
    font-weight: 600;
    padding: 5px 10px;
    border-radius: 6px;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: background-color 120ms ease, border-color 120ms ease, color 120ms ease;
}
.ps-studio .ps-btn-outline:hover:not(:disabled) {
    background: var(--ps-surface);
    border-color: var(--ps-text);
    color: var(--ps-text);
}
.ps-studio .ps-btn-outline.is-copied {
    background: var(--ps-accent-soft);
    border-color: var(--ps-accent);
    color: var(--ps-accent);
}
.ps-studio .ps-context-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    padding: 9px 12px;
    background: var(--ps-accent-soft);
    border: 1px solid #cce3dd;
    border-radius: 8px;
    margin-bottom: 12px;
    font-size: 0.76rem;
}
.ps-studio .ps-details {
    border: 1px solid var(--ps-border);
    border-radius: 8px;
    background: var(--ps-bg);
}
.ps-studio .ps-details > summary {
    cursor: pointer;
    list-style: none;
    padding: 9px 12px;
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--ps-text);
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.ps-studio .ps-details > summary::-webkit-details-marker {
    display: none;
}
.ps-studio .ps-details > summary::after {
    content: "\f078";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    font-size: 0.65rem;
    color: var(--ps-muted);
}
.ps-studio .ps-details[open] > summary {
    border-bottom: 1px solid var(--ps-border);
    background: var(--ps-surface);
    border-radius: 7px 7px 0 0;
}
.ps-studio .ps-details[open] > summary::after {
    transform: rotate(180deg);
}
.ps-studio .ps-details-body {
    padding: 12px;
}
.ps-studio .ps-alert-warn {
    background: var(--ps-warn-bg);
    border: 1px solid var(--ps-warn-border);
    color: var(--ps-warn-text);
    border-radius: 8px;
    padding: 9px 12px;
    font-size: 0.75rem;
    line-height: 1.45;
}
.ps-studio .ps-alert-err {
    background: var(--ps-err-bg);
    border: 1px solid var(--ps-err-border);
    color: var(--ps-err-text);
    border-radius: 8px;
    padding: 9px 12px;
    font-size: 0.76rem;
}
.ps-studio .ps-ref-card {
    display: flex;
    gap: 12px;
    align-items: center;
    padding: 10px 12px;
    border: 1px solid var(--ps-border);
    border-radius: 8px;
    background: var(--ps-surface);
}
.ps-studio .ps-ref-thumb {
    width: 64px;
    height: 64px;
    flex: 0 0 64px;
    border-radius: 6px;
    object-fit: cover;
    border: 1px solid var(--ps-border);
    background: var(--ps-bg);
}
.ps-studio .ps-prompt-card {
    border: 1px solid var(--ps-border);
    border-radius: 8px;
    background: var(--ps-bg);
    padding: 12px;
    margin-bottom: 12px;
}
.ps-studio .ps-prompt-text {
    font-family: var(--ps-mono);
    font-size: 0.74rem;
    line-height: 1.55;
    white-space: pre-wrap;
    word-break: break-word;
    background: var(--ps-surface);
    border: 1px solid var(--ps-border);
    border-radius: 6px;
    padding: 10px 12px;
    color: var(--ps-text);
    user-select: all;
    margin: 0;
}
.ps-studio .ps-num {
    font-variant-numeric: tabular-nums;
}
.ps-studio .ps-meta-row {
    display: flex;
    flex-wrap: wrap;
    gap: 6px 12px;
    font-size: 0.73rem;
    color: var(--ps-muted);
}
.ps-studio .ps-badge-tier {
    font-size: 0.68rem;
    font-weight: 600;
    padding: 2px 7px;
    border-radius: 4px;
    border: 1px solid var(--ps-border);
    background: var(--ps-surface);
    color: var(--ps-muted);
}
.ps-studio .ps-badge-tier.is-ai {
    background: var(--ps-accent-soft);
    border-color: #cce3dd;
    color: var(--ps-accent);
}
.ps-studio .ps-steps {
    padding-left: 18px;
    margin: 0;
    font-size: 0.76rem;
    line-height: 1.6;
    color: var(--ps-muted);
}
.ps-studio .ps-steps li {
    margin-bottom: 3px;
}
.ps-studio .ps-sr-only {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
}
.ps-studio .ps-mode-tabs {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 6px;
    padding: 10px 20px;
    background: var(--ps-bg);
    border-bottom: 1px solid var(--ps-border);
}
.ps-studio .ps-mode-tab {
    border: 1px solid var(--ps-border-strong);
    background: var(--ps-surface);
    color: var(--ps-muted);
    border-radius: 8px;
    padding: 8px 10px;
    font-size: 0.77rem;
    font-weight: 700;
    text-align: center;
    cursor: pointer;
    transition: all .15s ease;
}
.ps-studio .ps-mode-tab.is-active {
    background: var(--ps-accent);
    border-color: var(--ps-accent);
    color: #fff;
}
.ps-studio .fa-guide {
    background: var(--ps-accent-soft);
    border: 1px solid #cce3dd;
    border-radius: 8px;
    padding: 10px 12px;
    font-size: 0.76rem;
    color: #0f3d33;
    line-height: 1.45;
}
.ps-studio .fa-scene-card {
    border: 1px solid var(--ps-border);
    border-radius: 10px;
    background: var(--ps-bg);
    padding: 12px;
    margin-bottom: 12px;
}
.ps-studio .fa-scene-head {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 6px;
    margin-bottom: 8px;
    padding-bottom: 8px;
    border-bottom: 1px solid var(--ps-border);
}
.ps-studio .fa-overlay-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #fef3c7;
    color: #92400e;
    border: 1px solid #fde68a;
    border-radius: 999px;
    padding: 2px 10px;
    font-size: 0.72rem;
    font-weight: 700;
}
.ps-studio .fa-prompt-box {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.74rem;
    line-height: 1.5;
    background: var(--ps-surface);
    border: 1px solid var(--ps-border);
    border-radius: 7px;
    padding: 8px 10px;
    color: var(--ps-text);
    white-space: pre-wrap;
    word-break: break-word;
    margin-bottom: 6px;
}
</style>
@endpush

<div class="offcanvas offcanvas-end ps-studio" tabindex="-1" id="promptStudioOffcanvas" aria-labelledby="promptStudioLabel">
    <div class="offcanvas-header ps-header align-items-start">
        <div>
            <h2 class="ps-title" id="promptStudioLabel">Prompt Studio Produk UMKM</h2>
            <p class="ps-subtitle">Rakit prompt siap salin untuk aplikasi AI foto atau video di luar sistem.</p>
        </div>
        <button type="button" class="btn-close mt-1" data-bs-dismiss="offcanvas" aria-label="Tutup Prompt Studio"></button>
    </div>

    {{-- Mode Switcher: Prompt Cepat vs Paket 5-Angle (Video 15 Detik) --}}
    <div class="ps-mode-tabs" role="tablist" aria-label="Pilih mode Prompt Studio">
        <button type="button" class="ps-mode-tab is-active" id="psTabSingle" role="tab" aria-selected="true">
            <i class="fas fa-clapperboard me-1"></i> Prompt Cepat (1 Klip)
        </button>
        <button type="button" class="ps-mode-tab" id="psTabFiveAngle" role="tab" aria-selected="false">
            <i class="fas fa-layer-group me-1"></i> Paket 5-Angle (15 dtk)
        </button>
    </div>

    <div class="ps-stepper" id="psStepperBar" aria-label="Alur penggunaan">
        <div class="ps-step is-active" id="psStep1">
            <span class="ps-step-num">1</span>
            <span>Atur</span>
        </div>
        <div class="ps-step" id="psStep2">
            <span class="ps-step-num">2</span>
            <span>Salin &amp; Buat</span>
        </div>
        <div class="ps-step" id="psStep3">
            <span class="ps-step-num">3</span>
            <span>Unggah Hasil</span>
        </div>
    </div>

    <div class="offcanvas-body ps-body">
        <div id="psLiveStatus" class="ps-sr-only" aria-live="polite"></div>

        <div id="psSingleFlowWrap">
        {{-- Langkah 1: Konfigurasi --}}
        <section class="ps-section" aria-labelledby="psSec1Title">
            <div class="ps-section-head">
                <span class="ps-section-tag">01</span>
                <h3 class="ps-section-title" id="psSec1Title">Pilih Produk &amp; Aplikasi AI Tujuan</h3>
            </div>

            <div class="ps-context-bar d-none" id="psCampaignContext">
                <div class="text-truncate">
                    <span class="text-muted">Kampanye:</span>
                    <strong id="psCampaignTitle"></strong>
                </div>
                <button type="button" class="ps-btn-outline flex-shrink-0" id="psDetachCampaignBtn">Lepas</button>
            </div>

            <div id="psFormError" class="ps-alert-err d-none mb-3" role="alert"></div>

            <div class="mb-2">
                <span class="ps-label">Preset Cepat (1-Klik)</span>
                <div class="ps-presets" role="group" aria-label="Preset cepat">
                    <button type="button" class="ps-preset-chip" data-preset="reels_video">
                        <i class="fas fa-film me-1"></i> Reels/TikTok (9:16)
                    </button>
                    <button type="button" class="ps-preset-chip" data-preset="packshot_catalog">
                        <i class="fas fa-box-open me-1"></i> Packshot Katalog (1:1)
                    </button>
                    <button type="button" class="ps-preset-chip" data-preset="poster_promo_price">
                        <i class="fas fa-tags me-1"></i> Poster Promo + Harga (4:5)
                    </button>
                    <button type="button" class="ps-preset-chip" data-preset="kuliner_appetizing">
                        <i class="fas fa-fire me-1"></i> Kuliner Menggugah
                    </button>
                    <button type="button" class="ps-preset-chip" data-preset="storyboard_15s">
                        <i class="fas fa-th-list me-1"></i> Storyboard 3 Shot (15 dtk)
                    </button>
                </div>
            </div>

            <div class="mb-3">
                <span class="ps-label">Sumber Data Produk</span>
                <div class="ps-segment" role="tablist" aria-label="Sumber data produk">
                    <button type="button" id="psModeEtalase" class="is-active" data-input-mode="etalase">
                        <i class="fas fa-store me-1"></i> Dari Etalase UMKM
                    </button>
                    <button type="button" id="psModeManual" data-input-mode="manual">
                        <i class="fas fa-pen me-1"></i> Input Manual Cepat
                    </button>
                </div>
            </div>

            <div id="psEtalaseWrap" class="row g-2 mb-3">
                <div class="col-12">
                    <label class="ps-label" for="psUmkmSelect">UMKM</label>
                    <select id="psUmkmSelect" class="form-select form-select-sm"></select>
                </div>
                <div class="col-12">
                    <label class="ps-label" for="psProductSelect">Produk</label>
                    <select id="psProductSelect" class="form-select form-select-sm"></select>
                    <div class="ps-mini-preview" id="psMiniPreview">
                        <div class="ps-mini-thumb-empty" id="psMiniThumbEmpty"><i class="fas fa-image"></i></div>
                        <img src="" alt="Pratinjau foto acuan" class="ps-mini-thumb d-none" id="psMiniThumbImg">
                        <div class="flex-grow-1 min-w-0">
                            <div class="small fw-semibold" id="psPhotoHintTitle">Foto acuan</div>
                            <div class="ps-help mt-0" id="psPhotoHint"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div id="psManualWrap" class="row g-2 mb-3 d-none">
                <div class="col-12">
                    <label class="ps-label" for="psManualProductInput">Nama Produk <span class="text-danger">*</span></label>
                    <input type="text" id="psManualProductInput" class="form-control form-control-sm" maxlength="80" placeholder="Contoh: Keripik Tempe Renyah 200gr">
                </div>
                <div class="col-6">
                    <label class="ps-label" for="psManualBusinessInput">Nama Usaha (opsional)</label>
                    <input type="text" id="psManualBusinessInput" class="form-control form-control-sm" maxlength="80" placeholder="Contoh: Dapur Bu Siti">
                </div>
                <div class="col-6">
                    <label class="ps-label" for="psManualCategorySelect">Kategori UMKM</label>
                    <select id="psManualCategorySelect" class="form-select form-select-sm"></select>
                </div>
                <div class="col-12">
                    <label class="ps-label" for="psManualDescInput">Deskripsi singkat (opsional)</label>
                    <input type="text" id="psManualDescInput" class="form-control form-control-sm" maxlength="240" placeholder="Contoh: kemasan standing pouch bening, rasa pedas daun jeruk">
                </div>
                <div class="col-12">
                    <label class="ps-label" for="psManualPhotoInput">Foto Acuan Produk untuk AI Vision (opsional · JPG/PNG/WEBP ≤ 5 MB)</label>
                    <div class="d-flex align-items-center gap-2">
                        <img id="psManualThumbImg" src="" alt="Preview foto acuan" class="ps-mini-thumb d-none">
                        <input type="file" id="psManualPhotoInput" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
                    </div>
                    <div class="ps-help">Dibaca sementara oleh AI Vision agar warna, bentuk kemasan &amp; label akurat (tidak disimpan ke server). Untuk video mentah dari warga, gunakan tombol <strong>VO &amp; Teks</strong> di kartu kampanye.</div>
                </div>
            </div>

            <div class="mb-3">
                <span class="ps-label">Jenis Hasil</span>
                <div class="ps-segment" role="tablist" aria-label="Jenis hasil media">
                    <button type="button" id="psTypeVideo" class="is-active" data-media-type="video">
                        <i class="fas fa-film me-1"></i> Video (Reels/TikTok)
                    </button>
                    <button type="button" id="psTypeImage" data-media-type="image">
                        <i class="fas fa-image me-1"></i> Foto Produk
                    </button>
                </div>
            </div>

            <div class="mb-3" id="psProductionModeWrap">
                <label class="ps-label" for="psProductionModeSelect">Alur Produksi Video</label>
                <select id="psProductionModeSelect" class="form-select form-select-sm"></select>
                <div class="ps-help" id="psProductionModeHelp">1 klip langsung cocok jika foto produk sudah rapi. Pilih <strong>2-Tahap</strong> jika foto HP masih gelap/berantakan.</div>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-8">
                    <label class="ps-label" for="psEngineSelect">Aplikasi AI Tujuan</label>
                    <select id="psEngineSelect" class="form-select form-select-sm"></select>
                </div>
                <div class="col-4">
                    <label class="ps-label" for="psAspectSelect">Rasio</label>
                    <select id="psAspectSelect" class="form-select form-select-sm">
                        <option value="9:16">9:16 (Vertikal)</option>
                        <option value="1:1">1:1 (Kotak)</option>
                        <option value="4:5">4:5 (Potret IG)</option>
                        <option value="16:9">16:9 (Lebar)</option>
                    </select>
                </div>
                <div class="col-12">
                    <div class="ps-help mt-0" id="psEngineNote"></div>
                </div>
            </div>

            <details class="ps-details mb-3" id="psAdvancedDetails">
                <summary>Pengaturan lanjutan (opsional)</summary>
                <div class="ps-details-body">
                    <div class="row g-2 mb-2">
                        <div class="col-12">
                            <label class="ps-label" for="psStyleSelect">Gaya visual</label>
                            <select id="psStyleSelect" class="form-select form-select-sm"></select>
                        </div>
                        <div class="col-8" id="psMotionWrap">
                            <label class="ps-label" for="psMotionSelect">Gerakan kamera</label>
                            <select id="psMotionSelect" class="form-select form-select-sm"></select>
                        </div>
                        <div class="col-4" id="psDurationWrap">
                            <label class="ps-label" for="psDurationSelect">Durasi</label>
                            <select id="psDurationSelect" class="form-select form-select-sm">
                                <option value="5">5 detik</option>
                                <option value="8">8 detik</option>
                                <option value="10">10 detik</option>
                            </select>
                        </div>
                        <div class="col-8">
                            <label class="ps-label" for="psGoalSelect">Tujuan konten</label>
                            <select id="psGoalSelect" class="form-select form-select-sm"></select>
                        </div>
                        <div class="col-4">
                            <label class="ps-label" for="psVariantsSelect">Variasi</label>
                            <select id="psVariantsSelect" class="form-select form-select-sm">
                                <option value="1">1 prompt</option>
                                <option value="2">2 prompt</option>
                                <option value="3">3 prompt</option>
                            </select>
                        </div>
                        <div class="col-12" id="psAudioWrap">
                            <label class="ps-label" for="psAudioModeSelect">Mode suara video (Veo / Seedance)</label>
                            <select id="psAudioModeSelect" class="form-select form-select-sm"></select>
                        </div>
                    </div>

                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="psIncludeHuman">
                        <label class="form-check-label small" for="psIncludeHuman">Tampilkan tangan/orang mengambil produk</label>
                    </div>

                    <div class="mb-2">
                        <label class="ps-label" for="psLabelTextInput">Teks persis di label kemasan (opsional)</label>
                        <input type="text" id="psLabelTextInput" class="form-control form-control-sm" maxlength="60" placeholder="Contoh: Cangkarok Bu Sri (agar AI tidak salah eja label)">
                    </div>

                    <div>
                        <span class="ps-label">Chip Modifier Visual (1-Klik)</span>
                        <div class="ps-presets mb-2" id="psVisualChips">
                            @foreach(['uap hangat', 'embun dingin', 'daun pisang', 'meja kayu', 'cahaya pagi', 'latar gelap', 'macro tekstur', 'remah renyah', 'biji kopi', 'gaya iklan'] as $vChip)
                                <button type="button" class="ps-preset-chip js-ps-visual-chip" data-chip="{{ $vChip }}">+ {{ ucfirst($vChip) }}</button>
                            @endforeach
                        </div>
                        <label class="ps-label" for="psNotesInput">Catatan tambahan (Bahasa Indonesia)</label>
                        <textarea id="psNotesInput" class="form-control form-control-sm" rows="2" maxlength="300" placeholder="Contoh: tambah daun pisang dan cabai merah, suasana pagi"></textarea>
                    </div>
                </div>
            </details>

            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="psRefineAi" {{ empty($promptStudio['ai_ready']) ? 'disabled' : '' }}>
                <label class="form-check-label small fw-semibold" for="psRefineAi">
                    Sempurnakan dengan AI (analisis foto produk)
                </label>
                <div class="ps-help mt-0">
                    @if(!empty($promptStudio['ai_ready']))
                        Menggunakan API key AI Promosi UMKM terpisah. Bila AI sibuk, sistem otomatis memakai generator lokal.
                    @else
                        Aktifkan AI Promosi UMKM di panel kiri untuk memakai opsi ini. Generator lokal tetap siap dipakai tanpa AI.
                    @endif
                </div>
            </div>

            <div class="ps-sticky-cta">
                <button type="button" class="ps-btn-primary w-100" id="psGenerateBtn">
                    <i class="fas fa-file-alt me-1"></i> Buat Prompt Siap Salin
                </button>
            </div>
        </section>

        {{-- Langkah 2: Hasil Prompt --}}
        <section class="ps-section d-none" id="psResultSection" aria-labelledby="psSec2Title">
            <div class="ps-section-head">
                <span class="ps-section-tag">02</span>
                <h3 class="ps-section-title" id="psSec2Title">Salin Prompt &amp; Buat di Aplikasi AI</h3>
            </div>

            <div id="psWarningsBox" class="d-none mb-3"></div>
            <div id="psRefCardWrap" class="mb-3"></div>
            <div id="psVisionWrap" class="d-none mb-3"></div>
            <div id="psSettingsHintWrap" class="mb-3"></div>
            <div id="psTwoStageWrap" class="d-none mb-3"></div>
            <div id="psVariantsWrap"></div>
            <div id="psFollowUpsWrap" class="d-none"></div>

            <div class="mt-3">
                <div class="ps-label mb-1" id="psStepsTitle">Langkah pakai</div>
                <ol class="ps-steps" id="psStepsList"></ol>
            </div>
        </section>

        {{-- Langkah 3: Unggah Hasil --}}
        <section class="ps-section d-none" id="psUploadSection" aria-labelledby="psSec3Title">
            <div class="ps-section-head">
                <span class="ps-section-tag">03</span>
                <h3 class="ps-section-title" id="psSec3Title">Unggah Hasil Kembali ke Kampanye</h3>
            </div>

            <div id="psUploadNoCampaign" class="ps-alert-warn d-none">
                Untuk langsung mengunggah hasil ke kampanye, buka Prompt Studio lewat tab <strong>Prompt AI</strong> pada kartu kampanye yang ingin diisi, atau gunakan panel <em>Unggah Hasil Video/Foto dari Aplikasi AI</em> di kartu tersebut.
            </div>

            <form id="psAttachForm" method="POST" enctype="multipart/form-data" class="d-none">
                @csrf
                <p class="ps-help mt-0 mb-2">
                    Setelah video atau foto selesai diunduh dari aplikasi AI, unggah ke kampanye <strong id="psAttachTargetName"></strong>. Caption yang sudah ada tidak akan diubah.
                </p>

                <div class="mb-2">
                    <label class="ps-label" for="psUploadVideo">Video pendek (MP4/MOV, maks. 20 MB)</label>
                    <input type="file" id="psUploadVideo" name="social_video" accept="video/mp4,video/quicktime" class="form-control form-control-sm">
                </div>

                <div class="row g-2 mb-2">
                    <div class="col-8">
                        <label class="ps-label" for="psUploadImage">Atau foto poster (JPG/PNG/WEBP, maks. 8 MB)</label>
                        <input type="file" id="psUploadImage" name="poster_image" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
                    </div>
                    <div class="col-4">
                        <label class="ps-label" for="psUploadSlot">Slot poster</label>
                        <select id="psUploadSlot" name="poster_slot" class="form-select form-select-sm">
                            <option value="square">1:1 (FB/IG)</option>
                            <option value="vertical">9:16 (TikTok)</option>
                        </select>
                    </div>
                </div>

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="psUploadAiFlag" name="ai_generated" value="1" checked>
                    <label class="form-check-label small" for="psUploadAiFlag">
                        Tandai media dibuat dengan AI (pengingat label konten AI saat posting)
                    </label>
                </div>

                <button type="submit" class="ps-btn-primary w-100">
                    <i class="fas fa-upload me-1"></i> Simpan Hasil ke Kampanye
                </button>
            </form>
        </section>
        </div>{{-- /psSingleFlowWrap --}}

        {{-- ============================================================ --}}
        {{-- TAB 2: 5-Angle Product Image & Video Prompt Generator (15s)  --}}
        {{-- ============================================================ --}}
        <div id="psFiveAngleWrap" class="d-none">
            <div class="fa-guide mb-3">
                <div class="fw-bold mb-1"><i class="fas fa-route me-1"></i>Alur Mudah 3 Langkah (1 Foto Asli → Video Promo 15 Detik)</div>
                <div><strong>1.</strong> Isi 4 info produk di bawah lalu klik <strong>Generate 5 Paket Prompt</strong>.</div>
                <div><strong>2.</strong> Buat 5 gambar sudut berbeda di <strong>Dreamina / FLUX</strong> memakai 1 foto produk asli yang sama.</div>
                <div><strong>3.</strong> Gerakkan tiap gambar (3 dtk × 5 = 15 dtk) di <strong>Seedance / Kling</strong>, lalu gabungkan di CapCut atau <strong>VO &amp; Teks</strong>.</div>
            </div>

            <div id="faFormError" class="ps-alert-err d-none mb-3" role="alert"></div>

            <section class="ps-section mb-3" aria-labelledby="faSec1Title">
                <div class="ps-section-head">
                    <span class="ps-section-tag">01</span>
                    <h3 class="ps-section-title" id="faSec1Title">Data Produk &amp; Tema Visual</h3>
                </div>

                <div class="mb-2 d-none" id="faEtalaseWrap">
                    <label class="ps-label" for="faEtalaseSelect">Isi Cepat dari Etalase UMKM (opsional)</label>
                    <select id="faEtalaseSelect" class="form-select form-select-sm"></select>
                </div>

                <div class="mb-2">
                    <label class="ps-label" for="faProductName">Nama Produk <span class="text-danger">*</span></label>
                    <input type="text" id="faProductName" class="form-control form-control-sm" maxlength="80" placeholder="Contoh: Cangkarok Renyah Bu Sri 200gr">
                </div>

                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="ps-label" for="faCategory">Kategori Produk</label>
                        <select id="faCategory" class="form-select form-select-sm">
                            @foreach(\App\Services\UmkmFiveAnglePromptService::categoryOptions() as $cKey => $cLabel)
                                <option value="{{ $cKey }}">{{ $cLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="ps-label" for="faTheme">Tema Visual</label>
                        <select id="faTheme" class="form-select form-select-sm">
                            @foreach(\App\Services\UmkmFiveAnglePromptService::themeOptions() as $tKey => $tLabel)
                                <option value="{{ $tKey }}">{{ $tLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="ps-label" for="faAdvantage">Keunggulan Utama Produk (singkat)</label>
                    <input type="text" id="faAdvantage" class="form-control form-control-sm" maxlength="140" placeholder="Contoh: Renyah gurih tanpa pengawet, kemasan higienis">
                </div>

                <button type="button" id="faGenerateBtn" class="ps-btn-primary w-100">
                    <i class="fas fa-magic me-1"></i> Generate 5 Paket Prompt
                </button>
            </section>

            {{-- Hasil 5 Kartu Scene --}}
            <section id="faResultSection" class="ps-section d-none" aria-labelledby="faSec2Title">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <div class="ps-section-head mb-0">
                            <span class="ps-section-tag">02</span>
                            <h3 class="ps-section-title" id="faSec2Title">5 Paket Scene (Total 15 Detik)</h3>
                        </div>
                        <div class="small text-muted" id="faResultSummary">-</div>
                    </div>
                    <div class="d-flex flex-wrap gap-1">
                        <button type="button" id="faCopyAllTextBtn" class="btn btn-sm text-white fw-semibold rounded-3" style="background:#0f5c4d;font-size:0.74rem;">
                            <i class="fas fa-copy me-1"></i> Copy Semua Paket (Teks)
                        </button>
                        <button type="button" id="faCopyAllJsonBtn" class="btn btn-sm btn-outline-secondary fw-semibold rounded-3" style="font-size:0.74rem;">
                            <i class="fas fa-code me-1"></i> Copy JSON
                        </button>
                    </div>
                </div>

                <div id="faCardsContainer"></div>
            </section>
        </div>{{-- /psFiveAngleWrap --}}
    </div>
</div>

@push('scripts')
<script>
(function () {
    function initPromptStudio() {
    const CONFIG = @json($promptStudio);
    const GENERATE_URL = @json(route('kecamatan.umkm.blasting.prompt.generate'));
    const FIVE_ANGLE_URL = @json(route('kecamatan.umkm.blasting.prompt.five-angle'));
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || @json(csrf_token());

    const offcanvasEl = document.getElementById('promptStudioOffcanvas');
    if (!offcanvasEl) return;
    if (offcanvasEl.parentElement !== document.body) {
        document.body.appendChild(offcanvasEl);
    }

    const el = (id) => document.getElementById(id);
    const state = {
        campaignId: null,
        campaignTitle: '',
        attachUrl: null,
        mediaType: 'video',
        inputMode: 'etalase',
    };

    function announce(msg) {
        const live = el('psLiveStatus');
        if (live) live.textContent = msg;
    }

    function setStep(active) {
        [1, 2, 3].forEach((n) => {
            const node = el('psStep' + n);
            if (!node) return;
            node.classList.remove('is-active', 'is-done');
            if (n < active) node.classList.add('is-done');
            else if (n === active) node.classList.add('is-active');
        });
    }

    function clear(node) {
        while (node.firstChild) node.removeChild(node.firstChild);
    }

    function makeEl(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = String(text);
        return node;
    }

    function copyText(text, button, defaultLabel) {
        const done = () => {
            const orig = defaultLabel || button.dataset.origLabel || button.textContent;
            button.dataset.origLabel = orig;
            button.textContent = 'Tersalin';
            button.classList.add('is-copied');
            announce('Teks berhasil disalin.');
            setTimeout(() => {
                button.textContent = orig;
                button.classList.remove('is-copied');
            }, 2000);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done).catch(() => fallbackCopy(text, done));
        } else {
            fallbackCopy(text, done);
        }
    }

    function fallbackCopy(text, onDone) {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.top = '-9999px';
        document.body.appendChild(ta);
        ta.select();
        try {
            document.execCommand('copy');
            onDone();
        } catch (e) {
            announce('Gagal menyalin otomatis. Pilih teks lalu tekan Ctrl+C.');
        }
        document.body.removeChild(ta);
    }

    window.copyPromptQuick = function (btn) {
        const targetId = btn.dataset.copyTarget;
        const text = targetId ? (document.getElementById(targetId)?.textContent || '') : (btn.dataset.copyText || '');
        if (text) copyText(text, btn, btn.dataset.origLabel || 'Salin');
    };

    function populateSelect(select, mapObj) {
        clear(select);
        Object.entries(mapObj || {}).forEach(([val, label]) => {
            const opt = document.createElement('option');
            opt.value = val;
            opt.textContent = String(label);
            select.appendChild(opt);
        });
    }

    function populateUmkms() {
        const sel = el('psUmkmSelect');
        clear(sel);
        if (!CONFIG.umkms || !CONFIG.umkms.length) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = 'Belum ada UMKM aktif';
            sel.appendChild(opt);
            return;
        }
        CONFIG.umkms.forEach((u) => {
            const opt = document.createElement('option');
            opt.value = u.id;
            opt.textContent = u.name + (u.desa ? ' (Desa ' + u.desa + ')' : '');
            sel.appendChild(opt);
        });
    }

    function populateProducts(umkmId, preferredProductId) {
        const sel = el('psProductSelect');
        clear(sel);
        const umkm = (CONFIG.umkms || []).find((u) => String(u.id) === String(umkmId));
        const products = umkm?.products || [];
        if (!products.length) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = 'Profil usaha (belum ada produk tersedia)';
            sel.appendChild(opt);
        } else {
            products.forEach((p) => {
                const opt = document.createElement('option');
                opt.value = p.id;
                opt.textContent = p.name + (p.has_photo ? '' : ' — belum ada foto');
                sel.appendChild(opt);
            });
            if (preferredProductId && products.some((p) => String(p.id) === String(preferredProductId))) {
                sel.value = String(preferredProductId);
            }
        }
        updatePhotoHint();
    }

    function updatePhotoHint() {
        const umkm = (CONFIG.umkms || []).find((u) => String(u.id) === String(el('psUmkmSelect').value));
        const prodId = el('psProductSelect').value;
        const prod = (umkm?.products || []).find((p) => String(p.id) === String(prodId));
        const hint = el('psPhotoHint');
        const title = el('psPhotoHintTitle');
        const thumbImg = el('psMiniThumbImg');
        const thumbEmpty = el('psMiniThumbEmpty');

        const photoUrl = (prod && prod.photo_url) ? prod.photo_url : (umkm && umkm.photo_url ? umkm.photo_url : null);
        if (photoUrl) {
            thumbImg.src = photoUrl;
            thumbImg.classList.remove('d-none');
            thumbEmpty.classList.add('d-none');
        } else {
            thumbImg.removeAttribute('src');
            thumbImg.classList.add('d-none');
            thumbEmpty.classList.remove('d-none');
        }

        if (prod && prod.has_photo) {
            title.textContent = 'Foto produk siap dipakai';
            title.style.color = '#0f5c4d';
            hint.textContent = 'Foto produk terpilih akan menjadi acuan bentuk & label.';
            hint.style.color = '#475569';
        } else if (umkm && umkm.has_photo) {
            title.textContent = 'Memakai foto usaha';
            title.style.color = '#92400e';
            hint.textContent = 'Produk belum punya foto; foto usaha dipakai sebagai acuan.';
            hint.style.color = '#92400e';
        } else {
            title.textContent = 'Belum ada foto acuan';
            title.style.color = '#991b1b';
            hint.textContent = 'Tanpa foto acuan, hasil AI berisiko mengarang bentuk produk.';
            hint.style.color = '#991b1b';
        }
    }

    function setInputMode(mode) {
        state.inputMode = mode === 'manual' ? 'manual' : 'etalase';
        el('psModeEtalase').classList.toggle('is-active', state.inputMode === 'etalase');
        el('psModeManual').classList.toggle('is-active', state.inputMode === 'manual');
        el('psEtalaseWrap').classList.toggle('d-none', state.inputMode !== 'etalase');
        el('psManualWrap').classList.toggle('d-none', state.inputMode !== 'manual');
        if (state.inputMode === 'manual' && state.campaignId) {
            state.campaignId = null;
            state.campaignTitle = '';
            state.attachUrl = null;
            syncCampaignBar();
        }
    }

    function applyQuickPreset(presetKey, clickedBtn) {
        document.querySelectorAll('.ps-preset-chip').forEach((b) => b.classList.remove('is-active'));
        if (clickedBtn) clickedBtn.classList.add('is-active');

        if (presetKey === 'reels_video') {
            setMediaType('video', false);
            el('psEngineSelect').value = 'seedance';
            el('psAspectSelect').value = '9:16';
            el('psStyleSelect').value = 'auto';
            el('psGoalSelect').value = 'hook_ads';
            el('psDurationSelect').value = '5';
        } else if (presetKey === 'packshot_catalog') {
            setMediaType('image', false);
            el('psEngineSelect').value = 'nano_banana';
            el('psAspectSelect').value = '1:1';
            el('psStyleSelect').value = 'marketplace_packshot';
            el('psGoalSelect').value = 'catalog';
        } else if (presetKey === 'poster_promo_price' || presetKey === 'ig_promo') {
            setMediaType('image', false);
            el('psEngineSelect').value = 'nano_banana';
            el('psAspectSelect').value = '4:5';
            el('psStyleSelect').value = 'promo_poster_price';
            el('psGoalSelect').value = 'hook_ads';
        } else if (presetKey === 'kuliner_appetizing') {
            setMediaType('video', false);
            el('psEngineSelect').value = 'seedance';
            el('psAspectSelect').value = '9:16';
            el('psStyleSelect').value = 'kuliner_lifestyle';
            el('psGoalSelect').value = 'hook_ads';
            el('psDurationSelect').value = '5';
            el('psProductionModeSelect').value = 'single';
            const notesEl = el('psNotesInput');
            if (notesEl && !notesEl.value.trim()) {
                notesEl.value = 'uap hangat, meja kayu, cahaya pagi';
            }
        } else if (presetKey === 'storyboard_15s') {
            setMediaType('video', false);
            el('psEngineSelect').value = 'seedance';
            el('psAspectSelect').value = '9:16';
            el('psStyleSelect').value = 'auto';
            el('psGoalSelect').value = 'hook_ads';
            el('psProductionModeSelect').value = 'storyboard_3shot';
        }
        updateEngineNote();
        announce('Preset cepat diterapkan.');
    }

    function populateEngines(mediaType) {
        const sel = el('psEngineSelect');
        const prev = sel.value;
        clear(sel);
        let firstVal = '';
        Object.entries(CONFIG.engines || {}).forEach(([key, cfg]) => {
            if (!cfg[mediaType]) return;
            if (!firstVal) firstVal = key;
            const opt = document.createElement('option');
            opt.value = key;
            opt.textContent = cfg.label;
            sel.appendChild(opt);
        });
        if (prev && Array.from(sel.options).some((o) => o.value === prev)) {
            sel.value = prev;
        } else if (firstVal) {
            sel.value = firstVal;
        }
        updateEngineNote();
    }

    function updateEngineNote() {
        const cfg = (CONFIG.engines || {})[el('psEngineSelect').value];
        el('psEngineNote').textContent = cfg ? cfg.note : '';
    }

    function setMediaType(type, updateAspect) {
        state.mediaType = type === 'image' ? 'image' : 'video';
        el('psTypeVideo').classList.toggle('is-active', state.mediaType === 'video');
        el('psTypeImage').classList.toggle('is-active', state.mediaType === 'image');
        el('psMotionWrap').classList.toggle('d-none', state.mediaType !== 'video');
        el('psDurationWrap').classList.toggle('d-none', state.mediaType !== 'video');
        el('psAudioWrap').classList.toggle('d-none', state.mediaType !== 'video');
        el('psProductionModeWrap').classList.toggle('d-none', state.mediaType !== 'video');
        if (updateAspect) {
            el('psAspectSelect').value = state.mediaType === 'video' ? '9:16' : '1:1';
        }
        populateEngines(state.mediaType);
    }

    function syncCampaignBar() {
        const bar = el('psCampaignContext');
        if (state.campaignId) {
            bar.classList.remove('d-none');
            el('psCampaignTitle').textContent = state.campaignTitle || ('Kampanye #' + state.campaignId);
        } else {
            bar.classList.add('d-none');
        }
    }

    function syncUploadSection(attachUrl, targetName) {
        const sec = el('psUploadSection');
        const noCamp = el('psUploadNoCampaign');
        const form = el('psAttachForm');
        sec.classList.remove('d-none');
        if (attachUrl) {
            noCamp.classList.add('d-none');
            form.classList.remove('d-none');
            form.action = attachUrl;
            el('psAttachTargetName').textContent = targetName || 'terpilih';
        } else {
            form.classList.add('d-none');
            noCamp.classList.remove('d-none');
        }
    }

    function renderResult(data) {
        const sec = el('psResultSection');
        sec.classList.remove('d-none');
        setStep(2);

        // Warnings
        const warnBox = el('psWarningsBox');
        clear(warnBox);
        if (Array.isArray(data.warnings) && data.warnings.length) {
            warnBox.classList.remove('d-none');
            const box = makeEl('div', 'ps-alert-warn');
            const list = makeEl('ul', 'mb-0 ps-3');
            data.warnings.forEach((w) => list.appendChild(makeEl('li', '', w)));
            box.appendChild(list);
            warnBox.appendChild(box);
        } else {
            warnBox.classList.add('d-none');
        }

        // Reference Image
        const refWrap = el('psRefCardWrap');
        clear(refWrap);
        if (data.reference_image && data.reference_image.url) {
            const ref = data.reference_image;
            const card = makeEl('div', 'ps-ref-card');
            const img = document.createElement('img');
            img.src = ref.url;
            img.alt = 'Foto acuan produk';
            img.className = 'ps-ref-thumb';
            card.appendChild(img);

            const info = makeEl('div', 'flex-grow-1 min-w-0');
            info.appendChild(makeEl('div', 'fw-semibold small', ref.source || 'Foto acuan'));
            const dimText = (ref.width && ref.height)
                ? (ref.width + ' × ' + ref.height + ' px · Kategori: ' + (data.category_label || '-'))
                : ('Kategori: ' + (data.category_label || '-'));
            info.appendChild(makeEl('div', 'ps-help mt-0 ps-num', dimText));

            const actions = makeEl('div', 'd-flex flex-wrap gap-2 mt-2');
            const dl = makeEl('a', 'ps-btn-outline', 'Unduh Foto Acuan');
            dl.href = ref.url;
            dl.download = ref.download_name || 'foto-acuan.jpg';
            actions.appendChild(dl);
            if (ref.studio_url) {
                const st = makeEl('a', 'ps-btn-outline', 'Unduh Hasil AI Studio');
                st.href = ref.studio_url;
                st.download = 'studio-' + (ref.download_name || 'produk.jpg');
                actions.appendChild(st);
            }
            info.appendChild(actions);
            card.appendChild(info);
            refWrap.appendChild(card);
        }

        // Vision Detection Summary (when AI Vision analyzed the product photo)
        const visWrap = el('psVisionWrap');
        clear(visWrap);
        if (data.vision && typeof data.vision === 'object') {
            const parts = [];
            if (data.vision.container) parts.push('Kemasan: ' + data.vision.container);
            if (data.vision.dominant_colors) parts.push('Warna: ' + data.vision.dominant_colors);
            if (data.vision.material) parts.push('Bahan: ' + data.vision.material);
            if (data.vision.has_label_text) parts.push('Ada teks label');
            if (parts.length) {
                visWrap.classList.remove('d-none');
                const vBox = makeEl('div', 'ps-context-bar mb-0');
                vBox.appendChild(makeEl('div', 'small', 'Terdeteksi AI dari foto: ' + parts.join(' · ')));
                visWrap.appendChild(vBox);
            } else {
                visWrap.classList.add('d-none');
            }
        } else {
            visWrap.classList.add('d-none');
        }

        // Settings hint + Open external tool
        const targetHint = el('psSettingsHintWrap');
        clear(targetHint);
        const hint = data.settings_hint || {};
        const hintBox = makeEl('div', 'd-flex flex-wrap justify-content-between align-items-center gap-2 p-2 rounded-3');
        hintBox.style.border = '1px solid #e2e8f0';
        hintBox.style.background = '#f8fafc';
        const hintMeta = makeEl('div', 'ps-meta-row');
        if (hint.mode) hintMeta.appendChild(makeEl('span', '', 'Mode: ' + hint.mode));
        if (hint.aspect_ratio) hintMeta.appendChild(makeEl('span', 'ps-num', 'Rasio: ' + hint.aspect_ratio));
        if (hint.duration) hintMeta.appendChild(makeEl('span', 'ps-num', 'Durasi: ' + hint.duration));
        hintBox.appendChild(hintMeta);
        if (hint.tool_url) {
            const openBtn = makeEl('a', 'ps-btn-outline', 'Buka ' + (hint.tool_label || data.engine_label) + ' ');
            openBtn.href = hint.tool_url;
            openBtn.target = '_blank';
            openBtn.rel = 'noopener';
            const icon = makeEl('i', 'fas fa-external-link-alt');
            icon.style.fontSize = '0.68rem';
            openBtn.appendChild(icon);
            hintBox.appendChild(openBtn);
        }
        targetHint.appendChild(hintBox);

        // Two-Stage (Foto Studio -> Video) Card
        const tsWrap = el('psTwoStageWrap');
        clear(tsWrap);
        if (data.two_stage && data.two_stage.stage_a && data.two_stage.stage_b) {
            tsWrap.classList.remove('d-none');
            [data.two_stage.stage_a, data.two_stage.stage_b].forEach((st, sIdx) => {
                const card = makeEl('div', 'ps-prompt-card');
                const head = makeEl('div', 'd-flex flex-wrap justify-content-between align-items-center gap-2 mb-1');
                head.appendChild(makeEl('strong', 'small', st.title || ('Tahap ' + (sIdx === 0 ? 'A' : 'B'))));
                head.appendChild(makeEl('span', 'ps-badge-tier is-ai', st.tool_label || ''));
                card.appendChild(head);
                if (st.tip_id) {
                    card.appendChild(makeEl('div', 'ps-help mt-0 mb-2', st.tip_id));
                }
                card.appendChild(makeEl('pre', 'ps-prompt-text', st.prompt || ''));
                const row = makeEl('div', 'd-flex flex-wrap gap-2 mt-2');
                const cBtn = makeEl('button', 'ps-btn-primary py-1 px-3', sIdx === 0 ? 'Salin Prompt Foto' : 'Salin Prompt Video');
                cBtn.type = 'button';
                cBtn.style.fontSize = '0.76rem';
                cBtn.addEventListener('click', () => copyText(st.prompt || '', cBtn, cBtn.textContent));
                row.appendChild(cBtn);
                if (st.tool_url) {
                    const oBtn = makeEl('a', 'ps-btn-outline', 'Buka ' + (st.tool_label || 'Aplikasi') + ' ↗');
                    oBtn.href = st.tool_url;
                    oBtn.target = '_blank';
                    oBtn.rel = 'noopener';
                    row.appendChild(oBtn);
                }
                card.appendChild(row);
                tsWrap.appendChild(card);
            });
        } else {
            tsWrap.classList.add('d-none');
        }

        // Variants (skip duplicating when two_stage is rendered)
        const vWrap = el('psVariantsWrap');
        clear(vWrap);
        const tierLabel = data.tier && data.tier.startsWith('ai:')
            ? (data.tier.endsWith('_vision') ? 'AI + Analisis Foto' : 'AI Teks')
            : 'Generator Lokal';
        const isAi = Boolean(data.tier && data.tier.startsWith('ai:'));

        (data.two_stage ? [] : (data.variants || [])).forEach((v, idx) => {
            const card = makeEl('div', 'ps-prompt-card');

            const head = makeEl('div', 'd-flex flex-wrap justify-content-between align-items-center gap-2 mb-2');
            const titleGroup = makeEl('div', 'd-flex align-items-center gap-2 flex-wrap');
            const defaultPrefix = v.shot_number ? '' : (((data.variants || []).length > 1 ? 'Variasi ' + (idx + 1) + ': ' : ''));
            titleGroup.appendChild(makeEl('strong', 'small', defaultPrefix + (v.label || 'Prompt')));
            titleGroup.appendChild(makeEl('span', 'ps-badge-tier' + (isAi ? ' is-ai' : ''), tierLabel));
            head.appendChild(titleGroup);
            head.appendChild(makeEl('span', 'ps-num text-muted', (v.char_count || v.prompt.length) + ' karakter'));
            card.appendChild(head);

            if (v.continuity_tip_id) {
                card.appendChild(makeEl('div', 'ps-help mt-0 mb-2', v.continuity_tip_id));
            }

            const pre = makeEl('pre', 'ps-prompt-text', v.prompt);
            card.appendChild(pre);

            const btnRow = makeEl('div', 'd-flex flex-wrap gap-2 mt-2');
            const copyPromptBtn = makeEl('button', 'ps-btn-primary py-1 px-3', 'Salin Prompt');
            copyPromptBtn.type = 'button';
            copyPromptBtn.style.fontSize = '0.76rem';
            copyPromptBtn.addEventListener('click', () => copyText(v.prompt, copyPromptBtn, 'Salin Prompt'));
            btnRow.appendChild(copyPromptBtn);

            if (data.negative_separate && v.negative_prompt) {
                const negBtn = makeEl('button', 'ps-btn-outline', 'Salin Negative');
                negBtn.type = 'button';
                negBtn.addEventListener('click', () => copyText(v.negative_prompt, negBtn, 'Salin Negative'));
                btnRow.appendChild(negBtn);
            }
            if (v.audio_cue) {
                const audBtn = makeEl('button', 'ps-btn-outline', 'Salin Saran Musik');
                audBtn.type = 'button';
                audBtn.addEventListener('click', () => copyText(v.audio_cue, audBtn, 'Salin Saran Musik'));
                btnRow.appendChild(audBtn);
            }
            card.appendChild(btnRow);

            if (data.negative_separate && v.negative_prompt) {
                const negBox = makeEl('div', 'mt-2');
                negBox.appendChild(makeEl('div', 'ps-label mb-1', 'Negative Prompt (tempel di kolom Negative)'));
                negBox.appendChild(makeEl('pre', 'ps-prompt-text', v.negative_prompt));
                card.appendChild(negBox);
            }

            if (v.audio_cue) {
                const audRow = makeEl('div', 'ps-help mt-2 mb-0');
                audRow.appendChild(makeEl('strong', '', 'Saran musik / suara: '));
                audRow.appendChild(document.createTextNode(v.audio_cue));
                card.appendChild(audRow);
            }

            if (v.on_screen_text_suggestion) {
                const txtRow = makeEl('div', 'ps-help mt-1 mb-0');
                txtRow.appendChild(makeEl('strong', '', 'Saran teks di layar (tambahkan di CapCut/TikTok, bukan di prompt): '));
                txtRow.appendChild(document.createTextNode(v.on_screen_text_suggestion));
                card.appendChild(txtRow);
            }

            if (v.explanation_id) {
                const det = document.createElement('details');
                det.className = 'ps-details mt-2';
                const sum = document.createElement('summary');
                sum.textContent = 'Arti prompt (Bahasa Indonesia)';
                const body = makeEl('div', 'ps-details-body small text-muted', v.explanation_id);
                det.appendChild(sum);
                det.appendChild(body);
                card.appendChild(det);
            }

            vWrap.appendChild(card);
        });

        // Nano Banana follow-up quick edit prompts
        const fuWrap = el('psFollowUpsWrap');
        clear(fuWrap);
        if (Array.isArray(data.follow_up_prompts) && data.follow_up_prompts.length) {
            fuWrap.classList.remove('d-none');
            const box = makeEl('div', 'ps-followup-card');
            box.appendChild(makeEl('div', 'ps-label mb-1', 'Prompt perbaikan cepat di chat Gemini (jika hasil pertama meleset)'));
            data.follow_up_prompts.forEach((fu) => {
                const row = makeEl('div', 'ps-followup-item');
                row.appendChild(makeEl('span', 'small', fu.label || 'Perbaikan'));
                const copyFuBtn = makeEl('button', 'ps-btn-outline flex-shrink-0', 'Salin');
                copyFuBtn.type = 'button';
                copyFuBtn.addEventListener('click', () => copyText(fu.prompt, copyFuBtn, 'Salin'));
                row.appendChild(copyFuBtn);
                box.appendChild(row);
            });
            fuWrap.appendChild(box);
        } else {
            fuWrap.classList.add('d-none');
        }

        // Steps
        el('psStepsTitle').textContent = 'Langkah pakai di ' + (data.engine_label || 'aplikasi AI');
        const stepsList = el('psStepsList');
        clear(stepsList);
        (data.steps_id || []).forEach((s) => stepsList.appendChild(makeEl('li', '', s)));

        // Upload section
        const attachUrl = (data.campaign && data.campaign.attach_url) ? data.campaign.attach_url : state.attachUrl;
        const attachName = (data.campaign && data.campaign.title) ? data.campaign.title : state.campaignTitle;
        syncUploadSection(attachUrl, attachName);

        sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
        announce('Prompt selesai dibuat.');
    }

    async function generate() {
        const errBox = el('psFormError');
        errBox.classList.add('d-none');
        const btn = el('psGenerateBtn');
        btn.disabled = true;
        btn.textContent = el('psRefineAi').checked ? 'Merakit & menganalisis foto...' : 'Merakit prompt...';

        const payload = {
            input_mode: state.inputMode,
            media_type: state.mediaType,
            engine: el('psEngineSelect').value,
            aspect_ratio: el('psAspectSelect').value,
            style: el('psStyleSelect').value,
            camera_motion: el('psMotionSelect').value,
            duration: parseInt(el('psDurationSelect').value, 10) || 5,
            goal: el('psGoalSelect').value,
            audio_mode: el('psAudioModeSelect').value,
            production_mode: state.mediaType === 'video' ? el('psProductionModeSelect').value : 'single',
            label_text: el('psLabelTextInput').value.trim(),
            variants: parseInt(el('psVariantsSelect').value, 10) || 1,
            include_human: el('psIncludeHuman').checked,
            extra_notes: el('psNotesInput').value.trim(),
            refine_with_ai: el('psRefineAi').checked,
        };
        if (state.inputMode === 'manual') {
            payload.manual_product_name = el('psManualProductInput').value.trim();
            payload.manual_business_name = el('psManualBusinessInput').value.trim();
            payload.manual_category = el('psManualCategorySelect').value;
            payload.manual_description = el('psManualDescInput').value.trim();
            if (!payload.manual_product_name) {
                errBox.textContent = 'Isi nama produk terlebih dahulu pada mode Input Manual Cepat.';
                errBox.classList.remove('d-none');
                btn.disabled = false;
                btn.textContent = '';
                btn.appendChild(makeEl('i', 'fas fa-file-alt me-1'));
                btn.appendChild(document.createTextNode('Buat Prompt Siap Salin'));
                return;
            }
        } else {
            if (state.campaignId) {
                payload.campaign_id = state.campaignId;
            }
            if (el('psUmkmSelect').value) {
                payload.umkm_id = el('psUmkmSelect').value;
            }
            if (el('psProductSelect').value) {
                payload.umkm_product_id = parseInt(el('psProductSelect').value, 10);
            }
        }

        try {
            const manualPhotoFile = (state.inputMode === 'manual' && el('psManualPhotoInput')?.files?.[0])
                ? el('psManualPhotoInput').files[0]
                : null;
            let fetchOpts;
            if (manualPhotoFile) {
                const fd = new FormData();
                Object.keys(payload).forEach(function (k) {
                    const v = payload[k];
                    if (v === null || v === undefined) return;
                    fd.append(k, typeof v === 'boolean' ? (v ? '1' : '0') : String(v));
                });
                fd.append('manual_photo', manualPhotoFile);
                fetchOpts = {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': CSRF,
                    },
                    body: fd,
                };
            } else {
                fetchOpts = {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': CSRF,
                    },
                    body: JSON.stringify(payload),
                };
            }
            const resp = await fetch(GENERATE_URL, fetchOpts);
            const data = await resp.json();
            if (!resp.ok) {
                const msg = data.message || 'Input belum lengkap. Periksa pilihan UMKM dan aplikasi AI.';
                errBox.textContent = resp.status === 429
                    ? 'Terlalu banyak permintaan dalam 1 menit. Tunggu sebentar lalu coba lagi.'
                    : msg;
                errBox.classList.remove('d-none');
                return;
            }
            renderResult(data);
        } catch (e) {
            errBox.textContent = 'Gagal menghubungi server. Periksa koneksi lalu coba lagi.';
            errBox.classList.remove('d-none');
        } finally {
            btn.disabled = false;
            btn.textContent = '';
            const icon = makeEl('i', 'fas fa-file-alt me-1');
            btn.appendChild(icon);
            btn.appendChild(document.createTextNode('Buat Prompt Siap Salin'));
        }
    }

    // Init
    populateUmkms();
    populateSelect(el('psStyleSelect'), CONFIG.styles);
    populateSelect(el('psMotionSelect'), CONFIG.motions);
    populateSelect(el('psGoalSelect'), CONFIG.goals);
    populateSelect(el('psAudioModeSelect'), CONFIG.audio_modes);
    populateSelect(el('psProductionModeSelect'), CONFIG.production_modes);
    populateSelect(el('psManualCategorySelect'), CONFIG.categories);
    populateProducts(el('psUmkmSelect').value);
    setMediaType('video', true);
    setInputMode((CONFIG.umkms && CONFIG.umkms.length) ? 'etalase' : 'manual');

    el('psModeEtalase').addEventListener('click', () => setInputMode('etalase'));
    el('psModeManual').addEventListener('click', () => setInputMode('manual'));
    document.querySelectorAll('.ps-preset-chip').forEach((chip) => {
        chip.addEventListener('click', () => applyQuickPreset(chip.dataset.preset, chip));
    });

    el('psUmkmSelect').addEventListener('change', () => {
        populateProducts(el('psUmkmSelect').value);
        if (state.campaignId) {
            state.campaignId = null;
            state.campaignTitle = '';
            state.attachUrl = null;
            syncCampaignBar();
        }
    });
    el('psProductSelect').addEventListener('change', updatePhotoHint);
    el('psTypeVideo').addEventListener('click', () => setMediaType('video', true));
    el('psTypeImage').addEventListener('click', () => setMediaType('image', true));
    el('psEngineSelect').addEventListener('change', updateEngineNote);
    el('psGenerateBtn').addEventListener('click', generate);
    el('psDetachCampaignBtn').addEventListener('click', () => {
        state.campaignId = null;
        state.campaignTitle = '';
        state.attachUrl = null;
        syncCampaignBar();
    });

    const uploadVideoInput = el('psUploadVideo');
    if (uploadVideoInput) {
        uploadVideoInput.addEventListener('change', () => {
            if (uploadVideoInput.files[0] && uploadVideoInput.files[0].size > 20 * 1024 * 1024) {
                alert('Ukuran video maksimal 20 MB.');
                uploadVideoInput.value = '';
            }
        });
    }

    window.openPromptStudio = function (opts) {
        opts = opts || {};
        state.campaignId = opts.campaignId || null;
        state.campaignTitle = opts.title || '';
        state.attachUrl = opts.attachUrl || null;
        syncCampaignBar();

        if (opts.umkmId) {
            setInputMode('etalase');
            el('psUmkmSelect').value = String(opts.umkmId);
            populateProducts(opts.umkmId, opts.productId);
        } else if (CONFIG.umkms && CONFIG.umkms.length) {
            setInputMode('etalase');
            populateProducts(el('psUmkmSelect').value);
        } else {
            setInputMode('manual');
        }
        if (opts.mediaType) {
            setMediaType(opts.mediaType, true);
        }
        const manualPhotoEl = el('psManualPhotoInput');
        document.querySelectorAll('.js-ps-visual-chip').forEach(function (chipBtn) {
            if (chipBtn.dataset.bound) return;
            chipBtn.dataset.bound = '1';
            chipBtn.addEventListener('click', function () {
                const kw = chipBtn.getAttribute('data-chip') || '';
                const notesEl = el('psNotesInput');
                if (!kw || !notesEl) return;
                const cur = notesEl.value.trim();
                const parts = cur ? cur.split(/\s*,\s*/).filter(Boolean) : [];
                const idx = parts.findIndex(p => p.toLowerCase() === kw.toLowerCase());
                if (idx >= 0) {
                    parts.splice(idx, 1);
                    chipBtn.classList.remove('is-active');
                } else {
                    parts.push(kw);
                    chipBtn.classList.add('is-active');
                }
                notesEl.value = parts.join(', ');
            });
        });
        const manualThumbEl = el('psManualThumbImg');
        if (manualPhotoEl && !manualPhotoEl.dataset.bound) {
            manualPhotoEl.dataset.bound = '1';
            manualPhotoEl.addEventListener('change', function () {
                const f = manualPhotoEl.files && manualPhotoEl.files[0];
                if (!f) {
                    if (manualThumbEl) manualThumbEl.classList.add('d-none');
                    return;
                }
                if (f.size > 5 * 1024 * 1024) {
                    alert('Ukuran foto acuan maksimal 5 MB.');
                    manualPhotoEl.value = '';
                    if (manualThumbEl) manualThumbEl.classList.add('d-none');
                    return;
                }
                if (manualThumbEl) {
                    manualThumbEl.src = URL.createObjectURL(f);
                    manualThumbEl.classList.remove('d-none');
                }
                const refineCb = el('psRefineAi');
                if (refineCb && !refineCb.disabled) {
                    refineCb.checked = true;
                }
            });
        }
        if (manualPhotoEl) manualPhotoEl.value = '';
        if (manualThumbEl) manualThumbEl.classList.add('d-none');

        // Switch mode tab (Prompt Cepat vs Paket 5-Angle)
        setStudioTab(opts.tab === 'five_angle' ? 'five_angle' : 'single');
        if (opts.productName && el('faProductName')) {
            el('faProductName').value = opts.productName;
        }

        el('psFormError').classList.add('d-none');
        el('psResultSection').classList.add('d-none');
        if (state.attachUrl) {
            syncUploadSection(state.attachUrl, state.campaignTitle);
        } else {
            el('psUploadSection').classList.add('d-none');
        }
        setStep(1);

        bootstrap.Offcanvas.getOrCreateInstance(offcanvasEl).show();
    };

    // ================================================================
    // 5-Angle Product Image & Video Prompt Generator (15-Second Pack)
    // ================================================================
    let faLastResult = null;

    function setStudioTab(tab) {
        const isFive = tab === 'five_angle';
        el('psTabSingle')?.classList.toggle('is-active', !isFive);
        el('psTabFiveAngle')?.classList.toggle('is-active', isFive);
        el('psTabSingle')?.setAttribute('aria-selected', !isFive ? 'true' : 'false');
        el('psTabFiveAngle')?.setAttribute('aria-selected', isFive ? 'true' : 'false');
        el('psStepperBar')?.classList.toggle('d-none', isFive);
        el('psSingleFlowWrap')?.classList.toggle('d-none', isFive);
        el('psFiveAngleWrap')?.classList.toggle('d-none', !isFive);
    }

    el('psTabSingle')?.addEventListener('click', () => setStudioTab('single'));
    el('psTabFiveAngle')?.addEventListener('click', () => setStudioTab('five_angle'));

    // Populate optional "Isi Cepat dari Etalase UMKM" shortcut for 5-Angle tab
    (function populateFiveAngleEtalase() {
        const wrap = el('faEtalaseWrap');
        const sel = el('faEtalaseSelect');
        if (!wrap || !sel || !CONFIG.umkms || !CONFIG.umkms.length) return;
        clear(sel);
        const defOpt = document.createElement('option');
        defOpt.value = '';
        defOpt.textContent = '— Ketik manual di bawah atau pilih dari Etalase —';
        sel.appendChild(defOpt);
        CONFIG.umkms.forEach((u) => {
            if (u.products && u.products.length) {
                u.products.forEach((p) => {
                    const opt = document.createElement('option');
                    opt.value = p.name;
                    opt.textContent = p.name + ' — ' + u.name + (u.desa ? ' (Desa ' + u.desa + ')' : '');
                    sel.appendChild(opt);
                });
            } else {
                const opt = document.createElement('option');
                opt.value = u.name;
                opt.textContent = u.name + (u.desa ? ' (Desa ' + u.desa + ')' : '');
                sel.appendChild(opt);
            }
        });
        wrap.classList.remove('d-none');
        sel.addEventListener('change', function () {
            if (sel.value && el('faProductName')) {
                el('faProductName').value = sel.value;
            }
        });
    })();

    async function copyWithFeedback(text, btn, defaultHtml) {
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(text);
            } else {
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
            }
            btn.textContent = 'Tersalin! ✓';
            announce('Prompt tersalin ke clipboard.');
            setTimeout(() => { btn.innerHTML = defaultHtml; }, 1800);
        } catch (e) {
            btn.textContent = 'Gagal salin';
            setTimeout(() => { btn.innerHTML = defaultHtml; }, 1800);
        }
    }

    function renderFiveAngleCards(data) {
        faLastResult = data;
        const container = el('faCardsContainer');
        const sec = el('faResultSection');
        const summary = el('faResultSummary');
        if (!container || !sec) return;

        clear(container);
        summary.textContent = (data.product_name || '') + ' · ' + (data.category_label || '') + ' · ' + (data.theme_label || '');

        (data.scenes || []).forEach((sc) => {
            const card = document.createElement('div');
            card.className = 'fa-scene-card';

            // Header: Scene Number + Angle Name + Suggested Overlay
            const head = document.createElement('div');
            head.className = 'fa-scene-head';

            const titleWrap = document.createElement('div');
            const numBadge = document.createElement('span');
            numBadge.className = 'badge me-1';
            numBadge.style.background = '#0f5c4d';
            numBadge.style.color = '#fff';
            numBadge.textContent = 'Scene ' + sc.scene_number + ' · ' + sc.duration_sec + ' dtk';

            const angleTitle = document.createElement('span');
            angleTitle.className = 'fw-bold small text-slate-900';
            angleTitle.textContent = sc.angle_name;

            titleWrap.appendChild(numBadge);
            titleWrap.appendChild(angleTitle);

            const overlayPill = document.createElement('span');
            overlayPill.className = 'fa-overlay-pill';
            overlayPill.title = 'Saran teks overlay singkat untuk klip ini';
            overlayPill.textContent = 'Teks Overlay: "' + sc.suggested_caption_overlay + '"';

            head.appendChild(titleWrap);
            head.appendChild(overlayPill);
            card.appendChild(head);

            // Image Prompt Block (Dreamina / FLUX)
            const imgLabelRow = document.createElement('div');
            imgLabelRow.className = 'd-flex justify-content-between align-items-center mb-1';
            const imgLabel = document.createElement('span');
            imgLabel.className = 'ps-label mb-0';
            imgLabel.textContent = 'Prompt Gambar (Dreamina / FLUX)';
            const imgCopyBtn = document.createElement('button');
            imgCopyBtn.type = 'button';
            imgCopyBtn.className = 'btn btn-outline-success btn-sm py-0 px-2 rounded-2 fw-semibold';
            imgCopyBtn.style.fontSize = '0.72rem';
            const imgBtnHtml = '<i class="fas fa-copy me-1"></i>Copy Image Prompt';
            imgCopyBtn.innerHTML = imgBtnHtml;
            imgCopyBtn.addEventListener('click', () => copyWithFeedback(sc.image_prompt, imgCopyBtn, imgBtnHtml));
            imgLabelRow.appendChild(imgLabel);
            imgLabelRow.appendChild(imgCopyBtn);

            const imgBox = document.createElement('div');
            imgBox.className = 'fa-prompt-box';
            imgBox.textContent = sc.image_prompt;

            card.appendChild(imgLabelRow);
            card.appendChild(imgBox);

            // Video Prompt Block (Seedance / Kling)
            const vidLabelRow = document.createElement('div');
            vidLabelRow.className = 'd-flex justify-content-between align-items-center mb-1 mt-2';
            const vidLabel = document.createElement('span');
            vidLabel.className = 'ps-label mb-0';
            vidLabel.textContent = 'Prompt Video (Seedance / Kling)';
            const vidCopyBtn = document.createElement('button');
            vidCopyBtn.type = 'button';
            vidCopyBtn.className = 'btn btn-outline-primary btn-sm py-0 px-2 rounded-2 fw-semibold';
            vidCopyBtn.style.fontSize = '0.72rem';
            const vidBtnHtml = '<i class="fas fa-copy me-1"></i>Copy Video Prompt';
            vidCopyBtn.innerHTML = vidBtnHtml;
            vidCopyBtn.addEventListener('click', () => copyWithFeedback(sc.video_prompt, vidCopyBtn, vidBtnHtml));
            vidLabelRow.appendChild(vidLabel);
            vidLabelRow.appendChild(vidCopyBtn);

            const vidBox = document.createElement('div');
            vidBox.className = 'fa-prompt-box mb-0';
            vidBox.textContent = sc.video_prompt;

            card.appendChild(vidLabelRow);
            card.appendChild(vidBox);

            container.appendChild(card);
        });

        sec.classList.remove('d-none');
        sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    el('faGenerateBtn')?.addEventListener('click', async function () {
        const errBox = el('faFormError');
        const btn = el('faGenerateBtn');
        const productName = (el('faProductName')?.value || '').trim();
        errBox.classList.add('d-none');

        if (!productName) {
            errBox.textContent = 'Isi Nama Produk terlebih dahulu sebelum membuat 5 paket prompt.';
            errBox.classList.remove('d-none');
            el('faProductName')?.focus();
            return;
        }

        btn.disabled = true;
        const origHtml = '<i class="fas fa-magic me-1"></i> Generate 5 Paket Prompt';
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Merakit 5 Paket Prompt...';

        try {
            const resp = await fetch(FIVE_ANGLE_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF,
                },
                body: JSON.stringify({
                    product_name: productName,
                    category: el('faCategory')?.value || 'kuliner',
                    advantage: (el('faAdvantage')?.value || '').trim(),
                    theme: el('faTheme')?.value || 'minimalis',
                }),
            });
            const data = await resp.json();
            if (!resp.ok || !data.success) {
                errBox.textContent = data.message || 'Gagal merakit 5 paket prompt. Periksa input Anda.';
                errBox.classList.remove('d-none');
                return;
            }
            renderFiveAngleCards(data);
        } catch (e) {
            errBox.textContent = 'Gagal menghubungi server. Periksa koneksi lalu coba lagi.';
            errBox.classList.remove('d-none');
        } finally {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    });

    el('faCopyAllTextBtn')?.addEventListener('click', function () {
        if (!faLastResult || !faLastResult.scenes) return;
        const lines = [
            'PAKET 5-ANGLE PROMPT PRODUK UMKM (VIDEO 15 DETIK)',
            'Produk: ' + faLastResult.product_name,
            'Kategori: ' + faLastResult.category_label + ' | Tema: ' + faLastResult.theme_label,
            '========================================',
            '',
        ];
        faLastResult.scenes.forEach((sc) => {
            lines.push('SCENE ' + sc.scene_number + ' (' + sc.duration_sec + ' dtk) — ' + sc.angle_name);
            lines.push('Teks Overlay: ' + sc.suggested_caption_overlay);
            lines.push('[Prompt Gambar - Dreamina/FLUX]:');
            lines.push(sc.image_prompt);
            lines.push('[Prompt Video - Seedance/Kling]:');
            lines.push(sc.video_prompt);
            lines.push('');
        });
        copyWithFeedback(lines.join('\n'), this, '<i class="fas fa-copy me-1"></i> Copy Semua Paket (Teks)');
    });

    el('faCopyAllJsonBtn')?.addEventListener('click', function () {
        if (!faLastResult || !faLastResult.scenes) return;
        copyWithFeedback(JSON.stringify(faLastResult.scenes, null, 2), this, '<i class="fas fa-code me-1"></i> Copy JSON');
    });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPromptStudio);
    } else {
        initPromptStudio();
    }
})();
</script>
@endpush

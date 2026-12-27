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
    color: var(--ps-text);
    background: var(--ps-bg);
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

    <div class="ps-stepper" aria-label="Alur penggunaan">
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

            <div class="row g-2 mb-3">
                <div class="col-12">
                    <label class="ps-label" for="psUmkmSelect">UMKM</label>
                    <select id="psUmkmSelect" class="form-select form-select-sm"></select>
                </div>
                <div class="col-12">
                    <label class="ps-label" for="psProductSelect">Produk</label>
                    <select id="psProductSelect" class="form-select form-select-sm"></select>
                    <div class="ps-help" id="psPhotoHint"></div>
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
                    </div>

                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="psIncludeHuman">
                        <label class="form-check-label small" for="psIncludeHuman">Tampilkan tangan/orang mengambil produk</label>
                    </div>

                    <div>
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

            <button type="button" class="ps-btn-primary w-100" id="psGenerateBtn">
                <i class="fas fa-file-alt me-1"></i> Buat Prompt Siap Salin
            </button>
        </section>

        {{-- Langkah 2: Hasil Prompt --}}
        <section class="ps-section d-none" id="psResultSection" aria-labelledby="psSec2Title">
            <div class="ps-section-head">
                <span class="ps-section-tag">02</span>
                <h3 class="ps-section-title" id="psSec2Title">Salin Prompt &amp; Buat di Aplikasi AI</h3>
            </div>

            <div id="psWarningsBox" class="d-none mb-3"></div>
            <div id="psRefCardWrap" class="mb-3"></div>
            <div id="psSettingsHintWrap" class="mb-3"></div>
            <div id="psVariantsWrap"></div>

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
    </div>
</div>

@push('scripts')
<script>
(function () {
    const CONFIG = @json($promptStudio);
    const GENERATE_URL = @json(route('kecamatan.umkm.blasting.prompt.generate'));
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || @json(csrf_token());

    const offcanvasEl = document.getElementById('promptStudioOffcanvas');
    if (!offcanvasEl) return;

    const el = (id) => document.getElementById(id);
    const state = {
        campaignId: null,
        campaignTitle: '',
        attachUrl: null,
        mediaType: 'video',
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
        if (prod && prod.has_photo) {
            hint.textContent = 'Foto produk tersedia sebagai foto acuan.';
            hint.style.color = '#0f5c4d';
        } else if (umkm && umkm.has_photo) {
            hint.textContent = 'Produk belum punya foto; foto usaha akan dipakai sebagai acuan.';
            hint.style.color = '#92400e';
        } else {
            hint.textContent = 'Belum ada foto acuan. Hasil AI berisiko mengarang bentuk produk.';
            hint.style.color = '#991b1b';
        }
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

        // Variants
        const vWrap = el('psVariantsWrap');
        clear(vWrap);
        const tierLabel = data.tier && data.tier.startsWith('ai:')
            ? (data.tier.endsWith('_vision') ? 'AI + Analisis Foto' : 'AI Teks')
            : 'Generator Lokal';
        const isAi = Boolean(data.tier && data.tier.startsWith('ai:'));

        (data.variants || []).forEach((v, idx) => {
            const card = makeEl('div', 'ps-prompt-card');

            const head = makeEl('div', 'd-flex flex-wrap justify-content-between align-items-center gap-2 mb-2');
            const titleGroup = makeEl('div', 'd-flex align-items-center gap-2 flex-wrap');
            titleGroup.appendChild(makeEl('strong', 'small', ((data.variants || []).length > 1 ? 'Variasi ' + (idx + 1) + ': ' : '') + (v.label || 'Prompt')));
            titleGroup.appendChild(makeEl('span', 'ps-badge-tier' + (isAi ? ' is-ai' : ''), tierLabel));
            head.appendChild(titleGroup);
            head.appendChild(makeEl('span', 'ps-num text-muted', (v.char_count || v.prompt.length) + ' karakter'));
            card.appendChild(head);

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
            media_type: state.mediaType,
            engine: el('psEngineSelect').value,
            aspect_ratio: el('psAspectSelect').value,
            style: el('psStyleSelect').value,
            camera_motion: el('psMotionSelect').value,
            duration: parseInt(el('psDurationSelect').value, 10) || 5,
            goal: el('psGoalSelect').value,
            variants: parseInt(el('psVariantsSelect').value, 10) || 1,
            include_human: el('psIncludeHuman').checked,
            extra_notes: el('psNotesInput').value.trim(),
            refine_with_ai: el('psRefineAi').checked,
        };
        if (state.campaignId) {
            payload.campaign_id = state.campaignId;
        }
        if (el('psUmkmSelect').value) {
            payload.umkm_id = el('psUmkmSelect').value;
        }
        if (el('psProductSelect').value) {
            payload.umkm_product_id = parseInt(el('psProductSelect').value, 10);
        }

        try {
            const resp = await fetch(GENERATE_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF,
                },
                body: JSON.stringify(payload),
            });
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
    populateProducts(el('psUmkmSelect').value);
    setMediaType('video', true);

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
            el('psUmkmSelect').value = String(opts.umkmId);
            populateProducts(opts.umkmId, opts.productId);
        } else {
            populateProducts(el('psUmkmSelect').value);
        }
        if (opts.mediaType) {
            setMediaType(opts.mediaType, true);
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
})();
</script>
@endpush

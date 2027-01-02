@extends('layouts.kecamatan')

@section('title', 'Penyaringan & Saran Pemeriksaan Awal Dokumen')

@push('styles')
<style>
    .ad-dropzone {
        border: 2px dashed #cbd5e1;
        border-radius: 12px;
        background: #f8fafc;
        padding: 1.75rem 1.25rem;
        text-align: center;
        cursor: pointer;
        transition: border-color 140ms ease, background-color 140ms ease;
    }
    .ad-dropzone:hover,
    .ad-dropzone.is-dragover {
        border-color: #0f5c4d;
        background: #ecfdf5;
    }
    .ad-preview-box {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        background: #f8fafc;
        min-height: 260px;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
    }
    .ad-preview-box img {
        max-width: 100%;
        max-height: 460px;
        object-fit: contain;
        display: block;
    }
    .ad-badge-asli {
        background: #dcfce7;
        color: #166534;
        border: 1px solid #bbf7d0;
    }
    .ad-badge-mencurigakan {
        background: #fef3c7;
        color: #92400e;
        border: 1px solid #fde68a;
    }
    .ad-badge-palsu {
        background: #fee2e2;
        color: #991b1b;
        border: 1px solid #fecaca;
    }
    .ad-badge-unknown {
        background: #e2e8f0;
        color: #334155;
        border: 1px solid #cbd5e1;
    }
    .ad-kv-table td {
        padding: 0.45rem 0.65rem;
        border-bottom: 1px solid #f1f5f9;
        font-size: 0.84rem;
    }
    .ad-kv-table td:first-child {
        width: 38%;
        color: #475569;
        font-weight: 600;
    }
</style>
@endpush

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h1 class="fw-bold fs-3 text-slate-900 mb-1">Penyaringan &amp; Saran Pemeriksaan Dokumen</h1>
            <p class="text-slate-500 small mb-0">
                Alat bantu penyaringan awal (<strong>Validasi Deterministik + OpenCV + 1-Pass Cloud AI hemat token</strong>). Sistem hanya memberi <strong>saran indikasi</strong>, bukan vonis asli/palsu — keputusan akhir sepenuhnya pada petugas.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <span class="badge {{ ($forensicHealth['available'] ?? false) ? 'ad-badge-asli' : 'ad-badge-mencurigakan' }} px-3 py-2">
                <i class="fas fa-microchip me-1"></i>
                OpenCV Forensik: {{ ($forensicHealth['available'] ?? false) ? 'Aktif' : 'Fallback Mode' }}
            </span>
            <span class="badge {{ $consensusActive ? 'ad-badge-asli' : 'bg-light text-slate-600 border' }} px-3 py-2">
                <i class="fas fa-scale-balanced me-1"></i>
                AI 3 Konsensus: {{ $consensusActive ? strtoupper($profile->document_ai_consensus_provider) : 'Opsional' }}
            </span>
            <span class="badge bg-light text-slate-700 border px-3 py-2" title="Total pemakaian token AI pada audit mandiri">
                <i class="fas fa-coins me-1 text-warning"></i>
                Token AI: {{ number_format($tokensToday ?? 0) }} hari ini · {{ number_format($tokensThisMonth ?? 0) }} bulan ini
            </span>
            <a href="{{ route('kecamatan.settings.pelayanan') }}" class="btn btn-outline-secondary btn-sm rounded-3 px-3">
                <i class="fas fa-cog me-1"></i> Pengaturan AI
            </a>
        </div>
    </div>

    <div class="row g-4">
        {{-- Left Column: Upload Form & Single Preview --}}
        <div class="col-lg-5">
            <div class="card border shadow-sm rounded-4 mb-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h6 class="fw-bold text-slate-900 mb-0"><i class="fas fa-upload me-2" style="color:#0f5c4d;"></i>Unggah Dokumen untuk Diaudit</h6>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Mode unggah">
                        <button type="button" id="btnModeSingle" class="btn btn-dark px-2 py-1" style="font-size:0.74rem;">1 Dokumen</button>
                        <button type="button" id="btnModeBundle" class="btn btn-outline-secondary px-2 py-1" style="font-size:0.74rem;">Paket Berkas (2–6)</button>
                    </div>
                </div>
                <div class="card-body p-4">
                    <form id="auditUploadForm" enctype="multipart/form-data">
                        @csrf
                        <div id="bundleModeHint" class="alert alert-light border rounded-3 py-2 px-3 small text-slate-700 mb-3 d-none" style="border-color:#cbd5e1;">
                            <i class="fas fa-layer-group me-1 text-primary"></i>
                            <strong>Mode Paket Berkas:</strong> pilih 2–6 syarat sekaligus (mis. KTP + KK + Buku Nikah + SKL / Ijazah / Surat Pindah). Sistem akan memeriksa tiap berkas lalu <strong>membandingkan konsistensi NIK, Nama, Tanggal Lahir, Anggota KK, &amp; Ayah/Ibu</strong> antar-dokumen.
                        </div>
                        <div class="ad-dropzone mb-3" id="auditDropzone">
                            <input type="file" name="document" id="auditFileInput" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" class="d-none" required>
                            <i class="fas fa-file-shield fa-2x mb-2" style="color:#0f5c4d;"></i>
                            <div class="fw-semibold text-slate-800 small" id="dropzoneTitle">Tarik &amp; lepas file di sini atau klik untuk memilih</div>
                            <div class="text-slate-500 mt-1" style="font-size:0.75rem;">JPG, PNG, WebP, atau PDF (maks. 10 MB per file) — KTP-el, KK, Akta, Buku Nikah, SKL, Ijazah, Surat Kematian, Surat Pindah</div>
                            <div id="selectedFileName" class="mt-2 small fw-semibold" style="color:#0f5c4d;"></div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold text-slate-700 mb-1">Jenis Layanan (Opsional)</label>
                                <input type="text" name="jenis_layanan" class="form-control form-control-sm" placeholder="Contoh: Pembuatan KK">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold text-slate-700 mb-1">NIK Pemohon (Opsional)</label>
                                <input type="text" name="nik" maxlength="20" class="form-control form-control-sm" placeholder="Untuk cocok silang">
                            </div>
                        </div>

                        <div id="pdfPagePickerWrap" class="mb-3 d-none">
                            <label class="form-label small fw-semibold text-slate-700 mb-1">Halaman PDF yang Diperiksa (untuk PDF multi-halaman)</label>
                            <select name="pdf_page" id="pdfPageSelect" class="form-select form-select-sm">
                                <option value="1" selected>Halaman 1 (Default)</option>
                                <option value="2">Halaman 2</option>
                                <option value="3">Halaman 3</option>
                                <option value="4">Halaman 4</option>
                                <option value="5">Halaman 5</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-slate-700 mb-1">Catatan Petugas (Opsional)</label>
                            <textarea name="catatan_petugas" rows="2" class="form-control form-control-sm" placeholder="Mis. tahun terbit lama, atau area yang tampak janggal..."></textarea>
                        </div>

                        <button type="submit" id="btnRunAudit" class="btn w-100 text-white fw-semibold rounded-3 py-2" style="background:#0f5c4d;">
                            <i class="fas fa-magnifying-glass me-1"></i> Jalankan Pemeriksaan Awal
                        </button>
                    </form>

                    <div id="auditErrorAlert" class="alert alert-danger small rounded-3 py-2 px-3 mt-3 d-none mb-0"></div>
                </div>
            </div>

            {{-- Single Document Preview (no comparison heatmap in UI per spec) --}}
            <div class="card border shadow-sm rounded-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold text-slate-900 mb-0"><i class="fas fa-image me-2 text-secondary"></i>Pratinjau Dokumen yang Diunggah</h6>
                    <span id="previewMetaLabel" class="small text-slate-500"></span>
                </div>
                <div class="card-body p-3">
                    <div class="ad-preview-box" id="singlePreviewBox">
                        <div class="text-center text-slate-400 small px-3">
                            <i class="fas fa-file-image fa-2x mb-2 opacity-50"></i>
                            <div>Pratinjau dokumen akan tampil di sini setelah file diunggah atau dipilih dari riwayat audit.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Right Column: Bundle Consistency, Audit Result & History --}}
        <div class="col-lg-7">
            <div id="bundleSummaryCard" class="card border shadow-sm rounded-4 mb-4 d-none" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h6 class="fw-bold text-slate-900 mb-0"><i class="fas fa-layer-group me-2" style="color:#0f5c4d;"></i>Perbandingan Konsistensi Paket Berkas</h6>
                    <span id="bundleStatusBadge" class="badge ad-badge-unknown">-</span>
                </div>
                <div class="card-body p-4" id="bundleSummaryBody"></div>
            </div>

            <div class="card border shadow-sm rounded-4 mb-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h6 class="fw-bold text-slate-900 mb-0"><i class="fas fa-clipboard-check me-2" style="color:#0f5c4d;"></i>Saran Pemeriksaan Awal</h6>
                    <span id="resultTimestamp" class="small text-slate-500"></span>
                </div>
                <div class="card-body p-4" id="auditResultBody">
                    <div class="text-center text-slate-500 py-5">
                        <i class="fas fa-shield-halved fa-2x mb-2 opacity-50"></i>
                        <div class="small">Belum ada dokumen dipilih. Unggah file pada formulir atau klik salah satu riwayat di bawah.</div>
                    </div>
                </div>
            </div>

            {{-- Audit History --}}
            <div class="card border shadow-sm rounded-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold text-slate-900 mb-0"><i class="fas fa-clock-rotate-left me-2 text-secondary"></i>Riwayat Audit Mandiri</h6>
                    <span id="auditHistoryCount" data-count="{{ $audits->total() }}" class="badge bg-light text-slate-700 border">{{ $audits->total() }} riwayat</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead style="background:#f8fafc;">
                            <tr class="text-slate-600">
                                <th class="ps-4">Dokumen &amp; Waktu</th>
                                <th>Status</th>
                                <th>Skor Kewajaran</th>
                                <th class="text-end pe-4">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="auditHistoryBody">
                            @forelse($audits as $row)
                                @php
                                    $norm = \App\Models\DocumentScreening::normalizeAdvisoryStatus($row->status_final);
                                    $rowSourceVerified = $row->isSourceVerified();
                                    $lbl = ($norm === \App\Models\DocumentScreening::STATUS_NO_INDICATION && $row->isCryptoSourceVerified())
                                        ? 'Terverifikasi TTE BSrE'
                                        : (($norm === \App\Models\DocumentScreening::STATUS_NO_INDICATION && $row->isOfficerSourceVerified())
                                            ? 'Wajar & Terverifikasi Petugas'
                                            : \App\Models\DocumentScreening::advisoryLabel($norm));
                                    $cls = match($norm) {
                                        \App\Models\DocumentScreening::STATUS_NO_INDICATION => $rowSourceVerified ? 'ad-badge-asli' : 'ad-badge-mencurigakan',
                                        \App\Models\DocumentScreening::STATUS_STRONG_INDICATION => 'ad-badge-palsu',
                                        \App\Models\DocumentScreening::STATUS_CANNOT_ASSESS => 'ad-badge-unknown',
                                        default => 'ad-badge-mencurigakan',
                                    };
                                    $rowRes = $row->result_json ?? [];
                                    $rowScore = isset($rowRes['skor_kewajaran'])
                                        ? (int) $rowRes['skor_kewajaran']
                                        : max(0, min(100, 100 - (int) $row->skor));
                                @endphp
                                <tr data-audit-id="{{ $row->id }}">
                                    <td class="ps-4">
                                        <div class="fw-semibold text-slate-800">{{ Str::limit($row->original_filename ?: $row->jenis_dokumen, 36) }}</div>
                                        <div class="text-slate-500 audit-row-meta" style="font-size:0.74rem;">
                                            {{ $row->jenis_dokumen }} · {{ str_replace('_', ' ', $row->tipe_dokumen_fisik ?: '-') }} · {{ $row->created_at->timezone('Asia/Jakarta')->format('d/m/y H:i') }}
                                            @if($row->keputusan_petugas)
                                                · <span class="fw-semibold text-slate-700 audit-row-decision">Petugas: {{ str_replace('_', ' ', $row->keputusan_petugas) }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td><span class="badge {{ $cls }}">{{ $lbl }}</span></td>
                                    <td class="fw-semibold">{{ $rowScore }}/100</td>
                                    <td class="text-end pe-4">
                                        <div class="d-inline-flex gap-1">
                                            <button type="button" class="btn btn-outline-primary btn-sm rounded-3 btn-load-audit" data-url="{{ route('kecamatan.pelayanan.audit-dokumen.show', $row->id) }}">
                                                Lihat
                                            </button>
                                            <form action="{{ route('kecamatan.pelayanan.audit-dokumen.destroy', $row->id) }}" method="POST" onsubmit="return confirm('Hapus riwayat audit dan file dokumen ini?')">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-outline-danger btn-sm rounded-3"><i class="fas fa-trash"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center py-4 text-slate-500">Belum ada riwayat audit dokumen mandiri.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($audits->hasPages())
                    <div class="card-footer bg-white">{{ $audits->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const dropzone = document.getElementById('auditDropzone');
    const fileInput = document.getElementById('auditFileInput');
    const selectedName = document.getElementById('selectedFileName');
    const previewBox = document.getElementById('singlePreviewBox');
    const previewMeta = document.getElementById('previewMetaLabel');
    const form = document.getElementById('auditUploadForm');
    const btnRun = document.getElementById('btnRunAudit');
    const errAlert = document.getElementById('auditErrorAlert');
    const pdfPageWrap = document.getElementById('pdfPagePickerWrap');
    const pdfPageSelect = document.getElementById('pdfPageSelect');
    const resultBody = document.getElementById('auditResultBody');
    const resultTs = document.getElementById('resultTimestamp');
    const historyBody = document.getElementById('auditHistoryBody');
    const btnModeSingle = document.getElementById('btnModeSingle');
    const btnModeBundle = document.getElementById('btnModeBundle');
    const bundleModeHint = document.getElementById('bundleModeHint');
    const dropzoneTitle = document.getElementById('dropzoneTitle');
    const bundleSummaryCard = document.getElementById('bundleSummaryCard');
    const bundleSummaryBody = document.getElementById('bundleSummaryBody');
    const bundleStatusBadge = document.getElementById('bundleStatusBadge');
    let uploadMode = 'single';
    let currentBlobUrl = null;

    function setUploadMode(mode) {
        uploadMode = mode === 'bundle' ? 'bundle' : 'single';
        const isBundle = uploadMode === 'bundle';
        fileInput.multiple = isBundle;
        fileInput.value = '';
        selectedName.textContent = '';
        if (bundleModeHint) bundleModeHint.classList.toggle('d-none', !isBundle);
        if (dropzoneTitle) {
            dropzoneTitle.textContent = isBundle
                ? 'Pilih atau tarik 2–6 file syarat sekaligus (KTP, KK, Buku Nikah, SKL, dll.)'
                : 'Tarik & lepas file di sini atau klik untuk memilih';
        }
        if (btnModeSingle && btnModeBundle) {
            btnModeSingle.className = isBundle ? 'btn btn-outline-secondary px-2 py-1' : 'btn btn-dark px-2 py-1';
            btnModeBundle.className = isBundle ? 'btn btn-dark px-2 py-1' : 'btn btn-outline-secondary px-2 py-1';
        }
        btnRun.innerHTML = isBundle
            ? '<i class="fas fa-layer-group me-1"></i> Periksa &amp; Bandingkan Paket Berkas'
            : '<i class="fas fa-magnifying-glass me-1"></i> Jalankan Pemeriksaan Awal';
    }

    btnModeSingle?.addEventListener('click', () => setUploadMode('single'));
    btnModeBundle?.addEventListener('click', () => setUploadMode('bundle'));

    function renderBundleSummary(bundle) {
        if (!bundleSummaryCard || !bundleSummaryBody || !bundle) return;
        bundleSummaryCard.classList.remove('d-none');
        const st = String(bundle.status || 'konsisten');
        if (bundleStatusBadge) {
            if (st === 'tidak_konsisten') {
                bundleStatusBadge.className = 'badge ad-badge-palsu';
                bundleStatusBadge.textContent = 'Ada Ketidakkonsistenan';
            } else if (st === 'perlu_cek') {
                bundleStatusBadge.className = 'badge ad-badge-mencurigakan';
                bundleStatusBadge.textContent = 'Perlu Pengecekan';
            } else {
                bundleStatusBadge.className = 'badge ad-badge-asli';
                bundleStatusBadge.textContent = 'Konsisten Antar-Dokumen';
            }
        }
        const docs = Array.isArray(bundle.documents) ? bundle.documents : [];
        const mismatches = Array.isArray(bundle.mismatches) ? bundle.mismatches : [];
        const notes = Array.isArray(bundle.notes) ? bundle.notes : [];
        const matches = Array.isArray(bundle.matches) ? bundle.matches : [];

        const docPills = docs.map(d => `
            <button type="button" class="btn btn-sm btn-outline-secondary rounded-3 btn-load-bundle-doc" data-url="${esc(d.show_url || '')}" style="font-size:0.75rem;">
                <i class="fas fa-file-lines me-1"></i>${esc(d.jenis_dokumen || d.filename || 'Dokumen')} (${Number(d.skor ?? 0)}/100)
            </button>
        `).join('');

        bundleSummaryBody.innerHTML = `
            <div class="small text-slate-700 mb-3">${esc(bundle.summary || '')}</div>
            ${mismatches.length ? `
                <div class="alert alert-danger border rounded-3 small mb-3">
                    <div class="fw-bold mb-1"><i class="fas fa-triangle-exclamation me-1"></i>Ketidakkonsistenan Antar-Dokumen (Wajib Cek Petugas)</div>
                    <ul class="ps-3 mb-0">${mismatches.map(m => `<li class="mb-1">${esc(m)}</li>`).join('')}</ul>
                </div>` : ''}
            ${notes.length ? `
                <div class="alert alert-warning border rounded-3 small mb-3">
                    <div class="fw-bold mb-1"><i class="fas fa-circle-exclamation me-1"></i>Catatan Perbandingan</div>
                    <ul class="ps-3 mb-0">${notes.map(n => `<li class="mb-1">${esc(n)}</li>`).join('')}</ul>
                </div>` : ''}
            ${matches.length ? `
                <div class="alert alert-success border rounded-3 small mb-3">
                    <div class="fw-bold mb-1"><i class="fas fa-check-double me-1"></i>Atribut yang Cocok Lintas Berkas</div>
                    <ul class="ps-3 mb-0">${matches.slice(0, 6).map(m => `<li class="mb-1">${esc(m)}</li>`).join('')}</ul>
                </div>` : ''}
            ${docPills ? `<div class="small text-slate-500 mb-1">Klik dokumen di paket ini untuk melihat detail masing-masing:</div><div class="d-flex flex-wrap gap-2">${docPills}</div>` : ''}
        `;

        bundleSummaryBody.querySelectorAll('.btn-load-bundle-doc').forEach(btn => {
            if (btn.dataset.url) bindLoadAuditButton(btn);
        });
    }

    function esc(str) {
        const d = document.createElement('div');
        d.textContent = (str === null || str === undefined) ? '' : String(str);
        return d.innerHTML;
    }

    function showLocalPreview(file) {
        if (currentBlobUrl) {
            URL.revokeObjectURL(currentBlobUrl);
            currentBlobUrl = null;
        }
        selectedName.textContent = file.name + ' (' + Math.round(file.size / 1024) + ' KB)';
        const isPdfFile = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');
        if (pdfPageWrap) {
            pdfPageWrap.classList.toggle('d-none', !isPdfFile);
            if (!isPdfFile && pdfPageSelect) pdfPageSelect.value = '1';
        }
        previewMeta.textContent = isPdfFile ? 'PDF' : 'Gambar';
        if (file.type && file.type.startsWith('image/')) {
            currentBlobUrl = URL.createObjectURL(file);
            previewBox.innerHTML = `<img src="${currentBlobUrl}" alt="Pratinjau dokumen">`;
        } else {
            previewBox.innerHTML = `<div class="text-center text-slate-600 p-4"><i class="fas fa-file-pdf fa-3x text-danger mb-2"></i><div class="small fw-semibold">${esc(file.name)}</div><div class="text-slate-500" style="font-size:0.75rem;">Halaman 1 PDF dikonversi ke PNG 180 DPI untuk pemeriksaan QR &amp; AI.</div></div>`;
        }
    }

    function bindLoadAuditButton(btn) {
        btn.addEventListener('click', async () => {
            errAlert.classList.add('d-none');
            try {
                const resp = await fetch(btn.dataset.url, { headers: { 'Accept': 'application/json' } });
                if (!resp.ok) {
                    throw new Error('HTTP ' + resp.status);
                }
                const data = await resp.json();
                if (data.success && data.audit) {
                    showServerPreview(data.audit);
                    renderAudit(data.audit);
                    if (window.innerWidth < 992 && previewBox) {
                        previewBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                }
            } catch (err) {
                errAlert.textContent = 'Gagal memuat detail riwayat audit.';
                errAlert.classList.remove('d-none');
            }
        });
    }

    function advisoryMeta(rawStatus, isSourceVerified = false, isCryptoVerified = false) {
        const s = String(rawStatus || 'PERLU_VERIFIKASI').toUpperCase();
        if (s === 'ASLI' || s === 'TIDAK_ADA_INDIKASI') {
            if (isCryptoVerified) {
                return { code: 'TIDAK_ADA_INDIKASI', label: 'Terverifikasi TTE BSrE (Layak Dilanjutkan)', cls: 'ad-badge-asli', barColor: '#16a34a' };
            }
            if (isSourceVerified) {
                return { code: 'TIDAK_ADA_INDIKASI', label: 'Tampilan Wajar & Terverifikasi Petugas', cls: 'ad-badge-asli', barColor: '#16a34a' };
            }
            return { code: 'TIDAK_ADA_INDIKASI', label: 'Tampilan Wajar (Belum Terverifikasi Sumber)', cls: 'ad-badge-mencurigakan', barColor: '#d97706' };
        }
        if (s === 'PALSU' || s === 'INDIKASI_KUAT') {
            return { code: 'INDIKASI_KUAT', label: 'Indikasi Kuat Anomali', cls: 'ad-badge-palsu', barColor: '#dc2626' };
        }
        if (s === 'TIDAK_DAPAT_DINILAI') {
            return { code: 'TIDAK_DAPAT_DINILAI', label: 'Tidak Dapat Dinilai', cls: 'ad-badge-unknown', barColor: '#64748b' };
        }
        return { code: 'PERLU_VERIFIKASI', label: 'Perlu Verifikasi Tambahan', cls: 'ad-badge-mencurigakan', barColor: '#d97706' };
    }

    function physicalModeLabel(mode) {
        const m = String(mode || 'tidak_jelas').toLowerCase();
        const map = {
            digital_tte: 'PDF Digital TTE (SIAK/BSrE)',
            hvs_tte: 'Cetak HVS TTE',
            dokumen_pdf: 'Dokumen PDF',
            berwarna: 'Berwarna',
            fotokopi: 'Fotokopi',
            foto_layar: 'Foto Layar',
        };
        return map[m] || m.replace(/_/g, ' ');
    }

    function prependHistoryRow(audit) {
        if (!historyBody) return;
        const emptyRow = historyBody.querySelector('td[colspan="4"]');
        if (emptyRow) emptyRow.parentElement.remove();

        const isCryptoVerified = Boolean(audit.is_crypto_source_verified ?? audit.result?.verifikasi_sumber?.crypto_trusted ?? false);
        const isSourceVerified = Boolean(audit.is_source_verified ?? isCryptoVerified);
        const adv = advisoryMeta(audit.status_final, isSourceVerified, isCryptoVerified);
        const displayScore = Number(audit.skor_kewajaran ?? audit.result?.skor_kewajaran ?? audit.skor_risiko ?? 0);
        const showUrl = '{{ url("kecamatan/pelayanan/audit-dokumen") }}/' + audit.id;
        const tr = document.createElement('tr');
        tr.dataset.auditId = String(audit.id);
        tr.innerHTML = `
            <td class="ps-4">
                <div class="fw-semibold text-slate-800">${esc((audit.original_filename || audit.jenis_dokumen || 'Dokumen').slice(0, 36))}</div>
                <div class="text-slate-500 audit-row-meta" style="font-size:0.74rem;">
                    ${esc(audit.jenis_dokumen || '-')} · ${esc(physicalModeLabel(audit.tipe_dokumen_fisik))} · Baru saja
                </div>
            </td>
            <td><span class="badge ${adv.cls}">${esc(adv.label)}</span></td>
            <td class="fw-semibold">${displayScore}/100</td>
            <td class="text-end pe-4">
                <div class="d-inline-flex gap-1">
                    <button type="button" class="btn btn-outline-primary btn-sm rounded-3 btn-load-audit" data-url="${esc(showUrl)}">Lihat</button>
                    <form action="${esc(audit.destroy_url)}" method="POST" onsubmit="return confirm('Hapus riwayat audit dan file dokumen ini?')">
                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                        <input type="hidden" name="_method" value="DELETE">
                        <button type="submit" class="btn btn-outline-danger btn-sm rounded-3"><i class="fas fa-trash"></i></button>
                    </form>
                </div>
            </td>`;
        historyBody.prepend(tr);
        bindLoadAuditButton(tr.querySelector('.btn-load-audit'));

        const countEl = document.getElementById('auditHistoryCount');
        if (countEl) {
            const nextCount = Number(countEl.dataset.count || 0) + 1;
            countEl.dataset.count = String(nextCount);
            countEl.textContent = nextCount + ' riwayat';
        }
    }

    function showServerPreview(audit) {
        previewMeta.textContent = audit.is_pdf ? 'PDF (Pratinjau Hal. 1 Ber-Watermark)' : 'Gambar (Ber-Watermark)';
        if (!audit.has_file || !audit.preview_url) {
            previewMeta.textContent = 'Berkas Dihapus (Privasi)';
            previewBox.innerHTML = `<div class="text-center text-slate-500 p-4"><i class="fas fa-user-shield fa-2x mb-2 text-success opacity-75"></i><div class="small fw-semibold text-slate-700 mb-1">Berkas fisik telah dimusnahkan sesuai kebijakan privasi</div><div style="font-size:0.75rem;">${audit.pii_purged_at_formatted ? 'Dimusnahkan: ' + esc(audit.pii_purged_at_formatted) : 'File tidak lagi tersedia di server.'}${audit.file_sha256_short ? ' · SHA-256: ' + esc(audit.file_sha256_short) + '…' : ''}</div></div>`;
            return;
        }
        previewBox.innerHTML = `<img src="${esc(audit.preview_url)}" alt="Pratinjau dokumen ber-watermark">`;
        const img = previewBox.querySelector('img');
        if (img) {
            img.addEventListener('error', () => {
                previewBox.innerHTML = `<div class="text-center text-danger small p-4"><i class="fas fa-triangle-exclamation fa-2x mb-2 opacity-75"></i><div class="fw-semibold">Gagal memuat pratinjau dokumen</div><div class="text-slate-500 mt-1" style="font-size:0.75rem;">Silakan muat ulang halaman atau coba kembali.</div></div>`;
            });
        }
    }

    function renderAudit(audit) {
        const res = audit.result || {};
        const isCryptoVerified = Boolean(audit.is_crypto_source_verified ?? res.verifikasi_sumber?.crypto_trusted ?? false);
        const officerVer = audit.verifikasi_sumber_petugas || {};
        const isOfficerVerified = Boolean(officerVer.qr_checked || officerVer.siak_checked || officerVer.fisik_checked);
        const isSourceVerified = Boolean(audit.is_source_verified ?? (isCryptoVerified || isOfficerVerified));
        const adv = advisoryMeta(audit.status_final || res.status, isSourceVerified, isCryptoVerified);
        const score = Number(audit.skor_kewajaran ?? res.skor_kewajaran ?? audit.skor_risiko ?? 0);
        const breakdown = Array.isArray(audit.skor_breakdown) && audit.skor_breakdown.length
            ? audit.skor_breakdown
            : (Array.isArray(res.skor_breakdown) ? res.skor_breakdown : []);
        const tipeFisik = String(res.tipe_dokumen_fisik || audit.tipe_dokumen_fisik || 'tidak_jelas');
        const isPhotocopy = tipeFisik.toLowerCase() === 'fotokopi';
        const teknis = res.hasil_cek_teknis || {};
        const meta = teknis.metadata || {};
        const temuan = Array.isArray(res.temuan_auditor) ? res.temuan_auditor : [];
        const ekstraksi = res.data_ekstraksi || {};
        const kelengkapan = Array.isArray(audit.kelengkapan_bukti) && audit.kelengkapan_bukti.length
            ? audit.kelengkapan_bukti
            : (Array.isArray(res.kelengkapan_bukti) ? res.kelengkapan_bukti : []);
        const disclaimer = audit.disclaimer || res.disclaimer || 'Hasil ini adalah saran pemeriksaan awal berbasis komputer, bukan keputusan keaslian dokumen. Keputusan akhir tetap berada pada petugas berwenang.';
        const tokensUsed = audit.ai_tokens_used || res.token_usage?.total_tokens || null;

        resultTs.textContent = (audit.created_at_formatted || '')
            + (tokensUsed ? ' · ' + Number(tokensUsed).toLocaleString('id-ID') + ' token AI' : '')
            + (audit.consensus_used ? ' · AI 3: ' + String(audit.consensus_provider || '').toUpperCase() : '');

        const photocopyBanner = isPhotocopy ? `
            <div class="alert alert-warning border rounded-3 small mb-3">
                <div class="fw-bold mb-1"><i class="fas fa-triangle-exclamation me-1"></i>Dokumen Fotokopi / Hitam-Putih</div>
                Keaslian dokumen tidak dapat dinilai dari salinan fotokopi. Petugas disarankan memeriksa dokumen asli berwarna secara langsung (atau legalisir resmi / surat kehilangan bila hilang).
            </div>` : '';

        const findingsHtml = temuan.length
            ? temuan.map(t => `<li class="mb-1">${esc(t)}</li>`).join('')
            : '<li class="text-slate-500">Tidak ada indikasi anomali utama yang tercatat.</li>';

        const extractRows = [
            ['Jenis Dokumen', ekstraksi.jenis_dokumen],
            ['NIK', ekstraksi.nik],
            ['No. KK', ekstraksi.no_kk],
            ['NISN', ekstraksi.nisn],
            ['Nomor Ijazah', ekstraksi.no_ijazah],
            ['Nama Lengkap', ekstraksi.nama_lengkap],
            ['Tempat / Tgl Lahir', [ekstraksi.tempat_lahir, ekstraksi.tanggal_lahir].filter(Boolean).join(', ')],
            ['Tanggal Peristiwa (Nikah/Kematian/Lulus)', ekstraksi.tanggal_peristiwa],
            ['Jenis Kelamin', ekstraksi.jenis_kelamin],
            ['Alamat', ekstraksi.alamat],
            ['RT / RW', ekstraksi.rt_rw],
            ['Kel / Desa', ekstraksi.kel_desa],
            ['Kecamatan', ekstraksi.kecamatan],
            ['Agama', ekstraksi.agama],
            ['Status Perkawinan', ekstraksi.status_perkawinan],
            ['Pekerjaan', ekstraksi.pekerjaan],
            ['Tanggal Terbit', ekstraksi.tanggal_terbit],
            ['Instansi Penerbit', ekstraksi.instansi_penerbit],
        ].filter(([, val]) => val !== null && val !== undefined && String(val).trim() !== '')
         .map(([k, v]) => `<tr><td>${esc(k)}</td><td>${esc(v)}</td></tr>`).join('');

        const proofCardsHtml = kelengkapan.length ? kelengkapan.map(item => {
            const badge = item.status === 'ok'
                ? '<span class="badge ad-badge-asli">Diperiksa</span>'
                : (item.status === 'indikasi'
                    ? '<span class="badge ad-badge-palsu">Ada Indikasi</span>'
                    : (item.status === 'offline'
                        ? '<span class="badge ad-badge-mencurigakan">Offline</span>'
                        : '<span class="badge ad-badge-unknown">Dilewati</span>'));
            return `
                <div class="col-md-6">
                    <div class="border rounded-3 p-2 h-100">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-slate-600 fw-semibold" style="font-size:0.74rem;">${esc(item.label)}</span>
                            ${badge}
                        </div>
                        <div class="text-slate-700" style="font-size:0.78rem;">${esc(item.detail || '-')}</div>
                    </div>
                </div>`;
        }).join('') : '';

        const currentDecision = audit.keputusan_petugas || '';
        const officerVerLabels = [
            officerVer.qr_checked ? 'Portal QR cocok' : null,
            officerVer.siak_checked ? 'Cek SIAK/Dukcapil' : null,
            officerVer.fisik_checked ? 'Fisik asli diperiksa' : null,
        ].filter(Boolean);
        const decisionInfo = currentDecision
            ? `<div class="small text-slate-600 mb-2">Tercatat: <strong class="text-capitalize">${esc(currentDecision.replace(/_/g, ' '))}</strong> oleh <strong>${esc(audit.keputusan_oleh_nama || 'Petugas')}</strong> (${esc(audit.keputusan_at_formatted || '')})${officerVerLabels.length ? ' · Bukti: <span class="text-success fw-semibold">' + esc(officerVerLabels.join(', ')) + '</span>' : ''}${audit.keputusan_catatan ? ' — ' + esc(audit.keputusan_catatan) : ''}</div>`
            : '<div class="small text-slate-500 mb-2">Belum ada keputusan petugas yang dicatat.</div>';

        const docCompareSummary = [
            ekstraksi.nama_lengkap ? `Nama: <strong>${esc(ekstraksi.nama_lengkap)}</strong>` : null,
            ekstraksi.nik ? `NIK: <strong>${esc(ekstraksi.nik)}</strong>` : null,
            ekstraksi.no_kk ? `No. KK: <strong>${esc(ekstraksi.no_kk)}</strong>` : null,
        ].filter(Boolean).join(' · ');

        const recBoxStyle = isSourceVerified
            ? 'background:#f0fdf4;border:1px solid #bbf7d0;color:#14532d;'
            : 'background:#fffbeb;border:1px solid #fde68a;color:#78350f;';

        const breakdownHtml = breakdown.length ? `
            <div class="row g-2 mt-2 pt-2 border-top" style="border-color:#e2e8f0 !important;">
                ${breakdown.map(b => `
                    <div class="col-6 col-md-3">
                        <div class="bg-white border rounded-3 p-2 h-100">
                            <div class="text-slate-500" style="font-size:0.7rem;">${esc(b.label)}</div>
                            <div class="fw-bold text-slate-900" style="font-size:0.9rem;">${Number(b.score ?? 0)}<span class="text-slate-400 fw-normal">/${Number(b.max ?? 0)}</span></div>
                            <div class="text-slate-500 text-truncate" title="${esc(b.note || '')}" style="font-size:0.68rem;">${esc(b.note || '')}</div>
                        </div>
                    </div>
                `).join('')}
            </div>` : '';

        const officialQrUrl = (res.official_qr_url && String(res.official_qr_url).startsWith('https://')) ? String(res.official_qr_url) : null;
        const editTeks = res.indikasi_edit_teks || {};
        const affectedAreas = Array.isArray(editTeks.area_terindikasi) ? editTeks.area_terindikasi.filter(Boolean) : [];
        const areaChipsHtml = affectedAreas.length
            ? `<div class="mt-2 pt-2 border-top border-danger-subtle"><span class="fw-semibold">Titik yang perlu disorot cahaya miring di kertas asli:</span> ${affectedAreas.map(a => `<span class="badge bg-white text-danger border border-danger-subtle ms-1">${esc(a)}</span>`).join('')}</div>`
            : '';
        const handwritingBanner = editTeks.peringatan_khusus ? `
            <div class="alert alert-danger border rounded-3 small mb-3">
                <div class="fw-bold mb-1"><i class="fas fa-pen-nib me-1"></i>Indikasi Penimpaan / Tip-ex / Koreksi Tulisan Tangan</div>
                <div>${esc(editTeks.peringatan_khusus)}</div>
                ${areaChipsHtml}
            </div>` : '';

        const externalLinks = Array.isArray(res.external_verify_links) ? res.external_verify_links : [];
        const externalBtns = externalLinks
            .filter(l => l && l.url && String(l.url).startsWith('https://'))
            .map(l => `<a href="${esc(l.url)}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary rounded-3 fw-semibold"><i class="fas fa-arrow-up-right-from-square me-1"></i> ${esc(l.label || 'Verifikasi Portal Resmi')}</a>`)
            .join(' ');

        const qrActionHtml = (officialQrUrl || externalBtns) ? `
            <div class="mt-2 d-flex flex-wrap gap-2">
                ${officialQrUrl ? `<a href="${esc(officialQrUrl)}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-success rounded-3 fw-semibold"><i class="fas fa-qrcode me-1"></i> Buka Portal Verifikasi QR Resmi</a>` : ''}
                ${externalBtns}
            </div>` : '';

        const physicalGuide = res.panduan_cek_fisik || null;
        const physicalGuideHtml = (physicalGuide && Array.isArray(physicalGuide.langkah) && physicalGuide.langkah.length) ? `
            <div class="mb-3">
                <div class="border rounded-3 p-3 small" style="background:#f8fafc;border-color:#cbd5e1;">
                    <div class="fw-bold text-slate-800 mb-1"><i class="fas fa-magnifying-glass me-1 text-primary"></i>${esc(physicalGuide.judul || 'Panduan Cek Fisik Dokumen')}</div>
                    ${physicalGuide.catatan_batas_ai ? `<div class="text-slate-600 mb-2" style="font-size:0.78rem;">${esc(physicalGuide.catatan_batas_ai)}</div>` : ''}
                    <ol class="ps-3 mb-0 text-slate-700" style="font-size:0.8rem;">
                        ${physicalGuide.langkah.map(step => `<li class="mb-1">${esc(step)}</li>`).join('')}
                    </ol>
                </div>
            </div>` : '';

        const privacyBanner = audit.pii_purged_at_formatted
            ? `<div class="alert alert-success border rounded-3 py-2 px-3 small mb-3 d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-user-shield me-1"></i> Berkas fisik &amp; data pribadi telah dimusnahkan pada <strong>${esc(audit.pii_purged_at_formatted)}</strong>.${audit.file_sha256_short ? ' (SHA-256: ' + esc(audit.file_sha256_short) + '…)' : ''}</span>
               </div>`
            : `<div class="alert alert-light border rounded-3 py-2 px-3 small mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2" style="border-color:#cbd5e1;">
                    <span class="text-slate-600"><i class="fas fa-clock me-1 text-secondary"></i> Auto-hapus berkas &amp; PII: <strong>${esc(audit.purge_after_formatted || '7 hari')}</strong></span>
                    <div class="d-flex gap-1">
                        <button type="button" id="btnPrintSummary" class="btn btn-outline-secondary btn-sm rounded-3 py-0 px-2" style="font-size:0.74rem;"><i class="fas fa-print me-1"></i>Cetak Ringkasan</button>
                        ${audit.purge_url ? `<button type="button" id="btnPurgeNow" class="btn btn-outline-danger btn-sm rounded-3 py-0 px-2" style="font-size:0.74rem;"><i class="fas fa-eraser me-1"></i>Hapus Berkas &amp; PII Sekarang</button>` : ''}
                    </div>
               </div>`;

        resultBody.innerHTML = `
            <div class="alert alert-light border rounded-3 py-2 px-3 small text-slate-700 mb-3" style="border-color:#cbd5e1;">
                <i class="fas fa-circle-info me-1 text-primary"></i> ${esc(disclaimer)}
            </div>
            ${privacyBanner}
            ${photocopyBanner}
            ${handwritingBanner}
            <div class="p-3 rounded-3 border mb-3" style="background:#f8fafc;border-color:#e2e8f0;">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <div class="small text-slate-500 mb-1">Saran Pemeriksaan Awal</div>
                        <span class="badge ${adv.cls} fs-6 px-3 py-2">${esc(adv.label)}</span>
                        <span class="badge bg-light text-slate-700 border ms-2">Fisik: ${esc(physicalModeLabel(tipeFisik))}</span>
                    </div>
                    <div class="text-end">
                        <div class="small text-slate-500">Skor Kewajaran Awal</div>
                        <div class="fs-3 fw-bold text-slate-900 lh-1">${score}<span class="fs-6 text-slate-400">/100</span></div>
                    </div>
                </div>
                <div class="progress mt-2" style="height:6px;background:#e2e8f0;">
                    <div class="progress-bar" role="progressbar" style="width:${Math.max(0, Math.min(100, score))}%;background:${adv.barColor};"></div>
                </div>
                ${breakdownHtml}
            </div>

            <div class="mb-3">
                <div class="fw-bold small text-slate-800 mb-2">Saran Langkah Verifikasi Petugas</div>
                <div class="p-3 rounded-3 small" style="${recBoxStyle}">
                    <div>${esc(res.rekomendasi_petugas || 'Lakukan verifikasi manual pada dokumen fisik sesuai SOP.')}</div>
                    ${qrActionHtml}
                </div>
            </div>

            ${physicalGuideHtml}

            ${proofCardsHtml ? `
            <div class="mb-3">
                <div class="fw-bold small text-slate-800 mb-2">Kelengkapan Bukti Pemeriksaan</div>
                <div class="row g-2">${proofCardsHtml}</div>
            </div>` : ''}

            <div class="mb-3">
                <div class="fw-bold small text-slate-800 mb-1">Observasi &amp; Catatan Pemeriksaan</div>
                <ul class="small text-slate-700 ps-3 mb-0">${findingsHtml}</ul>
            </div>

            ${meta.suspicious_software_detected ? `<div class="alert alert-danger py-2 px-3 small rounded-3 mb-3"><strong>Jejak Software Pengedit:</strong> ${esc((meta.matched_editors || []).join(', '))}</div>` : ''}

            <div class="border rounded-3 p-3 mb-3" style="background:#f8fafc;border-color:#e2e8f0;">
                <div class="fw-bold small text-slate-800 mb-1"><i class="fas fa-user-check me-1" style="color:#0f5c4d;"></i>Keputusan Akhir &amp; Bukti Verifikasi Sumber</div>
                ${decisionInfo}
                ${docCompareSummary ? `<div class="small px-2 py-1 rounded-2 mb-2 bg-white border text-slate-700" style="font-size:0.78rem;"><i class="fas fa-id-card me-1 text-secondary"></i>Data terbaca di dokumen (cocokkan dengan portal QR / SIAK): ${docCompareSummary}</div>` : ''}
                <form id="officerDecisionForm">
                    <div class="d-flex flex-wrap gap-3 mb-2 small text-slate-700">
                        <label class="form-check-label d-inline-flex align-items-center gap-1" style="cursor:pointer;">
                            <input type="checkbox" class="form-check-input mt-0" name="verifikasi_qr" value="1" ${officerVer.qr_checked ? 'checked' : ''}>
                            <span>Isi portal QR cocok dengan Nama &amp; NIK</span>
                        </label>
                        <label class="form-check-label d-inline-flex align-items-center gap-1" style="cursor:pointer;">
                            <input type="checkbox" class="form-check-input mt-0" name="verifikasi_siak" value="1" ${officerVer.siak_checked ? 'checked' : ''}>
                            <span>Sudah dicek di SIAK / Dukcapil</span>
                        </label>
                        <label class="form-check-label d-inline-flex align-items-center gap-1" style="cursor:pointer;">
                            <input type="checkbox" class="form-check-input mt-0" name="verifikasi_fisik" value="1" ${officerVer.fisik_checked ? 'checked' : ''}>
                            <span>Fisik asli sudah diperiksa</span>
                        </label>
                    </div>
                    <div class="row g-2 align-items-end">
                        <div class="col-md-5">
                            <select name="keputusan_petugas" class="form-select form-select-sm" required>
                                <option value="">-- Pilih keputusan petugas --</option>
                                <option value="diterima" ${currentDecision === 'diterima' ? 'selected' : ''}>Diterima (Terverifikasi Sumber)</option>
                                <option value="perlu_verifikasi_fisik" ${currentDecision === 'perlu_verifikasi_fisik' ? 'selected' : ''}>Perlu Verifikasi Fisik / Dukcapil</option>
                                <option value="ditolak" ${currentDecision === 'ditolak' ? 'selected' : ''}>Ditolak / Dikembalikan</option>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <input type="text" name="keputusan_catatan" value="${esc(audit.keputusan_catatan || '')}" maxlength="500" class="form-control form-control-sm" placeholder="Catatan singkat petugas (opsional)">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-sm w-100 text-white fw-semibold" style="background:#0f5c4d;">Simpan</button>
                        </div>
                    </div>
                </form>
                <div id="decisionFeedback" class="small mt-2 d-none"></div>
            </div>

            <div>
                <div class="fw-bold small text-slate-800 mb-2">Data Hasil Ekstraksi (NIK/No. KK Disensor)</div>
                <div class="table-responsive border rounded-3">
                    <table class="table mb-0 ad-kv-table">
                        <tbody>${extractRows || '<tr><td colspan="2" class="text-center text-slate-500 py-3">Tidak ada field terbaca.</td></tr>'}</tbody>
                    </table>
                </div>
            </div>
        `;

        const decForm = document.getElementById('officerDecisionForm');
        const decFeedback = document.getElementById('decisionFeedback');
        if (decForm && audit.decision_url) {
            decForm.addEventListener('submit', async ev => {
                ev.preventDefault();
                decFeedback.classList.add('d-none');
                const btn = decForm.querySelector('button[type="submit"]');
                btn.disabled = true;
                try {
                    const r = await fetch(audit.decision_url, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({
                            keputusan_petugas: decForm.keputusan_petugas.value,
                            keputusan_catatan: decForm.keputusan_catatan.value,
                            verifikasi_qr: Boolean(decForm.verifikasi_qr?.checked),
                            verifikasi_siak: Boolean(decForm.verifikasi_siak?.checked),
                            verifikasi_fisik: Boolean(decForm.verifikasi_fisik?.checked),
                        }),
                    });
                    const d = await r.json();
                    if (!r.ok || !d.success) {
                        decFeedback.className = 'small mt-2 text-danger';
                        decFeedback.textContent = d.message || 'Gagal menyimpan keputusan petugas.';
                    } else {
                        renderAudit(d.audit);
                        const row = historyBody?.querySelector(`tr[data-audit-id="${audit.id}"] .audit-row-meta`);
                        if (row && d.audit.keputusan_petugas) {
                            const existing = row.querySelector('.audit-row-decision');
                            const labelText = 'Petugas: ' + String(d.audit.keputusan_petugas).replace(/_/g, ' ');
                            if (existing) {
                                existing.textContent = labelText;
                            } else {
                                row.insertAdjacentHTML('beforeend', ` · <span class="fw-semibold text-slate-700 audit-row-decision">${esc(labelText)}</span>`);
                            }
                        }
                    }
                } catch (_) {
                    decFeedback.className = 'small mt-2 text-danger';
                    decFeedback.textContent = 'Gagal menghubungi server.';
                } finally {
                    btn.disabled = false;
                }
            });
        }

        const btnPrint = document.getElementById('btnPrintSummary');
        if (btnPrint) {
            btnPrint.addEventListener('click', () => {
                const w = window.open('', '_blank', 'width=820,height=720');
                if (!w) return;
                const bRows = breakdown.map(b => `<tr><td>${esc(b.label)}</td><td><strong>${Number(b.score ?? 0)}/${Number(b.max ?? 0)}</strong></td><td>${esc(b.note || '-')}</td></tr>`).join('');
                const tList = temuan.map(t => `<li>${esc(t)}</li>`).join('') || '<li>Tidak ada catatan anomali utama.</li>';
                const regionTitle = @json(appProfile()->full_region_name ?: 'Kecamatan');
                w.document.write(`<!doctype html><html><head><title>Ringkasan Pemeriksaan Dokumen #${audit.id}</title><style>body{font-family:Arial,sans-serif;font-size:13px;color:#1e293b;padding:24px;}h2{margin:0 0 4px;}table{width:100%;border-collapse:collapse;margin:10px 0;}th,td{border:1px solid #cbd5e1;padding:6px 8px;text-align:left;}.box{background:#f8fafc;border:1px solid #cbd5e1;padding:10px;border-radius:6px;margin:10px 0;}</style></head><body><h2>Ringkasan Pemeriksaan Awal Dokumen (Arsip Anonim)</h2><div style="color:#64748b;margin-bottom:12px;">${esc(regionTitle)} · ID #${audit.id} · ${esc(audit.created_at_formatted || '')}${audit.file_sha256_short ? ' · SHA-256: ' + esc(audit.file_sha256_short) + '…' : ''}</div><div class="box"><strong>Disclaimer:</strong> ${esc(disclaimer)}</div><table><tr><th>Jenis Dokumen</th><td>${esc(audit.jenis_dokumen || '-')} (${esc(physicalModeLabel(tipeFisik))})</td></tr><tr><th>Saran Sistem</th><td><strong>${esc(adv.label)}</strong> — Skor Kewajaran: <strong>${score}/100</strong></td></tr><tr><th>Keputusan Petugas</th><td><strong>${esc((audit.keputusan_petugas || 'Belum dicatat').replace(/_/g, ' '))}</strong>${audit.keputusan_oleh_nama ? ' oleh ' + esc(audit.keputusan_oleh_nama) : ''}${audit.keputusan_catatan ? ' — ' + esc(audit.keputusan_catatan) : ''}</td></tr></table><h4>Rincian Skor</h4><table><thead><tr><th>Komponen</th><th>Skor</th><th>Keterangan</th></tr></thead><tbody>${bRows}</tbody></table><h4>Observasi &amp; Catatan</h4><ul>${tList}</ul><div class="box"><strong>Saran Langkah Verifikasi:</strong><br>${esc(res.rekomendasi_petugas || '-')}</div><script>window.print();<\/script></body></html>`);
                w.document.close();
            });
        }

        const btnPurge = document.getElementById('btnPurgeNow');
        if (btnPurge && audit.purge_url) {
            btnPurge.addEventListener('click', async () => {
                if (!confirm('Hapus berkas fisik & data pribadi (nama/alamat/TTL) sekarang? Jejak audit anonim & hash tetap tersimpan.')) return;
                btnPurge.disabled = true;
                try {
                    const r = await fetch(audit.purge_url, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                            'Accept': 'application/json',
                        },
                    });
                    const d = await r.json();
                    if (r.ok && d.success && d.audit) {
                        showServerPreview(d.audit);
                        renderAudit(d.audit);
                    }
                } finally {
                    btnPurge.disabled = false;
                }
            });
        }
    }

    dropzone.addEventListener('click', () => fileInput.click());
    dropzone.addEventListener('dragover', e => { e.preventDefault(); dropzone.classList.add('is-dragover'); });
    dropzone.addEventListener('dragleave', () => dropzone.classList.remove('is-dragover'));
    dropzone.addEventListener('drop', e => {
        e.preventDefault();
        dropzone.classList.remove('is-dragover');
        if (e.dataTransfer.files && e.dataTransfer.files.length) {
            fileInput.files = e.dataTransfer.files;
            if (uploadMode === 'bundle') {
                const names = Array.from(e.dataTransfer.files).slice(0, 6).map(f => f.name);
                selectedName.textContent = `${names.length} berkas dipilih: ${names.join(', ')}`;
                showLocalPreview(e.dataTransfer.files[0]);
            } else {
                showLocalPreview(e.dataTransfer.files[0]);
            }
        }
    });
    fileInput.addEventListener('change', () => {
        if (!fileInput.files || !fileInput.files.length) return;
        if (uploadMode === 'bundle') {
            const names = Array.from(fileInput.files).slice(0, 6).map(f => f.name);
            selectedName.textContent = `${names.length} berkas dipilih: ${names.join(', ')}`;
            showLocalPreview(fileInput.files[0]);
        } else {
            showLocalPreview(fileInput.files[0]);
        }
    });

    async function submitBundleAudit() {
        errAlert.classList.add('d-none');
        const files = Array.from(fileInput.files || []);
        if (files.length < 2) {
            errAlert.textContent = 'Pada mode Paket Berkas, pilih minimal 2 file dokumen (maks. 6 file).';
            errAlert.classList.remove('d-none');
            return;
        }
        const batch = files.slice(0, 6);
        const bundleKey = 'pkt_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';
        const jenisLayanan = form.querySelector('[name="jenis_layanan"]')?.value || '';
        const nikVal = form.querySelector('[name="nik"]')?.value || '';
        const catatanVal = form.querySelector('[name="catatan_petugas"]')?.value || '';

        btnRun.disabled = true;
        let lastAudit = null;
        const errors = [];

        try {
            for (let i = 0; i < batch.length; i++) {
                const file = batch[i];
                btnRun.innerHTML = `<i class="fas fa-spinner fa-spin me-1"></i> Memeriksa ${i + 1}/${batch.length}: ${esc(file.name.slice(0, 22))}...`;
                const fd = new FormData();
                fd.append('document', file);
                fd.append('bundle_key', bundleKey);
                if (jenisLayanan) fd.append('jenis_layanan', jenisLayanan);
                if (nikVal) fd.append('nik', nikVal);
                if (catatanVal) fd.append('catatan_petugas', catatanVal);

                const resp = await fetch('{{ route("kecamatan.pelayanan.audit-dokumen.analyze") }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: fd,
                });
                const data = await resp.json();
                if (resp.ok && data.success && data.audit) {
                    lastAudit = data.audit;
                    prependHistoryRow(data.audit);
                } else {
                    errors.push(`${file.name}: ${data.message || 'Gagal diproses'}`);
                }
            }

            if (lastAudit) {
                showServerPreview(lastAudit);
                renderAudit(lastAudit);
            }

            const bResp = await fetch('{{ url("kecamatan/pelayanan/audit-dokumen/bundle") }}/' + encodeURIComponent(bundleKey), {
                headers: { 'Accept': 'application/json' },
            });
            const bData = await bResp.json();
            if (bResp.ok && bData.success && bData.bundle) {
                renderBundleSummary(bData.bundle);
            }

            if (errors.length) {
                errAlert.textContent = 'Sebagian berkas gagal diproses: ' + errors.join(' | ');
                errAlert.classList.remove('d-none');
            }
        } catch (err) {
            errAlert.textContent = 'Gagal memproses paket berkas. Silakan coba kembali.';
            errAlert.classList.remove('d-none');
        } finally {
            btnRun.disabled = false;
            btnRun.innerHTML = '<i class="fas fa-layer-group me-1"></i> Periksa &amp; Bandingkan Paket Berkas';
        }
    }

    async function submitAuditForm(forceRecheck = false) {
        errAlert.classList.add('d-none');
        if (!fileInput.files || !fileInput.files[0]) {
            errAlert.textContent = 'Pilih file dokumen terlebih dahulu.';
            errAlert.classList.remove('d-none');
            return;
        }

        const fd = new FormData(form);
        if (forceRecheck) fd.set('force_recheck', '1');
        btnRun.disabled = true;
        btnRun.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Menganalisis (L0 → OpenCV → AI)...';

        try {
            const resp = await fetch('{{ route("kecamatan.pelayanan.audit-dokumen.analyze") }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                    'Accept': 'application/json',
                },
                body: fd,
            });
            const data = await resp.json();
            if (resp.status === 409 && data.duplicate_rejected) {
                errAlert.innerHTML = `
                    <div class="fw-bold mb-1"><i class="fas fa-ban me-1"></i>Berkas Duplikat Pernah Ditolak</div>
                    <div class="mb-2">${esc(data.message)}</div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" id="btnViewPrevAudit" class="btn btn-sm btn-outline-dark rounded-3">Lihat Riwayat Sebelumnya</button>
                        <button type="button" id="btnForceRecheck" class="btn btn-sm btn-danger rounded-3">Tetap Periksa Ulang dengan AI</button>
                    </div>`;
                errAlert.classList.remove('d-none');
                document.getElementById('btnViewPrevAudit')?.addEventListener('click', async () => {
                    const r2 = await fetch(data.previous_show_url, { headers: { 'Accept': 'application/json' } });
                    const d2 = await r2.json();
                    if (d2.success && d2.audit) {
                        showServerPreview(d2.audit);
                        renderAudit(d2.audit);
                    }
                });
                document.getElementById('btnForceRecheck')?.addEventListener('click', () => submitAuditForm(true));
            } else if (!resp.ok || !data.success) {
                errAlert.textContent = data.message || 'Audit dokumen gagal diproses.';
                errAlert.classList.remove('d-none');
            } else {
                showServerPreview(data.audit);
                renderAudit(data.audit);
                prependHistoryRow(data.audit);
            }
        } catch (err) {
            errAlert.textContent = 'Gagal menghubungi server saat memproses audit.';
            errAlert.classList.remove('d-none');
        } finally {
            btnRun.disabled = false;
            btnRun.innerHTML = '<i class="fas fa-magnifying-glass me-1"></i> Jalankan Pemeriksaan Awal';
        }
    }

    form.addEventListener('submit', e => {
        e.preventDefault();
        if (uploadMode === 'bundle') {
            submitBundleAudit();
        } else {
            submitAuditForm(false);
        }
    });

    document.querySelectorAll('.btn-load-audit').forEach(bindLoadAuditButton);
})();
</script>
@endpush
@endsection

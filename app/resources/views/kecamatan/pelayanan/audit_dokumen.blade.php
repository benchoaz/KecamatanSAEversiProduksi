@extends('layouts.kecamatan')

@section('title', 'Verifikasi & Audit Keaslian Dokumen Kependudukan')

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
            <h1 class="fw-bold fs-3 text-slate-900 mb-1">Verifikasi &amp; Audit Keaslian Dokumen</h1>
            <p class="text-slate-500 small mb-0">
                Penyaringan awal berbasis <strong>Validasi Deterministik + Forensik Piksel OpenCV + Multi-Model Cloud AI</strong>. Keputusan akhir tetap berada pada petugas berwenang.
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
            <a href="{{ route('kecamatan.settings.pelayanan') }}" class="btn btn-outline-secondary btn-sm rounded-3 px-3">
                <i class="fas fa-cog me-1"></i> Pengaturan AI
            </a>
        </div>
    </div>

    <div class="row g-4">
        {{-- Left Column: Upload Form & Single Preview --}}
        <div class="col-lg-5">
            <div class="card border shadow-sm rounded-4 mb-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4">
                    <h6 class="fw-bold text-slate-900 mb-0"><i class="fas fa-upload me-2" style="color:#0f5c4d;"></i>Unggah Dokumen untuk Diaudit</h6>
                </div>
                <div class="card-body p-4">
                    <form id="auditUploadForm" enctype="multipart/form-data">
                        @csrf
                        <div class="ad-dropzone mb-3" id="auditDropzone">
                            <input type="file" name="document" id="auditFileInput" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" class="d-none" required>
                            <i class="fas fa-file-shield fa-2x mb-2" style="color:#0f5c4d;"></i>
                            <div class="fw-semibold text-slate-800 small">Tarik &amp; lepas file di sini atau klik untuk memilih</div>
                            <div class="text-slate-500 mt-1" style="font-size:0.75rem;">JPG, PNG, atau PDF (maks. 10 MB) — KTP-el, KK, Akta, Buku Nikah, Surat Pindah</div>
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

                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-slate-700 mb-1">Catatan Petugas (Opsional)</label>
                            <textarea name="catatan_petugas" rows="2" class="form-control form-control-sm" placeholder="Mis. tahun terbit lama, atau area yang tampak janggal..."></textarea>
                        </div>

                        <button type="submit" id="btnRunAudit" class="btn w-100 text-white fw-semibold rounded-3 py-2" style="background:#0f5c4d;">
                            <i class="fas fa-magnifying-glass me-1"></i> Mulai Audit Keaslian Dokumen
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
                            <div>Pratinjau dokumen akan tampil di sini setelah dipilih atau dipilih dari riwayat audit.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Right Column: Audit Result & History --}}
        <div class="col-lg-7">
            <div class="card border shadow-sm rounded-4 mb-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h6 class="fw-bold text-slate-900 mb-0"><i class="fas fa-clipboard-check me-2" style="color:#0f5c4d;"></i>Hasil Audit Keaslian</h6>
                    <span id="resultTimestamp" class="small text-slate-500"></span>
                </div>
                <div class="card-body p-4" id="auditResultBody">
                    <div class="text-center text-slate-500 py-5">
                        <i class="fas fa-shield-halved fa-2x mb-2 opacity-50"></i>
                        <div class="small">Belum ada dokumen dipilih. Unggah file di sebelah kiri atau klik salah satu riwayat di bawah.</div>
                    </div>
                </div>
            </div>

            {{-- Audit History --}}
            <div class="card border shadow-sm rounded-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold text-slate-900 mb-0"><i class="fas fa-clock-rotate-left me-2 text-secondary"></i>Riwayat Audit Mandiri</h6>
                    <span class="badge bg-light text-slate-700 border">{{ $audits->total() }} riwayat</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead style="background:#f8fafc;">
                            <tr class="text-slate-600">
                                <th class="ps-4">Dokumen &amp; Waktu</th>
                                <th>Status</th>
                                <th>Skor Risiko</th>
                                <th class="text-end pe-4">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="auditHistoryBody">
                            @forelse($audits as $row)
                                @php
                                    $st = strtoupper($row->status_final ?: 'MENCURIGAKAN');
                                    $cls = match($st) {
                                        'ASLI' => 'ad-badge-asli',
                                        'PALSU' => 'ad-badge-palsu',
                                        default => 'ad-badge-mencurigakan',
                                    };
                                @endphp
                                <tr>
                                    <td class="ps-4">
                                        <div class="fw-semibold text-slate-800">{{ Str::limit($row->original_filename ?: $row->jenis_dokumen, 36) }}</div>
                                        <div class="text-slate-500" style="font-size:0.74rem;">
                                            {{ $row->jenis_dokumen }} · {{ $row->tipe_dokumen_fisik ?: '-' }} · {{ $row->created_at->timezone('Asia/Jakarta')->format('d/m/y H:i') }}
                                        </div>
                                    </td>
                                    <td><span class="badge {{ $cls }}">{{ $st }}</span></td>
                                    <td class="fw-semibold">{{ $row->skor }}/100</td>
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
    const resultBody = document.getElementById('auditResultBody');
    const resultTs = document.getElementById('resultTimestamp');
    const historyBody = document.getElementById('auditHistoryBody');
    let currentBlobUrl = null;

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
        previewMeta.textContent = file.type === 'application/pdf' ? 'PDF' : 'Gambar';
        if (file.type && file.type.startsWith('image/')) {
            currentBlobUrl = URL.createObjectURL(file);
            previewBox.innerHTML = `<img src="${currentBlobUrl}" alt="Pratinjau dokumen">`;
        } else {
            previewBox.innerHTML = `<div class="text-center text-slate-600 p-4"><i class="fas fa-file-pdf fa-3x text-danger mb-2"></i><div class="small fw-semibold">${esc(file.name)}</div><div class="text-slate-500" style="font-size:0.75rem;">Halaman PDF dikonversi ke PNG 200 DPI di belakang layar saat audit berjalan.</div></div>`;
        }
    }

    function bindLoadAuditButton(btn) {
        btn.addEventListener('click', async () => {
            errAlert.classList.add('d-none');
            try {
                const resp = await fetch(btn.dataset.url, { headers: { 'Accept': 'application/json' } });
                const data = await resp.json();
                if (data.success && data.audit) {
                    showServerPreview(data.audit);
                    renderAudit(data.audit);
                }
            } catch (err) {
                errAlert.textContent = 'Gagal memuat detail riwayat audit.';
                errAlert.classList.remove('d-none');
            }
        });
    }

    function prependHistoryRow(audit) {
        if (!historyBody) return;
        const emptyRow = historyBody.querySelector('td[colspan="4"]');
        if (emptyRow) emptyRow.parentElement.remove();

        const st = String(audit.status_final || 'MENCURIGAKAN').toUpperCase();
        const cls = st === 'ASLI' ? 'ad-badge-asli' : (st === 'PALSU' ? 'ad-badge-palsu' : 'ad-badge-mencurigakan');
        const showUrl = '{{ url("kecamatan/pelayanan/audit-dokumen") }}/' + audit.id;
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td class="ps-4">
                <div class="fw-semibold text-slate-800">${esc((audit.original_filename || audit.jenis_dokumen || 'Dokumen').slice(0, 36))}</div>
                <div class="text-slate-500" style="font-size:0.74rem;">
                    ${esc(audit.jenis_dokumen || '-')} · ${esc(audit.tipe_dokumen_fisik || '-')} · Baru saja
                </div>
            </td>
            <td><span class="badge ${cls}">${esc(st)}</span></td>
            <td class="fw-semibold">${Number(audit.skor_risiko ?? 0)}/100</td>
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
    }

    function showServerPreview(audit) {
        previewMeta.textContent = audit.is_pdf ? 'PDF' : 'Gambar';
        if (!audit.is_pdf) {
            previewBox.innerHTML = `<img src="${esc(audit.preview_url)}" alt="Pratinjau dokumen">`;
        } else {
            previewBox.innerHTML = `<div class="text-center p-4"><i class="fas fa-file-pdf fa-3x text-danger mb-2"></i><div class="small fw-semibold mb-2">${esc(audit.original_filename || 'Dokumen PDF')}</div><a href="${esc(audit.preview_url)}" target="_blank" class="btn btn-outline-secondary btn-sm rounded-3">Buka PDF</a></div>`;
        }
    }

    function renderAudit(audit) {
        const res = audit.result || {};
        const status = (res.status || audit.status_final || 'MENCURIGAKAN').toUpperCase();
        const badgeCls = status === 'ASLI' ? 'ad-badge-asli' : (status === 'PALSU' ? 'ad-badge-palsu' : 'ad-badge-mencurigakan');
        const score = Number(res.skor_risiko ?? audit.skor_risiko ?? 0);
        const tipeFisik = String(res.tipe_dokumen_fisik || audit.tipe_dokumen_fisik || 'tidak_jelas');
        const isPhotocopy = tipeFisik.toLowerCase() === 'fotokopi';
        const teknis = res.hasil_cek_teknis || {};
        const qr = teknis.qr || {};
        const meta = teknis.metadata || {};
        const nik = teknis.nik || {};
        const piksel = teknis.forensik_piksel || {};
        const temuan = Array.isArray(res.temuan_auditor) ? res.temuan_auditor : [];
        const ekstraksi = res.data_ekstraksi || {};

        resultTs.textContent = (audit.created_at_formatted || '') + (audit.consensus_used ? ' · Konsensus: ' + String(audit.consensus_provider || '').toUpperCase() : '');

        const photocopyBanner = isPhotocopy ? `
            <div class="alert alert-warning border rounded-3 small mb-3">
                <div class="fw-bold mb-1"><i class="fas fa-triangle-exclamation me-1"></i>Peringatan Dokumen Fotokopi / Hitam-Putih</div>
                Sistem melarang pemberian status <strong>ASLI</strong> untuk dokumen fotokopi. Petugas wajib memeriksa dokumen asli berwarna secara langsung atau meminta surat kehilangan kepolisian bila hilang.
            </div>` : '';

        const findingsHtml = temuan.length
            ? temuan.map(t => `<li class="mb-1">${esc(t)}</li>`).join('')
            : '<li class="text-slate-500">Tidak ada temuan anomali utama.</li>';

        const extractRows = [
            ['Jenis Dokumen', ekstraksi.jenis_dokumen],
            ['NIK', ekstraksi.nik],
            ['No. KK', ekstraksi.no_kk],
            ['Nama Lengkap', ekstraksi.nama_lengkap],
            ['Tempat / Tgl Lahir', [ekstraksi.tempat_lahir, ekstraksi.tanggal_lahir].filter(Boolean).join(', ')],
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

        const qrLabel = qr.qr_status === 'valid_official'
            ? 'Domain Resmi (' + esc((qr.codes && qr.codes[0]?.domain) || 'resmi') + ')'
            : (qr.qr_status === 'qr_blurry_unreadable'
                ? 'Terdeteksi namun BURAM / Tidak Terbaca (Risiko Tinggi)'
                : (qr.qr_status === 'decoded_non_official'
                    ? 'Domain TIDAK Resmi'
                    : (qr.qr_status === 'not_checked' ? 'Belum diperiksa (OpenCV offline)' : 'Tidak terdeteksi')));

        resultBody.innerHTML = `
            ${photocopyBanner}
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 p-3 rounded-3 border mb-3" style="background:#f8fafc;border-color:#e2e8f0;">
                <div>
                    <div class="small text-slate-500 mb-1">Status Pemeriksaan Awal</div>
                    <span class="badge ${badgeCls} fs-6 px-3 py-2">${esc(status)}</span>
                    <span class="badge bg-light text-slate-700 border ms-2 text-capitalize">Fisik: ${esc(tipeFisik)}</span>
                </div>
                <div class="text-end">
                    <div class="small text-slate-500">Skor Risiko</div>
                    <div class="fs-3 fw-bold text-slate-900 lh-1">${score}<span class="fs-6 text-slate-400">/100</span></div>
                </div>
            </div>

            <div class="mb-3">
                <div class="fw-bold small text-slate-800 mb-2">Rekomendasi Petugas</div>
                <div class="p-3 rounded-3 small" style="background:#f0fdf4;border:1px solid #bbf7d0;color:#14532d;">
                    ${esc(res.rekomendasi_petugas || 'Lakukan verifikasi manual sesuai SOP.')}
                </div>
            </div>

            <div class="row g-2 mb-3 small">
                <div class="col-md-4">
                    <div class="border rounded-3 p-2 h-100">
                        <div class="text-slate-500" style="font-size:0.72rem;">QR Code TTE BSrE</div>
                        <div class="fw-semibold text-slate-800">${qrLabel}</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="border rounded-3 p-2 h-100">
                        <div class="text-slate-500" style="font-size:0.72rem;">Validasi 16-Digit NIK</div>
                        <div class="fw-semibold text-slate-800">${nik.valid === true ? 'Struktur Valid' : (nik.valid === false ? 'TIDAK Valid' : 'Tidak tersedia')}</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="border rounded-3 p-2 h-100">
                        <div class="text-slate-500" style="font-size:0.72rem;">Anomali Piksel (OpenCV)</div>
                        <div class="fw-semibold text-slate-800">${piksel.available ? (piksel.anomaly_score ?? 0) + ' / 1.00' : 'Fallback Mode'}</div>
                    </div>
                </div>
            </div>

            <div class="mb-3">
                <div class="fw-bold small text-slate-800 mb-1">Temuan Auditor</div>
                <ul class="small text-slate-700 ps-3 mb-0">${findingsHtml}</ul>
            </div>

            ${meta.suspicious_software_detected ? `<div class="alert alert-danger py-2 px-3 small rounded-3 mb-3"><strong>Jejak Software Pengedit:</strong> ${esc((meta.matched_editors || []).join(', '))}</div>` : ''}

            <div>
                <div class="fw-bold small text-slate-800 mb-2">Data Hasil Ekstraksi (NIK/No. KK Disensor)</div>
                <div class="table-responsive border rounded-3">
                    <table class="table mb-0 ad-kv-table">
                        <tbody>${extractRows || '<tr><td colspan="2" class="text-center text-slate-500 py-3">Tidak ada field terbaca.</td></tr>'}</tbody>
                    </table>
                </div>
            </div>
        `;
    }

    dropzone.addEventListener('click', () => fileInput.click());
    dropzone.addEventListener('dragover', e => { e.preventDefault(); dropzone.classList.add('is-dragover'); });
    dropzone.addEventListener('dragleave', () => dropzone.classList.remove('is-dragover'));
    dropzone.addEventListener('drop', e => {
        e.preventDefault();
        dropzone.classList.remove('is-dragover');
        if (e.dataTransfer.files && e.dataTransfer.files[0]) {
            fileInput.files = e.dataTransfer.files;
            showLocalPreview(e.dataTransfer.files[0]);
        }
    });
    fileInput.addEventListener('change', () => {
        if (fileInput.files && fileInput.files[0]) showLocalPreview(fileInput.files[0]);
    });

    form.addEventListener('submit', async e => {
        e.preventDefault();
        errAlert.classList.add('d-none');
        if (!fileInput.files || !fileInput.files[0]) {
            errAlert.textContent = 'Pilih file dokumen terlebih dahulu.';
            errAlert.classList.remove('d-none');
            return;
        }

        const fd = new FormData(form);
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
            if (!resp.ok || !data.success) {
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
            btnRun.innerHTML = '<i class="fas fa-magnifying-glass me-1"></i> Mulai Audit Keaslian Dokumen';
        }
    });

    document.querySelectorAll('.btn-load-audit').forEach(bindLoadAuditButton);
})();
</script>
@endpush
@endsection

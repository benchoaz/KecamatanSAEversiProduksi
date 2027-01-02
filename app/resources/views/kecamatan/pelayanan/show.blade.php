@extends('layouts.kecamatan')

@section('title', 'Detail ' . $complaint->category_label . ' #' . $complaint->uuid)

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<style>
    .da-panel {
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
        background: var(--da-surface);
        border: 1px solid var(--da-border);
        border-radius: var(--da-radius);
        overflow: hidden;
        margin-bottom: 1.5rem;
        color: var(--da-ink);
    }

    .da-mono {
        font-family: 'IBM Plex Mono', ui-monospace, SFMono-Regular, Menlo, monospace;
        font-variant-numeric: tabular-nums;
    }

    .da-panel-head {
        padding: 1rem 1.25rem;
        border-bottom: 1px solid var(--da-border);
        background: var(--da-surface);
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 0.75rem;
    }

    .da-panel-title {
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--da-ink);
        margin: 0;
        line-height: 1.3;
    }

    .da-panel-sub {
        font-size: 0.78rem;
        color: var(--da-muted);
        margin: 0.2rem 0 0;
    }

    .da-disclaimer-tag {
        display: inline-block;
        font-size: 0.7rem;
        font-weight: 600;
        letter-spacing: 0.03em;
        color: var(--da-ink-2);
        background: var(--da-subtle);
        border: 1px solid var(--da-border);
        border-radius: 4px;
        padding: 0.15rem 0.45rem;
        margin-top: 0.35rem;
    }

    .da-panel-body {
        padding: 1.25rem;
    }

    .da-btn-primary {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        background: var(--da-accent);
        color: #ffffff;
        border: 1px solid var(--da-accent);
        border-radius: var(--da-radius-sm);
        padding: 0.45rem 0.85rem;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        transition: background-color 140ms ease, border-color 140ms ease;
    }

    .da-btn-primary:hover:not(:disabled) {
        background: var(--da-accent-hover);
        border-color: var(--da-accent-hover);
        color: #ffffff;
    }

    .da-btn-primary:focus-visible,
    .da-btn-secondary:focus-visible {
        outline: 2px solid var(--da-accent);
        outline-offset: 2px;
    }

    .da-btn-primary:disabled,
    .da-btn-secondary:disabled {
        opacity: 0.55;
        cursor: not-allowed;
    }

    .da-btn-secondary {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        background: var(--da-surface);
        color: var(--da-ink);
        border: 1px solid var(--da-border-strong);
        border-radius: var(--da-radius-sm);
        padding: 0.45rem 0.75rem;
        font-size: 0.78rem;
        font-weight: 600;
        text-decoration: none;
        cursor: pointer;
        transition: background-color 140ms ease, border-color 140ms ease;
    }

    .da-btn-secondary:hover:not(:disabled) {
        background: var(--da-bg);
        border-color: var(--da-ink-2);
        color: var(--da-ink);
    }

    .da-context-box {
        background: var(--da-bg);
        border: 1px solid var(--da-border);
        border-radius: var(--da-radius-sm);
        padding: 0.9rem 1rem;
        margin-bottom: 1rem;
    }

    .da-input {
        width: 100%;
        background: var(--da-surface);
        border: 1px solid var(--da-border-strong);
        border-radius: var(--da-radius-sm);
        color: var(--da-ink);
        font-size: 0.8rem;
        padding: 0.42rem 0.65rem;
    }

    .da-input:focus {
        outline: none;
        border-color: var(--da-accent);
        box-shadow: 0 0 0 3px rgba(15, 92, 77, 0.14);
    }

    .da-ledger-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        border: 1px solid var(--da-border);
        border-radius: var(--da-radius-sm);
        overflow: hidden;
        margin-bottom: 1rem;
    }

    @media (max-width: 767.98px) {
        .da-ledger-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    .da-ledger-cell {
        padding: 0.75rem 0.85rem;
        border-right: 1px solid var(--da-border);
        border-bottom: 1px solid var(--da-border);
        background: var(--da-bg);
        min-width: 0;
    }

    .da-ledger-cell:last-child {
        border-right: 0;
    }

    @media (min-width: 768px) {
        .da-ledger-cell {
            border-bottom: 0;
        }
    }

    .da-ledger-k {
        font-size: 0.68rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--da-muted);
        margin-bottom: 0.25rem;
    }

    .da-ledger-v {
        font-size: 1rem;
        font-weight: 700;
        color: var(--da-ink);
        line-height: 1.25;
        font-variant-numeric: tabular-nums;
    }

    .da-bar {
        height: 4px;
        background: var(--da-border);
        border-radius: 2px;
        margin-top: 0.4rem;
        overflow: hidden;
    }

    .da-bar-fill {
        height: 100%;
        border-radius: 2px;
    }

    .da-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.03em;
        padding: 0.18rem 0.5rem;
        border-radius: 4px;
        border: 1px solid var(--da-border);
        background: var(--da-subtle);
        color: var(--da-ink);
        line-height: 1.2;
    }

    .da-pill.is-rendah,
    .da-pill.is-sesuai {
        background: var(--da-ok-bg);
        border-color: var(--da-ok-border);
        color: var(--da-ok-ink);
    }

    .da-pill.is-sedang,
    .da-pill.is-dugaan {
        background: var(--da-warn-bg);
        border-color: var(--da-warn-border);
        color: var(--da-warn-ink);
    }

    .da-pill.is-dugaan {
        border-style: dashed;
    }

    .da-pill.is-tinggi,
    .da-pill.is-tidak_sesuai {
        background: var(--da-err-bg);
        border-color: var(--da-err-border);
        color: var(--da-err-ink);
    }

    .da-pill.is-fakta {
        background: #ffffff;
        border-color: var(--da-ink-2);
        color: var(--da-ink);
    }

    .da-pill.is-neutral {
        background: var(--da-subtle);
        border-color: var(--da-border-strong);
        color: var(--da-ink-2);
    }

    .da-summary-box {
        border: 1px solid var(--da-border);
        border-left: 3px solid var(--da-border-strong);
        border-radius: var(--da-radius-sm);
        padding: 0.75rem 0.95rem;
        margin-bottom: 1rem;
        font-size: 0.84rem;
        line-height: 1.55;
        color: var(--da-ink-2);
        background: var(--da-surface);
    }

    .da-summary-box.is-rendah { border-left-color: var(--da-ok-ink); }
    .da-summary-box.is-sedang { border-left-color: var(--da-warn-ink); }
    .da-summary-box.is-tinggi { border-left-color: var(--da-err-ink); }

    .da-section-label {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--da-muted);
        margin: 0 0 0.5rem;
    }

    .da-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.79rem;
        border: 1px solid var(--da-border);
        border-radius: var(--da-radius-sm);
        overflow: hidden;
    }

    .da-table th {
        background: var(--da-bg);
        color: var(--da-muted);
        font-size: 0.68rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 0.5rem 0.65rem;
        border-bottom: 1px solid var(--da-border);
        text-align: left;
    }

    .da-table td {
        padding: 0.55rem 0.65rem;
        border-bottom: 1px solid var(--da-border);
        color: var(--da-ink-2);
        vertical-align: top;
        line-height: 1.45;
    }

    .da-table tr:last-child td {
        border-bottom: 0;
    }

    .da-list-clean {
        margin: 0;
        padding-left: 1.15rem;
        font-size: 0.81rem;
        color: var(--da-ink-2);
        line-height: 1.55;
    }

    .da-list-clean li {
        margin-bottom: 0.25rem;
    }

    .da-sub-box {
        border: 1px solid var(--da-border);
        border-radius: var(--da-radius-sm);
        padding: 0.7rem 0.85rem;
        background: var(--da-bg);
        height: 100%;
    }

    .da-json-pre {
        background: #0f172a;
        color: #e2e8f0;
        border-radius: var(--da-radius-sm);
        padding: 0.85rem 1rem;
        font-size: 0.74rem;
        line-height: 1.5;
        max-height: 360px;
        overflow: auto;
        margin: 0.75rem 0 0;
        white-space: pre-wrap;
        word-break: break-word;
    }

    .da-audit-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.5rem;
        padding-top: 0.85rem;
        margin-top: 1rem;
        border-top: 1px solid var(--da-border);
        font-size: 0.74rem;
        color: var(--da-muted);
    }

    .da-state-box {
        border: 1px dashed var(--da-border-strong);
        border-radius: var(--da-radius-sm);
        background: var(--da-bg);
        padding: 1.1rem 1.25rem;
        font-size: 0.82rem;
        color: var(--da-ink-2);
        line-height: 1.5;
    }

    .da-state-err {
        border: 1px solid var(--da-err-border);
        border-left: 3px solid var(--da-err-ink);
        background: var(--da-err-bg);
        color: var(--da-err-ink);
        border-radius: var(--da-radius-sm);
        padding: 0.75rem 0.95rem;
        font-size: 0.81rem;
        margin-bottom: 1rem;
    }

    .da-att-pill {
        display: block;
        width: 100%;
        font-size: 0.68rem;
        font-weight: 600;
        padding: 0.25rem 0.45rem;
        border-radius: 4px;
        border: 1px solid var(--da-border);
        background: var(--da-subtle);
        color: var(--da-ink-2);
        text-align: left;
        line-height: 1.3;
    }
    .da-att-pill.is-valid { background: var(--da-ok-bg); border-color: var(--da-ok-border); color: var(--da-ok-ink); }
    .da-att-pill.is-suspicious { background: var(--da-warn-bg); border-color: var(--da-warn-border); color: var(--da-warn-ink); }
    .da-att-pill.is-invalid { background: var(--da-err-bg); border-color: var(--da-err-border); color: var(--da-err-ink); }

    .da-history-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.4rem 0.6rem;
        border: 1px solid var(--da-border);
        border-radius: var(--da-radius-sm);
        font-size: 0.75rem;
        background: var(--da-surface);
        cursor: pointer;
        width: 100%;
        text-align: left;
        transition: border-color 140ms ease, background-color 140ms ease;
    }
    .da-history-row:hover {
        border-color: var(--da-accent);
        background: var(--da-bg);
    }
</style>
@endpush

@section('content')
    <div class="container-fluid px-4 py-4">
        <div class="mb-4">
            <a href="{{ route('kecamatan.pelayanan.inbox') }}" class="btn btn-link text-slate-500 text-decoration-none p-0">
                <i class="fas fa-arrow-left me-1"></i> Kembali ke Inbox
            </a>
        </div>

        @if($errors->any())
            <div class="mb-4" role="alert" style="background: #fef2f2; border: 1px solid #fecaca; border-left: 3px solid #991b1b; color: #991b1b; border-radius: 8px; padding: 0.85rem 1rem; font-size: 0.84rem;">
                <strong class="d-block mb-1">Periksa kembali isian berikut:</strong>
                <ul class="mb-0 ps-3">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if(appProfile()->validation_sop_text)
            <div class="mb-4 d-flex align-items-start gap-3" style="background: #f8fafc; border: 1px solid #e2e8f0; border-left: 3px solid #0f5c4d; border-radius: 10px; padding: 1rem 1.25rem;">
                <div class="flex-shrink-0 d-flex align-items-center justify-content-center" style="width: 34px; height: 34px; border-radius: 6px; background: #ffffff; border: 1px solid #cbd5e1; color: #0f5c4d;">
                    <i class="fas fa-clipboard-check"></i>
                </div>
                <div>
                    <h6 class="mb-1 fw-bold" style="color: #0f172a; font-size: 0.9rem;">Prosedur Standar Verifikasi (SOP)</h6>
                    <div class="mb-0 small" style="color: #334155; line-height: 1.55;">
                        {!! nl2br(e(appProfile()->validation_sop_text)) !!}
                    </div>
                </div>
            </div>
        @endif

        @if($complaint->recent_similar_service)
            <div class="alert alert-rose border-0 shadow-sm rounded-4 p-4 mb-4 d-flex align-items-center gap-3">
                <div class="icon-box icon-box-rose rounded-circle flex-shrink-0">
                    <i class="fas fa-exclamation-triangle fs-4 text-rose-600"></i>
                </div>
                <div>
                    <h6 class="mb-1 fw-bold text-rose-900">Peringatan: Potensi Anomali Perubahan Berulang</h6>
                    <p class="mb-0 text-rose-700 small leading-relaxed">
                        Warga dengan NIK ini telah memiliki permohonan <strong>{{ $complaint->jenis_layanan }}</strong> yang berstatus <strong>Selesai</strong> pada tanggal 
                        <strong>{{ $complaint->recent_similar_service->created_at->format('d M Y') }}</strong> ({{ $complaint->recent_similar_service->created_at->diffForHumans() }}).
                        Mohon verifikasi alasan perubahan kembali dalam waktu singkat untuk mencegah kesalahan data atau penyalahgunaan.
                    </p>
                </div>
            </div>
        @endif

        <div class="row">
            <!-- Complaint Content -->
            <div class="col-xl-8">
                <div class="card border-0 shadow-premium rounded-4 overflow-hidden mb-4 border border-slate-100">
                    <div class="card-header bg-white py-3 px-4 border-bottom border-light">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                            <div class="d-flex align-items-center gap-3 min-w-0">
                                <div class="icon-box icon-box-primary xs flex-shrink-0">
                                    <i class="fas fa-file-alt"></i>
                                </div>
                                <div class="min-w-0">
                                    <h5 class="mb-0 fw-bold fs-6">Dokumen {{ $complaint->category_label }}</h5>
                                    <p class="text-[10px] text-slate-400 mb-0 uppercase tracking-wider text-truncate">
                                        UUID: {{ $complaint->uuid }}
                                    </p>
                                </div>
                            </div>
                            <div class="d-flex flex-wrap gap-2 align-items-center flex-shrink-0">
                                {{-- PIN Display - High contrast civic badge --}}
                                <div class="px-3 py-1 rounded-3 flex-shrink-0" style="background-color: #0f5c4d; color: #ffffff; border: 1px solid #0b473b;">
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="fas fa-key" style="color: #a7f3d0;"></i>
                                        <span class="small" style="color: #d1fae5; font-weight: 600;">PIN:</span>
                                        <span class="fw-bold fs-6 da-mono" style="letter-spacing: 0.1em; color: #ffffff;">{{ $complaint->tracking_code }}</span>
                                    </div>
                                </div>
                                {{-- PENDING FEATURE: Uncomment when receipt and qr routes are implemented
                                <a href="{{ route('receipt.download', $complaint->uuid) }}" 
                                   class="btn btn-sm btn-primary rounded-3" 
                                   target="_blank"
                                   title="Download Struk PDF">
                                    <i class="fas fa-download me-1"></i> Struk
                                </a>
                                <a href="{{ route('qr.generate', $complaint->uuid) }}" 
                                   class="btn btn-sm btn-outline-primary rounded-3" 
                                   target="_blank"
                                   title="Lihat QR Code">
                                    <i class="fas fa-qrcode"></i>
                                </a>
                                --}}
                                <span class="text-slate-400 small">
                                    {{ $complaint->created_at->format('d M Y, H:i') }} WIB
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        @php
                            $rawUraian = $complaint->uraian;
                            
                            // Extract Instansi Tujuan
                            $tujuan = '-';
                            if (preg_match('/\[Tujuan:\s*(.*?)\]/', $rawUraian, $matches)) {
                                $tujuan = $matches[1];
                            }

                            // Extract Privacy flags
                            $isAnonim = str_contains($rawUraian, '[ANONIM]');
                            $isRahasia = str_contains($rawUraian, '[RAHASIA]');

                            // Clean Uraian (remove all tags at start)
                            $cleanUraian = preg_replace('/^(\[.*?\]\s*)+/', '', $rawUraian);
                        @endphp

                        <div class="row g-4 mb-5">
                            <div class="col-md-6 col-lg-3">
                                <label class="text-[10px] text-slate-400 uppercase fw-bold tracking-wider mb-1 d-block">Nama Pemohon</label>
                                <p class="fw-bold text-teal-700 mb-0 small">
                                    {{ $complaint->nama_pemohon ?? 'Sistem Bot' }}
                                    @if($isAnonim)
                                        <span class="badge bg-slate-200 text-slate-600 text-[9px] ms-1">ANONIM</span>
                                    @endif
                                </p>
                                @if($complaint->nik)
                                    <div class="d-flex align-items-center gap-1">
                                        <small class="text-[9px] text-slate-500 font-medium">NIK: {{ $complaint->nik }}</small>
                                        @if($complaint->recent_similar_service)
                                            <span class="badge bg-rose-500 text-white text-[8px] px-1 rounded-1" title="Pernah merubah status ini dalam 3 bulan terakhir">
                                                <i class="fas fa-exclamation-triangle me-1"></i> ANOMALI
                                            </span>
                                        @endif
                                    </div>
                                @endif
                            </div>
                            <div class="col-md-6 col-lg-3">
                                <label class="text-[10px] text-slate-400 uppercase fw-bold tracking-wider mb-1 d-block">Jenis Layanan & Tujuan</label>
                                <p class="fw-bold text-slate-800 mb-0 small">{{ $complaint->jenis_layanan }}</p>
                                <span class="text-[10px] text-slate-500 block mt-1"><i class="fas fa-building me-1 opacity-50"></i> {{ $tujuan }}</span>
                            </div>
                            <div class="col-md-6 col-lg-3">
                                <label class="text-[10px] text-slate-400 uppercase fw-bold tracking-wider mb-1 d-block">Privasi & Keamanan</label>
                                <div class="d-flex gap-1">
                                    @if($isRahasia)
                                        <span class="badge bg-rose-100 text-rose-600 text-[9px] border border-rose-200"><i class="fas fa-lock me-1"></i> RAHASIA</span>
                                    @else
                                        <span class="badge bg-emerald-100 text-emerald-600 text-[9px] border border-emerald-200"><i class="fas fa-lock-open me-1"></i> PUBLIK</span>
                                    @endif
                                    @if($isAnonim)
                                        <span class="badge bg-slate-100 text-slate-600 text-[9px] border border-slate-200"><i class="fas fa-user-secret me-1"></i> SAMARKAN</span>
                                    @endif
                                </div>
                            </div>
                            <div class="col-md-6 col-lg-3">
                                <label class="text-[10px] text-slate-400 uppercase fw-bold tracking-wider mb-1 d-block">Kontak Pelapor</label>
                                @php
                                    $waRaw = preg_replace('/[^0-9]/', '', $complaint->whatsapp);
                                    // Normalize to 0-prefix for display (Indonesian style)
                                    $waDisplay = $waRaw;
                                    if (str_starts_with($waRaw, '62')) {
                                        $waDisplay = '0' . substr($waRaw, 2);
                                    }
                                    // Build wa.me link (needs 62 prefix)
                                    $waLink = str_starts_with($waRaw, '62') ? $waRaw : '62' . ltrim($waRaw, '0');
                                @endphp
                                <a href="https://wa.me/{{ $waLink }}" target="_blank"
                                    class="text-emerald-600 fw-bold text-decoration-none small">
                                    <i class="fab fa-whatsapp me-1"></i> {{ $waDisplay }}
                                </a>
                            </div>
                        </div>

                        <div class="mb-5">
                            <label class="text-[10px] text-slate-400 uppercase fw-bold tracking-wider mb-2 d-block">
                                {{ $complaint->category == 'pelayanan' ? 'Uraian Permohonan' : 'Uraian / Aspirasi Masyarakat' }}
                            </label>
                            <div class="p-4 bg-slate-50 border border-slate-100 rounded-4 text-slate-700 leading-relaxed fs-6">
                                {{ $cleanUraian }}
                            </div>
                        </div>

                        @php $allAttachments = $complaint->attachments; @endphp
                        @if($allAttachments->count() > 0)
                            <div class="mb-0">
                                <label class="text-[10px] text-slate-400 uppercase fw-bold tracking-wider mb-3 d-block">Lampiran Berkas ({{ $allAttachments->count() }})</label>
                                <div class="row g-3">
                                    @foreach($allAttachments as $attachment)
                                        @php
                                            $attLevel = $attachment->ai_suspicion_level;
                                            $attClass = $attachment->ai_status === 'valid' ? 'is-valid' : ($attachment->ai_status === 'suspicious' ? 'is-suspicious' : ($attachment->ai_status === 'invalid' ? 'is-invalid' : ''));
                                        @endphp
                                        <div class="col-6 col-md-4 col-lg-3">
                                            <div class="card border shadow-none rounded-3 overflow-hidden h-100" style="border-color: #e2e8f0 !important;">
                                                <div class="bg-slate-50 border-bottom p-2 text-center" style="height: 100px; display: flex; align-items: center; justify-content: center;">
                                                    @php
                                                        $isPdf = str_ends_with(strtolower($attachment->file_path), '.pdf');
                                                        $attUrl = route('kecamatan.pelayanan.attachment.file', $attachment->id);
                                                    @endphp
                                                    <a href="{{ $attUrl }}" target="_blank" rel="noopener" class="text-decoration-none">
                                                        @if($isPdf)
                                                            <i class="fas fa-file-pdf text-rose-500 fs-1"></i>
                                                        @else
                                                            <img src="{{ $attUrl }}" class="img-fluid rounded" style="max-height: 80px; width: auto; object-fit: contain;" alt="{{ $attachment->label }}">
                                                        @endif
                                                    </a>
                                                </div>
                                                <div class="p-2 d-flex flex-column justify-content-between flex-grow-1">
                                                    <div>
                                                        <p class="mb-1 text-[11px] fw-semibold text-slate-800 text-truncate" title="{{ $attachment->label }}">
                                                            {{ $attachment->label }}
                                                        </p>
                                                        <div id="ai-result-{{ $attachment->id }}" class="mb-2">
                                                            @if($attachment->ai_status)
                                                                <span class="da-att-pill {{ $attClass }}">
                                                                    @if($attLevel)
                                                                        {{ $attLevel }}@if(!is_null($attachment->ai_score)) &middot; {{ $attachment->ai_score }}/100 @endif
                                                                    @else
                                                                        {{ Str::limit($attachment->ai_analysis_result, 48) }}
                                                                    @endif
                                                                </span>
                                                            @endif
                                                        </div>
                                                    </div>
                                                    <div class="d-flex gap-1 align-items-stretch">
                                                        <button type="button" onclick="validateAttachment({{ $attachment->id }}, this)" class="btn btn-outline-secondary btn-sm flex-grow-1 py-1 px-2" style="font-size: 11px; border-color: #cbd5e1; color: #0f172a; min-height: 30px !important;">
                                                            <i class="fas fa-search me-1"></i> Periksa
                                                        </button>
                                                        <form action="{{ route('kecamatan.pelayanan.attachment.destroy', $attachment->id) }}" method="POST" class="m-0" onsubmit="return confirm('Hapus lampiran &quot;{{ addslashes($attachment->label) }}&quot;? File fisik akan dihapus permanen.');">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="btn btn-outline-danger btn-sm py-1 px-2 h-100" title="Hapus lampiran" style="font-size: 11px; min-height: 30px !important;">
                                                                <i class="fas fa-trash-alt"></i>
                                                            </button>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @elseif($complaint->file_path_1 || $complaint->file_path_2)
                            <!-- Fallback for legacy files -->
                            <div class="mb-0">
                                <label class="text-[10px] text-slate-400 uppercase fw-bold tracking-wider mb-3 d-block">Lampiran Berkas (Legacy)</label>
                                <div class="d-flex gap-3">
                                    @foreach(['1' => 'file_path_1', '2' => 'file_path_2'] as $slot => $field)
                                        @if($complaint->$field)
                                            @php 
                                                $path = $complaint->$field;
                                                $isPdf = str_ends_with(strtolower($path), '.pdf');
                                                $legacyUrl = route('kecamatan.pelayanan.legacy.file', ['id' => $complaint->id, 'slot' => $slot]);
                                            @endphp
                                            <a href="{{ $legacyUrl }}" target="_blank" rel="noopener"
                                                class="attachment-preview shadow-sm rounded-4 border border-slate-200 overflow-hidden bg-slate-100 d-flex flex-column align-items-center justify-content-center text-decoration-none p-0">
                                                @if($isPdf)
                                                    <i class="fas fa-file-pdf text-rose-500 fs-2 mb-1"></i>
                                                    <span class="text-[8px] fw-bold text-slate-500 tracking-tighter">LIHAT PDF</span>
                                                @else
                                                    <img src="{{ $legacyUrl }}"
                                                        class="object-cover w-100 h-100">
                                                @endif
                                            </a>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                @php
                    $latestScreening = $complaint->documentScreenings->first();
                    $hasAnyFiles = $complaint->attachments->count() > 0 || $complaint->file_path_1 || $complaint->file_path_2;
                    $screeningHistoryJson = $complaint->documentScreenings->map(function ($s) {
                        return [
                            'screening' => [
                                'id' => $s->id,
                                'provider' => $s->provider,
                                'model_used' => $s->model_used,
                                'attachments_count' => $s->attachments_count,
                                'attachment_id' => $s->attachment_id,
                                'tingkat_kecurigaan' => $s->tingkat_kecurigaan,
                                'skor' => $s->skor,
                                'keyakinan' => $s->keyakinan,
                                'ringkasan' => $s->ringkasan,
                                'screened_by_name' => $s->screener?->nama_lengkap ?? $s->screener?->username ?? 'Petugas',
                                'created_at_formatted' => $s->created_at->format('d M Y, H:i').' WIB',
                            ],
                            'result' => $s->result_json,
                        ];
                    })->values();
                @endphp

                {{-- Panel Pemeriksa Awal Keaslian Dokumen (AI Terisolasi) --}}
                <section class="da-panel" aria-labelledby="daPanelTitle">
                    <div class="da-panel-head">
                        <div>
                            <h2 id="daPanelTitle" class="da-panel-title">Pemeriksa Awal Dokumen</h2>
                            <p class="da-panel-sub">Klik <strong>Periksa</strong> di tiap lampiran untuk forensik QR TTE, NIK/No. KK/NISN &amp; tulisan tangan; atau <strong>Periksa Seluruh Berkas</strong> untuk cocok silang antar lampiran.</p>
                            <span class="da-disclaimer-tag">Alat bantu penyaringan awal &mdash; keputusan akhir ada pada petugas pelayanan</span>
                        </div>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <a href="{{ route('kecamatan.pelayanan.audit-dokumen.index') }}" class="da-btn-secondary text-decoration-none">
                                <i class="fas fa-file-shield"></i> Audit Mandiri
                            </a>
                            <button type="button" class="da-btn-secondary" data-bs-toggle="collapse" data-bs-target="#daUploadCollapse" aria-expanded="false" aria-controls="daUploadCollapse">
                                <i class="fas fa-paperclip"></i> Tambah Berkas
                            </button>
                            <button type="button" class="da-btn-secondary" data-bs-toggle="collapse" data-bs-target="#daContextCollapse" aria-expanded="false" aria-controls="daContextCollapse">
                                <i class="fas fa-sliders-h"></i> Konteks Tambahan
                            </button>
                            <button type="button" id="btnScreenAllDocs" class="da-btn-primary" {{ (!$documentAiReady || !$hasAnyFiles) ? 'disabled' : '' }}>
                                <i class="fas fa-shield-alt"></i> Periksa Seluruh Berkas
                            </button>
                        </div>
                    </div>

                    <div class="da-panel-body">
                        @if(!empty($bundleConsistency['checked']))
                            @php
                                $bcStatus = $bundleConsistency['status'] ?? 'konsisten';
                                $bcBg = $bcStatus === 'tidak_konsisten'
                                    ? 'background:#fef2f2;border:1px solid #fecaca;color:#991b1b;'
                                    : ($bcStatus === 'perlu_cek'
                                        ? 'background:#fffbeb;border:1px solid #fde68a;color:#92400e;'
                                        : 'background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;');
                                $bcIcon = $bcStatus === 'tidak_konsisten'
                                    ? 'fa-triangle-exclamation'
                                    : ($bcStatus === 'perlu_cek' ? 'fa-circle-exclamation' : 'fa-check-double');
                                $bcTitle = $bcStatus === 'tidak_konsisten'
                                    ? 'Peringatan Ketidakkonsistenan Antar-Dokumen Syarat'
                                    : ($bcStatus === 'perlu_cek'
                                        ? 'Catatan Perbandingan Antar-Dokumen Syarat'
                                        : 'Dokumen Syarat Konsisten Lintas Berkas');
                            @endphp
                            <div class="rounded-3 p-3 mb-3 small" style="{{ $bcBg }}">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                                    <div class="fw-bold"><i class="fas {{ $bcIcon }} me-1"></i>{{ $bcTitle }}</div>
                                    <span class="badge bg-white text-dark border">{{ (int) ($bundleConsistency['documents_count'] ?? 0) }} berkas dibandingkan</span>
                                </div>
                                <div class="mb-2">{{ $bundleConsistency['summary'] ?? '' }}</div>
                                @if(!empty($bundleConsistency['mismatches']))
                                    <div class="fw-semibold mb-1">Ketidakkonsistenan (Wajib Cek Petugas):</div>
                                    <ul class="ps-3 mb-2">
                                        @foreach($bundleConsistency['mismatches'] as $mm)
                                            <li>{{ $mm }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                                @if(!empty($bundleConsistency['notes']))
                                    <div class="fw-semibold mb-1">Catatan Tambahan:</div>
                                    <ul class="ps-3 mb-2">
                                        @foreach($bundleConsistency['notes'] as $nt)
                                            <li>{{ $nt }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                                @if(!empty($bundleConsistency['matches']))
                                    <div class="fw-semibold mb-1">Atribut yang Cocok:</div>
                                    <ul class="ps-3 mb-0">
                                        @foreach(array_slice($bundleConsistency['matches'], 0, 5) as $mt)
                                            <li>{{ $mt }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endif

                        {{-- Inline Add Attachment Form --}}
                        @php $uploadHasErrors = $errors->has('label') || $errors->has('file'); @endphp
                        <div class="collapse mb-3 {{ $uploadHasErrors ? 'show' : '' }}" id="daUploadCollapse">
                            <form action="{{ route('kecamatan.pelayanan.attachments.store', $complaint->id) }}" method="POST" enctype="multipart/form-data" class="da-context-box mb-0">
                                @csrf
                                <p class="da-section-label">Unggah Berkas Persyaratan Tambahan</p>
                                <div class="row g-2 align-items-end">
                                    <div class="col-md-5">
                                        <label for="daUploadLabel" class="small fw-semibold d-block mb-1" style="color: #334155;">Jenis Dokumen</label>
                                        <input type="text" name="label" id="daUploadLabel" value="{{ old('label') }}" class="da-input" placeholder="Mis. KTP-el, KK Asli, Akta" required maxlength="120">
                                        @error('label')
                                            <div class="small mt-1" style="color: #991b1b;">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    <div class="col-md-5">
                                        <label for="daUploadFile" class="small fw-semibold d-block mb-1" style="color: #334155;">File (JPG/PNG/PDF, maks 10 MB)</label>
                                        <input type="file" name="file" id="daUploadFile" class="da-input" accept=".jpg,.jpeg,.png,.webp,.pdf" required>
                                        @error('file')
                                            <div class="small mt-1" style="color: #991b1b;">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    <div class="col-md-2">
                                        <button type="submit" class="da-btn-primary w-100 justify-content-center" style="height: 36px;">Unggah</button>
                                    </div>
                                </div>
                            </form>
                        </div>

                        {{-- Optional Extra Context for Screening Prompt --}}
                        <div class="collapse" id="daContextCollapse">
                            <div class="da-context-box">
                                <p class="da-section-label">Konteks Tambahan untuk Pemeriksaan (Opsional)</p>
                                <div class="row g-2">
                                    <div class="col-md-3">
                                        <label for="ctxTahunTerbit" class="small fw-semibold d-block mb-1" style="color: #334155;">Tahun Terbit</label>
                                        <input type="text" id="ctxTahunTerbit" class="da-input da-mono" placeholder="Mis. 2022" maxlength="20">
                                    </div>
                                    <div class="col-md-4">
                                        <label for="ctxInstansi" class="small fw-semibold d-block mb-1" style="color: #334155;">Instansi Penerbit</label>
                                        <input type="text" id="ctxInstansi" class="da-input" placeholder="Mis. Disdukcapil Kab. Probolinggo" maxlength="150">
                                    </div>
                                    <div class="col-md-5">
                                        <label for="ctxTtl" class="small fw-semibold d-block mb-1" style="color: #334155;">Tempat / Tanggal Lahir Pemohon</label>
                                        <input type="text" id="ctxTtl" class="da-input" placeholder="Mis. Probolinggo, 14-05-1992" maxlength="150">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="ctxOrtu" class="small fw-semibold d-block mb-1" style="color: #334155;">Nama Orang Tua / Pasangan</label>
                                        <input type="text" id="ctxOrtu" class="da-input" placeholder="Opsional untuk cek sinkronisasi KK/Akta/Buku Nikah" maxlength="255">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="ctxCatatan" class="small fw-semibold d-block mb-1" style="color: #334155;">Catatan Petugas</label>
                                        <input type="text" id="ctxCatatan" class="da-input" placeholder="Mis. Pemohon menyatakan KK lama hilang" maxlength="500">
                                    </div>
                                </div>
                            </div>
                        </div>

                        @if(!$documentAiReady)
                            <div class="da-state-box d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
                                <div>
                                    <strong class="d-block mb-1" style="color: #0f172a;">AI Khusus Pemeriksa Dokumen belum siap digunakan.</strong>
                                    <span>{{ $documentAiReason ?? 'Modul ini tidak menggunakan API Key AI Bot WhatsApp. Silakan atur kunci khusus di Pengaturan Layanan.' }}</span>
                                </div>
                                <a href="{{ route('kecamatan.settings.pelayanan') }}" class="da-btn-secondary flex-shrink-0">
                                    <i class="fas fa-cog"></i> Atur API Key Khusus
                                </a>
                            </div>
                        @elseif(!$hasAnyFiles)
                            <div class="da-state-box mb-3">
                                <strong class="d-block mb-1" style="color: #0f172a;">Belum ada lampiran dokumen untuk diperiksa.</strong>
                                <span>Gunakan tombol <strong>Tambah Berkas</strong> di atas untuk mengunggah foto/PDF KTP, KK, akta, atau surat nikah warga, lalu jalankan pemeriksaan awal.</span>
                            </div>
                        @endif

                        <div id="daErrorBanner" class="da-state-err d-none" role="alert"></div>

                        <div id="daLoadingState" class="da-state-box d-none mb-3" role="status" aria-live="polite">
                            <div class="d-flex align-items-center gap-2">
                                <i class="fas fa-spinner fa-spin" style="color: #0f5c4d;"></i>
                                <strong style="color: #0f172a;">Sedang memeriksa dokumen...</strong>
                            </div>
                            <p class="mb-0 mt-1 small" style="color: #475569;">
                                Menganalisis kejelasan gambar, logika struktur NIK/No. KK, konsistensi antar dokumen, dan indikator modus M1–M6. Proses biasanya selesai dalam 5–20 detik.
                            </p>
                        </div>

                        <div id="daResultContainer"></div>
                        <div id="daHistoryContainer"></div>
                    </div>
                </section>

                @if($complaint->effective_public_response)
                    <div class="card border-0 shadow-sm rounded-4 overflow-hidden border border-emerald-100 bg-emerald-50/10">
                        <div class="card-body p-4">
                            <div class="d-flex align-items-center gap-2 mb-3">
                                <i class="fas fa-comment-dots text-emerald-500"></i>
                                <h6 class="mb-0 fw-bold text-emerald-900 small">Respon Publik (Yang Dilihat Masyarakat)</h6>
                            </div>
                            <p class="text-slate-700 mb-0 small leading-relaxed">{{ $complaint->effective_public_response }}</p>
                        </div>
                    </div>
                @endif
            </div>

            <!-- Follow-up Sidebar -->
            <div class="col-xl-4">
                {{-- Konfirmasi Operator Layanan Desa (OLD) Status Card --}}
                @if($complaint->desa_confirmation_status && $complaint->desa_confirmation_status !== 'tidak_perlu')
                    @php $oldBadge = $complaint->desa_confirmation_badge; @endphp
                    <div class="card border shadow-sm rounded-4 overflow-hidden mb-4" style="border-color:#e2e8f0;">
                        <div class="card-header bg-white py-3 px-4 border-bottom d-flex justify-content-between align-items-center">
                            <h6 class="mb-0 fw-bold small text-slate-800"><i class="fas fa-user-check me-2" style="color:#0f5c4d;"></i>Konfirmasi Operator Layanan Desa</h6>
                            <span class="badge" style="background:{{ $oldBadge['bg'] }};color:{{ $oldBadge['color'] }};">{{ $oldBadge['short'] }}</span>
                        </div>
                        <div class="card-body p-3 small">
                            <div class="fw-semibold text-slate-800 mb-1">{{ $oldBadge['label'] }}</div>
                            @if($complaint->confirmedByOperator)
                                <div class="text-slate-600 mb-1">Diputuskan oleh: <strong>{{ $complaint->confirmedByOperator->nama }}</strong> ({{ $complaint->desa_confirmed_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB)</div>
                            @endif
                            @if($complaint->source === 'operator_layanan_desa')
                                <div class="p-2 rounded-2 mt-2" style="background:#e0f2fe;color:#075985;">Diajukan melalui jalur bantuan resmi oleh OLD ({{ $complaint->submittedByUser?->nama_lengkap ?? 'Operator' }}).</div>
                            @endif
                            @if($complaint->risk_flag)
                                <div class="p-2 rounded-2 mt-2" style="background:#fee2e2;color:#991b1b;"><strong>Peringatan Risiko Tinggi:</strong> Nomor WA ini mengajukan &gt; 3 NIK berbeda dalam 24 jam.</div>
                            @endif
                            @if($complaint->desaConfirmations && $complaint->desaConfirmations->count() > 0)
                                <div class="border-top mt-2 pt-2">
                                    @foreach($complaint->desaConfirmations->take(4) as $dc)
                                        <div class="d-flex justify-content-between text-slate-600 mb-1" style="font-size:0.75rem;">
                                            <span><strong>{{ strtoupper($dc->decision) }}</strong> {{ $dc->reason ? '— '.Str::limit($dc->reason, 45) : '' }}</span>
                                            <span class="text-nowrap ms-2">{{ $dc->created_at->timezone('Asia/Jakarta')->format('d/m H:i') }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

                <div class="card border-0 shadow-premium rounded-4 overflow-hidden mb-4 border border-slate-100">
                    <div class="card-header bg-white py-3 px-4 border-bottom border-light">
                        <div class="d-flex align-items-center gap-2">
                            <i class="fas fa-pen-nib text-primary"></i>
                            <h6 class="mb-0 fw-bold fs-6">Form Tindak Lanjut</h6>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        <form action="{{ route('kecamatan.pelayanan.update-status', $complaint->id) }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            @method('PUT')

                            <div class="mb-3">
                                <select name="status" class="form-select bg-slate-50 border-slate-200 rounded-3 small"
                                    required>
                                    <option value="{{ \App\Models\PublicService::STATUS_MENUNGGU }}" {{ $complaint->status == \App\Models\PublicService::STATUS_MENUNGGU ? 'selected' : '' }}>
                                        Menunggu Verifikasi
                                    </option>
                                    <option value="{{ \App\Models\PublicService::STATUS_MENUNGGU_KELENGKAPAN }}" {{ $complaint->status == \App\Models\PublicService::STATUS_MENUNGGU_KELENGKAPAN ? 'selected' : '' }}>
                                        Menunggu Kelengkapan Berkas
                                    </option>
                                    <option value="{{ \App\Models\PublicService::STATUS_DIPROSES }}" {{ $complaint->status == \App\Models\PublicService::STATUS_DIPROSES ? 'selected' : '' }}>
                                        Sedang Diproses
                                    </option>
                                    <option value="{{ \App\Models\PublicService::STATUS_SELESAI }}" {{ $complaint->status == \App\Models\PublicService::STATUS_SELESAI ? 'selected' : '' }}>
                                        Selesai
                                    </option>
                                    <option value="{{ \App\Models\PublicService::STATUS_DITOLAK }}" {{ $complaint->status == \App\Models\PublicService::STATUS_DITOLAK ? 'selected' : '' }}>
                                        Ditolak / Tidak Valid
                                    </option>
                                </select>
                                <div id="incompleteDocsHint" class="small mt-2 p-2 rounded-2" style="display: none; background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412; font-size: 11px; line-height: 1.45;">
                                    Tuliskan daftar dokumen wajib yang kurang pada kolom <strong>Tanggapan Untuk Publik</strong> agar otomatis terkirim ke WhatsApp pemohon.
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-bold text-slate-700">Tanggapan Untuk Publik</label>
                                <textarea name="public_response"
                                    class="form-control bg-slate-50 border-slate-200 rounded-3 h-24 small"
                                    placeholder="Tuliskan jawaban yang akan tampil di sisi publik/masyarakat...">{{ old('public_response', $complaint->public_response) }}</textarea>
                            </div>

                            <div class="mb-4">
                                <label class="form-label small fw-bold text-slate-700">Catatan Internal Petugas</label>
                                <textarea name="internal_notes"
                                    class="form-control bg-slate-50 border-slate-200 rounded-3 h-24 small"
                                    placeholder="Catatan koordinasi internal (tidak terlihat publik)...">{{ old('internal_notes', $complaint->internal_notes) }}</textarea>
                            </div>

                            {{-- Completion Tracking (NEW) --}}
                            <div class="border-top border-slate-100 pt-4 mb-4">
                                <label class="form-label small fw-bold text-slate-700 mb-3">
                                    <i class="fas fa-check-circle text-success me-1"></i> Penyelesaian Berkas
                                </label>
                                
                                <div class="mb-3">
                                    <label class="form-label small fw-bold text-slate-600">Jenis Penyelesaian</label>
                                    <select name="completion_type" id="completionType" class="form-select bg-slate-50 border-slate-200 rounded-3 small">
                                        <option value="">Belum Selesai</option>
                                        <option value="digital" {{ old('completion_type', $complaint->completion_type) == 'digital' ? 'selected' : '' }}>
                                            Digital (Download PDF)
                                        </option>
                                        <option value="physical" {{ old('completion_type', $complaint->completion_type) == 'physical' ? 'selected' : '' }}>
                                            Fisik (Ambil di Kantor)
                                        </option>
                                        <option value="whatsapp" {{ old('completion_type', $complaint->completion_type) == 'whatsapp' ? 'selected' : '' }}>
                                            WhatsApp (Jawaban via WA)
                                        </option>
                                    </select>
                                </div>

                                {{-- Digital: Upload PDF --}}
                                <div id="digitalSection" class="mb-3" style="display: {{ old('completion_type', $complaint->completion_type) == 'digital' ? 'block' : 'none' }}">
                                    <label class="form-label small fw-bold text-slate-600">Upload Hasil (PDF) <span id="pdfRequiredMark" class="text-danger" style="display:none;">*</span></label>
                                    <input type="file" name="result_file" accept=".pdf" class="form-control form-control-sm bg-slate-50 border-slate-200 rounded-3">
                                    @error('result_file')
                                        <div class="text-danger text-[11px] fw-bold mt-1"><i class="fas fa-exclamation-triangle me-1"></i>{{ $message }}</div>
                                    @enderror
                                    @if($complaint->result_file_path)
                                        <div class="mt-3 p-2 bg-white border border-emerald-100 rounded-3 d-flex align-items-center justify-content-between">
                                            <div class="d-flex align-items-center gap-2">
                                                <i class="fas fa-file-pdf text-rose-500 fs-5"></i>
                                                <div>
                                                    <a href="{{ route('kecamatan.pelayanan.result.file', $complaint->id) }}" target="_blank" rel="noopener" class="text-emerald-700 text-[11px] fw-bold text-decoration-none hover:underline">
                                                        Lihat File Saat Ini
                                                    </a>
                                                </div>
                                            </div>
                                            <span class="badge bg-emerald-50 text-emerald-600 text-[9px] border border-emerald-200">Tersimpan</span>
                                        </div>
                                        <small class="text-muted d-block mt-1 text-[10px]"><i class="fas fa-info-circle me-1"></i>Abaikan input file jika tidak ingin mengganti PDF lama. Mengunggah baru akan menimpa file sebelumnya.</small>
                                    @else
                                        <small class="text-muted d-block mt-1">File ini bisa didownload oleh masyarakat via chat WA.</small>
                                    @endif
                                </div>

                                {{-- WhatsApp: Text Answer --}}
                                <div id="whatsappSection" class="mb-3" style="display: {{ old('completion_type', $complaint->completion_type) == 'whatsapp' ? 'block' : 'none' }}">
                                    <div class="alert border-0 rounded-3 p-3 mb-3" style="background: #e7f8ef;">
                                        <div class="d-flex align-items-center gap-2">
                                            <i class="fab fa-whatsapp text-success fs-5"></i>
                                            <div>
                                                <p class="mb-0 fw-bold small text-success">Jawaban via WhatsApp</p>
                                                <p class="mb-0 text-[10px] text-slate-500">Teks di bawah akan dikirim langsung ke nomor WA pemohon sebagai jawaban resmi.</p>
                                            </div>
                                        </div>
                                    </div>
                                    <label class="form-label small fw-bold text-slate-600">Teks Jawaban WA <span class="text-danger">*</span></label>
                                    <textarea name="wa_reply_text" id="waReplyText" rows="5"
                                        class="form-control form-control-sm bg-slate-50 border-slate-200 rounded-3 font-monospace"
                                        placeholder="Tuliskan jawaban yang akan dikirim via WhatsApp...">{{ old('wa_reply_text', $complaint->completion_type == 'whatsapp' ? $complaint->public_response : '') }}</textarea>
                                    <small class="text-muted d-block mt-1 text-[10px]"><i class="fas fa-info-circle me-1"></i>Pastikan toggle notifikasi WA di bawah dalam keadaan aktif agar pesan terkirim.</small>
                                </div>

                                {{-- Physical: Pickup Info --}}
                                <div id="physicalSection" style="display: {{ old('completion_type', $complaint->completion_type) == 'physical' ? 'block' : 'none' }}">
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold text-slate-600">Siap Diambil Tanggal</label>
                                        <input type="datetime-local" name="ready_at" 
                                            value="{{ old('ready_at', $complaint->ready_at?->format('Y-m-d\TH:i')) }}"
                                            class="form-control form-control-sm bg-slate-50 border-slate-200 rounded-3">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold text-slate-600">Ambil ke Petugas</label>
                                        <input type="text" name="pickup_person" 
                                            value="{{ old('pickup_person', $complaint->pickup_person) }}"
                                            placeholder="Contoh: Bapak Slamet (Loket 2)"
                                            class="form-control form-control-sm bg-slate-50 border-slate-200 rounded-3">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold text-slate-600">Catatan Pengambilan</label>
                                        <textarea name="pickup_notes" rows="2"
                                            class="form-control form-control-sm bg-slate-50 border-slate-200 rounded-3"
                                            placeholder="Contoh: Bawa KTP asli, Jam operasional 08:00-14:00">{{ old('pickup_notes', $complaint->pickup_notes) }}</textarea>
                                    </div>
                                </div>
                            </div>

                            {{-- WhatsApp Notification Toggle --}}
                            <div class="mb-4 d-flex align-items-center justify-content-between p-3 bg-slate-50 border border-slate-200 rounded-3 shadow-sm">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="icon-box icon-box-emerald xs bg-emerald-100 text-emerald-600 rounded-circle d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                                        <i class="fab fa-whatsapp"></i>
                                    </div>
                                    <div>
                                        <h6 class="mb-0 fw-bold text-slate-700 small">Kirim Notifikasi WA</h6>
                                        <p class="mb-0 text-[10px] text-slate-500">Beritahu warga pemohon pembaruan ini</p>
                                    </div>
                                </div>
                                <div class="form-check form-switch m-0 d-flex align-items-center">
                                    <input class="form-check-input mt-0" type="checkbox" name="send_whatsapp_notification" value="1" id="sendWaToggle" checked style="width: 2.5em; height: 1.25em; cursor: pointer;">
                                </div>
                            </div>

                            @if($complaint->desa_confirmation_status === \App\Models\PublicService::DESA_CONFIRM_DITOLAK)
                                <div class="mb-3 p-3 rounded-3 small" style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;">
                                    <div class="fw-bold mb-1"><i class="fas fa-ban me-1"></i> Berkas Ditolak OLD Desa</div>
                                    <p class="mb-2" style="font-size:0.78rem;">Status tidak dapat diubah ke <strong>Selesai</strong> tanpa alasan override tertulis (min. 10 karakter).</p>
                                    <div class="form-check mb-2">
                                        <input type="checkbox" class="form-check-input" name="override_desa_rejection" id="overrideDesaCheck" value="1" {{ old('override_desa_rejection') ? 'checked' : '' }}>
                                        <label class="form-check-label fw-semibold" for="overrideDesaCheck">Override keputusan desa (Kecamatan)</label>
                                    </div>
                                    <textarea name="override_reason" rows="2" class="form-control form-control-sm" placeholder="Alasan wajib override...">{{ old('override_reason') }}</textarea>
                                    @error('override_reason')<div class="text-danger mt-1 fw-semibold">{{ $message }}</div>@enderror
                                </div>
                            @endif

                            <button type="submit" class="btn btn-primary w-100 rounded-3 fw-bold shadow-sm py-2">
                                Simpan Tindak Lanjut
                            </button>
                        </form>
                    </div>
                </div>

                {{-- Quick Action: Bantu Daftarkan UMKM --}}
                @if($complaint->category == 'umkm' || (str_contains(strtolower($complaint->jenis_layanan), 'umkm') && !str_contains(strtolower($complaint->jenis_layanan), 'loker')))
                    <div class="card border-0 shadow-sm rounded-4 overflow-hidden border border-amber-100 bg-amber-50/10 mb-4">
                        <div class="card-body p-4">
                            <div class="d-flex align-items-center gap-2 mb-3">
                                <i class="fas fa-store-alt text-amber-500"></i>
                                <h6 class="mb-0 fw-bold text-amber-900 small">Aksi Cepat: Bantuan UMKM</h6>
                            </div>
                            <p class="text-slate-600 mb-3 small">Permintaan ini terdeteksi sebagai bantuan pendaftaran UMKM. Klik tombol di bawah untuk langsung memproses dengan data yang sudah terisi otomatis.</p>
                            <a href="{{ route('kecamatan.umkm.create') }}?from_inbox={{ $complaint->id }}&nama={{ urlencode($complaint->nama_pemohon) }}&wa={{ $complaint->whatsapp }}&desa={{ $complaint->desa_id ?? '' }}" 
                                class="btn btn-warning w-100 rounded-3 fw-bold shadow-sm py-2">
                                <i class="fas fa-hands-helping me-2"></i> Bantu Daftarkan UMKM Sekarang
                            </a>
                        </div>
                    </div>
                @endif

                {{-- Quick Action: Bantu Terbitkan Loker --}}
                @if($complaint->category == 'loker' || str_contains(strtolower($complaint->jenis_layanan), 'loker'))
                    <div class="card border-0 shadow-sm rounded-4 overflow-hidden border border-emerald-100 bg-emerald-50/10 mb-4">
                        <div class="card-body p-4">
                            <div class="d-flex align-items-center gap-2 mb-3">
                                <i class="fas fa-briefcase text-emerald-500"></i>
                                <h6 class="mb-0 fw-bold text-emerald-900 small">Aksi Cepat: Papan Loker</h6>
                            </div>
                            <p class="text-slate-600 mb-3 small">Permintaan ini adalah pendaftaran lowongan kerja. Klik tombol di bawah untuk menerbitkan ke papan informasi publik.</p>
                            <a href="{{ route('kecamatan.loker.create') }}?from_inbox={{ $complaint->id }}&title={{ urlencode($complaint->nama_pemohon) }}&wa={{ $complaint->whatsapp }}&desa_id={{ $complaint->desa_id ?? '' }}" 
                                class="btn btn-success w-100 rounded-3 fw-bold shadow-sm py-2">
                                <i class="fas fa-bullhorn me-2"></i> Bantu Terbitkan Loker Sekarang
                            </a>
                        </div>
                    </div>
                @endif

                <div class="card border-0 shadow-sm rounded-4 overflow-hidden border border-slate-100">
                    <div class="card-body p-4">
                        <h6 class="mb-3 fw-bold fs-6 text-slate-800"><i class="fas fa-history text-slate-400 me-2"></i>Riwayat Aktivitas</h6>
                        <div class="timeline-compact">
                            <div class="timeline-item pb-3 border-start border-slate-100 ps-4 position-relative">
                                <div class="dot bg-emerald-500"></div>
                                <p class="mb-0 small fw-bold text-slate-800">Berkas Diterima</p>
                                <p class="text-[10px] text-slate-400 mb-0">{{ $complaint->created_at->format('d M Y, H:i') }}</p>
                            </div>
                            @foreach($complaint->histories as $history)
                                <div class="timeline-item pb-3 border-start border-slate-100 ps-4 position-relative">
                                    <div class="dot bg-blue-500"></div>
                                    <p class="mb-0 small fw-bold text-slate-800">{{ $history->status_to_label ?? $history->status_to }}</p>
                                    <p class="text-[10px] text-slate-400 mb-1">{{ $history->created_at->format('d M Y, H:i') }} • {{ $history->user?->nama_lengkap ?? $history->user?->username ?? 'System' }}</p>
                                    @if($history->comment)
                                        <div class="p-2 bg-slate-50 rounded-3 border border-slate-100 text-[10px] text-slate-600">
                                            {{ $history->comment }}
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="card border-0 shadow-sm rounded-4 overflow-hidden border border-slate-100 mt-4">
                    <div class="card-body p-4">
                        <h6 class="mb-3 fw-bold fs-6 text-slate-800"><i class="fas fa-comment-medical text-slate-400 me-2"></i>Tambah Catatan Aktivitas</h6>
                        <form action="{{ route('kecamatan.pelayanan.history-comment', $complaint->id) }}" method="POST">
                            @csrf
                            <textarea name="comment" class="form-control border-slate-200 rounded-3 text-sm mb-3" rows="3" placeholder="Contoh: Berkas fisik telah diverifikasi, menunggu tanda tangan Camat..."></textarea>
                            <button type="submit" class="btn btn-primary w-full rounded-3 py-2 text-sm fw-bold shadow-sm">
                                <i class="fas fa-save me-2"></i>Simpan Catatan
                            </button>
                        </form>
                    </div>
                </div>

                @if($complaint->rating)
                    <div class="card border-0 shadow-sm rounded-4 overflow-hidden border border-amber-100 bg-amber-50/20 mt-4">
                        <div class="card-body p-4 text-center">
                            <h6 class="mb-2 fw-bold small text-amber-900">Survei Kepuasan Warga</h6>
                            <div class="flex justify-center gap-1 mb-2">
                                @for($i = 1; $i <= 5; $i++)
                                    <i class="fas fa-star {{ $i <= $complaint->rating ? 'text-amber-400' : 'text-slate-200' }}"></i>
                                @endfor
                            </div>
                            <p class="text-xs text-slate-700 italic mb-0">"{{ $complaint->citizen_feedback ?? 'Tidak ada komentar' }}"</p>
                            <p class="text-[10px] text-slate-400 mt-2">Diterima pada: {{ $complaint->feedback_at->format('d M Y, H:i') }}</p>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <style>
        .timeline-compact .timeline-item:last-child {
            border-left: 0 !important;
        }
        .timeline-compact .dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            position: absolute;
            left: -5px;
            top: 5px;
            border: 2px solid white;
            box-shadow: 0 0 0 1px #f1f5f9;
        }
        .attachment-preview {
            width: 100px;
            height: 100px;
            display: block;
            transition: transform 0.2s;
        }

        .attachment-preview:hover {
            transform: scale(1.05);
        }

        /* Anomaly Colors */
        .alert-rose {
            background-color: #fff1f2;
            border: 1px solid rgba(225, 29, 72, 0.1) !important;
        }
        .icon-box-rose {
            background-color: #e11d48;
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 10px rgba(225, 29, 72, 0.2);
        }
        .text-rose-900 { color: #4c0519; }
        .text-rose-700 { color: #be123c; }
    </style>

    <script>
        // Toggle completion sections
        const statusSelect = document.querySelector('select[name="status"]');
        const completionSelect = document.getElementById('completionType');
        const pdfInput = document.querySelector('input[name="result_file"]');
        const pdfRequiredMark = document.getElementById('pdfRequiredMark');
        const waReplyText = document.getElementById('waReplyText');
        const hasExistingPdf = {!! $complaint->result_file_path ? 'true' : 'false' !!};

        function checkRequirements() {
            const isSelesai = statusSelect.value === '{{ \App\Models\PublicService::STATUS_SELESAI }}';
            const isIncomplete = statusSelect.value === '{{ \App\Models\PublicService::STATUS_MENUNGGU_KELENGKAPAN }}';
            const incompleteHint = document.getElementById('incompleteDocsHint');
            if (incompleteHint) {
                incompleteHint.style.display = isIncomplete ? 'block' : 'none';
            }
            const completionVal = completionSelect?.value;

            const digitalSection  = document.getElementById('digitalSection');
            const physicalSection = document.getElementById('physicalSection');
            const whatsappSection = document.getElementById('whatsappSection');

            // Hide all sections first
            digitalSection.style.display  = 'none';
            physicalSection.style.display = 'none';
            whatsappSection.style.display = 'none';
            pdfInput.removeAttribute('required');
            if (pdfRequiredMark) pdfRequiredMark.style.display = 'none';
            if (waReplyText) waReplyText.removeAttribute('required');

            if (completionVal === 'digital') {
                digitalSection.style.display = 'block';
                // Require PDF if Selesai + no existing PDF
                if (isSelesai && !hasExistingPdf) {
                    pdfInput.setAttribute('required', 'required');
                    if (pdfRequiredMark) pdfRequiredMark.style.display = 'inline';
                }
            } else if (completionVal === 'physical') {
                physicalSection.style.display = 'block';
            } else if (completionVal === 'whatsapp') {
                whatsappSection.style.display = 'block';
                if (waReplyText) waReplyText.setAttribute('required', 'required');
            }
        }

        completionSelect?.addEventListener('change', checkRequirements);
        statusSelect?.addEventListener('change', checkRequirements);
        checkRequirements(); // run once on load

        // ── Document Authenticity Screening UI ────────────────────────────────
        const daHistory = @json($screeningHistoryJson);
        let daCurrentPayload = daHistory.length > 0 ? daHistory[0] : null;

        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function bentukLabel(val) {
            const map = {
                'asli': 'ASLI',
                'fotokopi': 'FOTOKOPI',
                'foto_layar': 'FOTO LAYAR',
                'tidak_jelas': 'TIDAK JELAS'
            };
            return map[val] || String(val || 'TIDAK JELAS').toUpperCase();
        }

        function statusDataLabel(val) {
            const map = {
                'sesuai': 'SESUAI',
                'tidak_sesuai': 'TIDAK SESUAI',
                'tidak_dapat_dinilai': 'BELUM DINILAI'
            };
            return map[val] || String(val || '').toUpperCase();
        }

        function scoreColor(level) {
            if (level === 'TINGGI') return '#991b1b';
            if (level === 'SEDANG') return '#9a3412';
            return '#166534';
        }

        function renderScreeningResult(payload) {
            const container = document.getElementById('daResultContainer');
            if (!container) return;

            if (!payload || !payload.result) {
                container.innerHTML = '';
                return;
            }

            daCurrentPayload = payload;
            const s = payload.screening || {};
            const r = payload.result || {};
            const level = ['RENDAH', 'SEDANG', 'TINGGI'].includes(String(r.tingkat_kecurigaan || '').toUpperCase())
                ? String(r.tingkat_kecurigaan).toUpperCase()
                : 'SEDANG';
            const levelCls = 'is-' + level.toLowerCase();
            const skor = Math.max(0, Math.min(100, Number(r.skor || 0)));
            const keyakinan = Math.max(0, Math.min(100, Number(r.keyakinan || 0)));
            const barColor = scoreColor(level);

            const temuan = Array.isArray(r.temuan) ? r.temuan : [];
            const validasi = Array.isArray(r.validasi_data) ? r.validasi_data : [];
            const konsistensi = Array.isArray(r.konsistensi_antar_dokumen) ? r.konsistensi_antar_dokumen : [];
            const wajar = Array.isArray(r.hal_yang_wajar) ? r.hal_yang_wajar : [];
            const tidakDinilai = Array.isArray(r.tidak_dapat_dinilai) ? r.tidak_dapat_dinilai : [];
            const rekomendasi = Array.isArray(r.rekomendasi) ? r.rekomendasi : [];

            let temuanHtml = '';
            if (temuan.length === 0) {
                temuanHtml = `<div class="da-sub-box small" style="color: #475569;">Tidak ditemukan indikator pemalsuan pada modus yang diperiksa. Tetap lakukan verifikasi sesuai SOP.</div>`;
            } else {
                const rows = temuan.map(t => {
                    const jenis = String(t.jenis || 'dugaan').toLowerCase() === 'fakta' ? 'fakta' : 'dugaan';
                    const bobot = String(t.bobot || 'sedang').toLowerCase();
                    const bobotCls = bobot === 'tinggi' ? 'is-tinggi' : (bobot === 'rendah' ? 'is-rendah' : 'is-sedang');
                    return `
                        <tr>
                            <td class="da-mono fw-semibold">${escapeHtml(t.modus || '-')}</td>
                            <td>
                                <div class="fw-semibold" style="color: #0f172a;">${escapeHtml(t.aspek || '-')}</div>
                                ${t.lokasi ? `<div class="small" style="color: #475569;">Lokasi: ${escapeHtml(t.lokasi)}</div>` : ''}
                            </td>
                            <td>${escapeHtml(t.deskripsi || '')}</td>
                            <td><span class="da-pill ${bobotCls}">${escapeHtml(bobot.toUpperCase())}</span></td>
                            <td><span class="da-pill is-${jenis}">${escapeHtml(jenis.toUpperCase())}</span></td>
                        </tr>
                    `;
                }).join('');
                temuanHtml = `
                    <div class="table-responsive">
                        <table class="da-table">
                            <thead>
                                <tr>
                                    <th style="width: 60px;">Modus</th>
                                    <th style="width: 24%;">Aspek &amp; Lokasi</th>
                                    <th>Uraian Teramati</th>
                                    <th style="width: 82px;">Bobot</th>
                                    <th style="width: 82px;">Sifat</th>
                                </tr>
                            </thead>
                            <tbody>${rows}</tbody>
                        </table>
                    </div>
                `;
            }

            const validasiRows = validasi.length === 0
                ? `<p class="small mb-0" style="color: #475569;">Tidak ada catatan validasi data terpisah.</p>`
                : validasi.map(v => {
                    const st = String(v.status || 'tidak_dapat_dinilai');
                    const stCls = st === 'sesuai' ? 'is-sesuai' : (st === 'tidak_sesuai' ? 'is-tidak_sesuai' : 'is-neutral');
                    return `
                        <div class="py-2" style="border-bottom: 1px solid #e2e8f0;">
                            <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                <span class="small fw-semibold" style="color: #0f172a;">${escapeHtml(v.pemeriksaan || '-')}</span>
                                <span class="da-pill ${stCls}">${escapeHtml(statusDataLabel(st))}</span>
                            </div>
                            ${v.keterangan ? `<div class="small" style="color: #475569;">${escapeHtml(v.keterangan)}</div>` : ''}
                        </div>
                    `;
                }).join('');

            const konsistensiRows = konsistensi.length === 0
                ? `<p class="small mb-0" style="color: #475569;">Tidak ada catatan perbandingan antar dokumen.</p>`
                : konsistensi.map(k => {
                    const st = String(k.status || 'sesuai');
                    const stCls = st === 'sesuai' ? 'is-sesuai' : 'is-tidak_sesuai';
                    return `
                        <div class="py-2" style="border-bottom: 1px solid #e2e8f0;">
                            <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                <span class="small fw-semibold" style="color: #0f172a;">${escapeHtml(k.data || '-')}</span>
                                <span class="da-pill ${stCls}">${escapeHtml(statusDataLabel(st))}</span>
                            </div>
                            ${k.keterangan ? `<div class="small" style="color: #475569;">${escapeHtml(k.keterangan)}</div>` : ''}
                        </div>
                    `;
                }).join('');

            const rekHtml = rekomendasi.length > 0
                ? `<ol class="da-list-clean mb-0">${rekomendasi.map(x => `<li>${escapeHtml(x)}</li>`).join('')}</ol>`
                : `<p class="small mb-0" style="color: #475569;">Ikuti SOP verifikasi standar petugas.</p>`;

            const wajarHtml = wajar.length > 0
                ? `<ul class="da-list-clean mb-0">${wajar.map(x => `<li>${escapeHtml(x)}</li>`).join('')}</ul>`
                : `<p class="small mb-0" style="color: #475569;">Tidak ada catatan khusus.</p>`;

            const tdHtml = tidakDinilai.length > 0
                ? `<ul class="da-list-clean mb-0">${tidakDinilai.map(x => `<li>${escapeHtml(x)}</li>`).join('')}</ul>`
                : `<p class="small mb-0" style="color: #475569;">Seluruh bagian yang relevan dapat diamati.</p>`;

            const rawJsonPretty = escapeHtml(JSON.stringify(r, null, 2));

            // Unified Forensic Pipeline result (has skor_kewajaran & skor_breakdown)
            if (typeof r.skor_kewajaran === 'number') {
                const kw = Number(r.skor_kewajaran);
                const advLabel = r.status_label || (kw >= 80 ? 'Cenderung Wajar (Layak Dilanjutkan)' : (kw >= 50 ? 'Perlu Verifikasi Tambahan' : 'Indikasi Kuat Anomali'));
                const advCls = kw >= 80 ? 'is-rendah' : (kw >= 50 ? 'is-sedang' : 'is-tinggi');
                const kwBar = kw >= 80 ? '#16a34a' : (kw >= 50 ? '#d97706' : '#dc2626');
                const breakdown = Array.isArray(r.skor_breakdown) ? r.skor_breakdown : [];
                const proofs = Array.isArray(r.kelengkapan_bukti) ? r.kelengkapan_bukti : [];
                const findings = Array.isArray(r.temuan_auditor) ? r.temuan_auditor : [];
                const qrUrl = (r.official_qr_url && String(r.official_qr_url).startsWith('https://')) ? String(r.official_qr_url) : null;
                const extLinks = Array.isArray(r.external_verify_links) ? r.external_verify_links : [];
                const actionLinks = [
                    ...(qrUrl ? [{ label: 'Buka Portal Verifikasi QR Resmi', url: qrUrl }] : []),
                    ...extLinks.filter(l => l && l.url && String(l.url).startsWith('https://')),
                ];
                const actionLinksHtml = actionLinks.length ? `<div class="mt-2 d-flex flex-wrap gap-2">${actionLinks.map(l => `<a href="${escapeHtml(l.url)}" target="_blank" rel="noopener noreferrer" class="da-btn-secondary text-decoration-none"><i class="fas fa-arrow-up-right-from-square"></i> ${escapeHtml(l.label)}</a>`).join('')}</div>` : '';

                const bGrid = breakdown.map(b => `
                    <div class="col-6 col-md-3">
                        <div class="da-sub-box h-100">
                            <div class="small" style="color:#475569;">${escapeHtml(b.label)}</div>
                            <div class="da-mono fw-bold" style="font-size:1rem;color:#0f172a;">${Number(b.score ?? 0)}/${Number(b.max ?? 0)}</div>
                            <div class="small text-truncate" title="${escapeHtml(b.note || '')}" style="color:#64748b;font-size:0.74rem;">${escapeHtml(b.note || '')}</div>
                        </div>
                    </div>`).join('');

                const proofRows = proofs.map(p => {
                    const stCls = p.status === 'ok' ? 'is-sesuai' : (p.status === 'indikasi' ? 'is-tidak_sesuai' : 'is-neutral');
                    const stLbl = p.status === 'ok' ? 'Diperiksa' : (p.status === 'indikasi' ? 'Ada Indikasi' : (p.status === 'offline' ? 'Offline' : 'Dilewati'));
                    return `<div class="py-2" style="border-bottom:1px solid #e2e8f0;"><div class="d-flex justify-content-between align-items-center gap-2 mb-1"><span class="small fw-semibold" style="color:#0f172a;">${escapeHtml(p.label)}</span><span class="da-pill ${stCls}">${stLbl}</span></div><div class="small" style="color:#475569;">${escapeHtml(p.detail || '-')}</div></div>`;
                }).join('');

                const obsHtml = findings.length
                    ? `<ul class="da-list-clean mb-0">${findings.map(f => `<li>${escapeHtml(f)}</li>`).join('')}</ul>`
                    : '<p class="small mb-0" style="color:#475569;">Tidak ditemukan catatan anomali utama.</p>';

                container.innerHTML = `
                    <div class="da-ledger-grid">
                        <div class="da-ledger-cell">
                            <div class="da-ledger-k">Saran Pemeriksaan</div>
                            <div class="da-ledger-v"><span class="da-pill ${advCls}">${escapeHtml(advLabel)}</span></div>
                        </div>
                        <div class="da-ledger-cell">
                            <div class="da-ledger-k">Skor Kewajaran Awal</div>
                            <div class="da-ledger-v da-mono">${kw}<span style="font-size:0.78rem;color:#475569;font-weight:500;">/100</span></div>
                            <div class="da-bar"><div class="da-bar-fill" style="width:${kw}%;background:${kwBar};"></div></div>
                        </div>
                        <div class="da-ledger-cell">
                            <div class="da-ledger-k">Dokumen &amp; Fisik</div>
                            <div class="small fw-bold text-truncate" style="color:#0f172a;">${escapeHtml(r.data_ekstraksi?.jenis_dokumen || s.jenis_dokumen || '-')}</div>
                            <div class="mt-1"><span class="da-pill is-neutral da-mono">${escapeHtml(String(r.tipe_dokumen_fisik || '-').replace(/_/g, ' '))}</span></div>
                        </div>
                        <div class="da-ledger-cell">
                            <div class="da-ledger-k">Efisiensi AI</div>
                            <div class="da-ledger-v da-mono" style="font-size:0.95rem;">${r.token_usage?.total_tokens ? Number(r.token_usage.total_tokens).toLocaleString('id-ID') + ' token' : '1-Pass'}</div>
                        </div>
                    </div>

                    ${bGrid ? `<div class="row g-2 mb-3">${bGrid}</div>` : ''}

                    <div class="da-summary-box ${advCls} mb-3">
                        <div class="da-section-label mb-1">Saran Langkah Pelayanan</div>
                        <div>${escapeHtml(r.rekomendasi_petugas || 'Cocokkan berkas fisik sesuai SOP.')}</div>
                        ${actionLinksHtml}
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="da-sub-box h-100">
                                <p class="da-section-label">Kelengkapan Bukti Forensik</p>
                                ${proofRows || '<p class="small mb-0" style="color:#475569;">-</p>'}
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="da-sub-box h-100">
                                <p class="da-section-label">Observasi &amp; Catatan</p>
                                ${obsHtml}
                            </div>
                        </div>
                    </div>

                    <div class="da-audit-bar">
                        <span>
                            Diperiksa oleh <strong style="color:#0f172a;">${escapeHtml(s.screened_by_name || 'Petugas')}</strong>
                            &bull; <span class="da-mono">${escapeHtml(s.created_at_formatted || '')}</span>
                            &bull; <span class="da-mono">${escapeHtml(s.model_used || 'gemini')}</span>
                        </span>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="da-btn-secondary" onclick="copyScreeningToInternalNotes()">
                                <i class="fas fa-copy"></i> Salin ke Catatan Internal
                            </button>
                            <button type="button" class="da-btn-secondary" onclick="toggleRawJson()">
                                <i class="fas fa-code"></i> JSON Mentah
                            </button>
                        </div>
                    </div>
                    <pre id="daRawJsonBlock" class="da-json-pre da-mono d-none">${rawJsonPretty}</pre>
                `;
                return;
            }

            container.innerHTML = `
                <div class="da-ledger-grid">
                    <div class="da-ledger-cell">
                        <div class="da-ledger-k">Tingkat Kecurigaan</div>
                        <div class="da-ledger-v"><span class="da-pill ${levelCls}">${escapeHtml(level)}</span></div>
                    </div>
                    <div class="da-ledger-cell">
                        <div class="da-ledger-k">Skor Risiko</div>
                        <div class="da-ledger-v da-mono">${skor}<span style="font-size: 0.78rem; color: #475569; font-weight: 500;">/100</span></div>
                        <div class="da-bar"><div class="da-bar-fill" style="width: ${skor}%; background: ${barColor};"></div></div>
                    </div>
                    <div class="da-ledger-cell">
                        <div class="da-ledger-k">Keyakinan Bukti</div>
                        <div class="da-ledger-v da-mono">${keyakinan}<span style="font-size: 0.78rem; color: #475569; font-weight: 500;">%</span></div>
                        <div class="da-bar"><div class="da-bar-fill" style="width: ${keyakinan}%; background: #0f5c4d;"></div></div>
                    </div>
                    <div class="da-ledger-cell">
                        <div class="da-ledger-k">Dokumen &amp; Bentuk</div>
                        <div class="small fw-bold text-truncate" style="color: #0f172a;" title="${escapeHtml(r.jenis_dokumen || '')}">${escapeHtml(r.jenis_dokumen || '-')}</div>
                        <div class="mt-1"><span class="da-pill is-neutral da-mono">${escapeHtml(bentukLabel(r.bentuk_dokumen))}</span></div>
                    </div>
                </div>

                <div class="da-summary-box ${levelCls}">
                    <div class="da-section-label mb-1">Ringkasan Alasan Utama</div>
                    ${escapeHtml(r.ringkasan || 'Tidak ada ringkasan.')}
                </div>

                <div class="mb-3">
                    <p class="da-section-label">Temuan per Modus (${temuan.length})</p>
                    ${temuanHtml}
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <div class="da-sub-box">
                            <p class="da-section-label">Validasi Logika Data</p>
                            ${validasiRows}
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="da-sub-box">
                            <p class="da-section-label">Konsistensi Antar Dokumen</p>
                            ${konsistensiRows}
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <div class="da-sub-box" style="background: #ffffff;">
                        <p class="da-section-label">Rekomendasi Tindak Lanjut</p>
                        ${rekHtml}
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="da-sub-box">
                            <p class="da-section-label">Hal yang Wajar</p>
                            ${wajarHtml}
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="da-sub-box">
                            <p class="da-section-label">Tidak Dapat Dinilai</p>
                            ${tdHtml}
                        </div>
                    </div>
                </div>

                <div class="da-audit-bar">
                    <span>
                        Diperiksa oleh <strong style="color: #0f172a;">${escapeHtml(s.screened_by_name || 'Petugas')}</strong>
                        &bull; <span class="da-mono">${escapeHtml(s.created_at_formatted || '')}</span>
                        &bull; <span class="da-mono">${escapeHtml(s.provider || '')}${s.model_used ? '/' + escapeHtml(s.model_used) : ''}</span>
                        &bull; ${Number(s.attachments_count || 1)} berkas
                    </span>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="da-btn-secondary" onclick="copyScreeningToInternalNotes()">
                            <i class="fas fa-copy"></i> Salin ke Catatan Internal
                        </button>
                        <button type="button" class="da-btn-secondary" onclick="toggleRawJson()">
                            <i class="fas fa-code"></i> JSON Mentah
                        </button>
                        <button type="button" class="da-btn-secondary" onclick="copyRawJson()">
                            <i class="fas fa-clipboard"></i> Salin JSON
                        </button>
                    </div>
                </div>
                <pre id="daRawJsonBlock" class="da-json-pre da-mono d-none">${rawJsonPretty}</pre>
            `;
        }

        function loadScreeningById(id) {
            const found = daHistory.find(item => item.screening && Number(item.screening.id) === Number(id));
            if (found) {
                renderScreeningResult(found);
            }
        }

        function toggleRawJson() {
            const el = document.getElementById('daRawJsonBlock');
            if (el) el.classList.toggle('d-none');
        }

        function renderHistoryList() {
            const container = document.getElementById('daHistoryContainer');
            if (!container) return;
            if (!Array.isArray(daHistory) || daHistory.length <= 1) {
                container.innerHTML = '';
                return;
            }
            const rows = daHistory.map(item => {
                const s = item.screening || {};
                const r = item.result || {};
                const lvl = String(s.tingkat_kecurigaan || r.tingkat_kecurigaan || 'SEDANG').toUpperCase();
                const cls = 'is-' + lvl.toLowerCase();
                const skor = Number(s.skor ?? r.skor ?? 0);
                const docLabel = r.jenis_dokumen || `${Number(s.attachments_count || 1)} berkas`;
                return `
                    <button type="button" class="da-history-row" onclick="loadScreeningById(${Number(s.id || 0)})">
                        <span>
                            <span class="da-pill ${cls} me-2">${escapeHtml(lvl)}</span>
                            <span class="da-mono fw-semibold">${skor}/100</span>
                            <span class="mx-1" style="color: #94a3b8;">&bull;</span>
                            <span>${escapeHtml(docLabel)}</span>
                        </span>
                        <span class="da-mono small" style="color: #475569;">${escapeHtml(s.created_at_formatted || '')}</span>
                    </button>
                `;
            }).join('');
            container.innerHTML = `
                <div class="mt-3 pt-3" style="border-top: 1px solid #e2e8f0;">
                    <p class="da-section-label">Riwayat Pemeriksaan (${daHistory.length})</p>
                    <div class="d-flex flex-column gap-1">${rows}</div>
                </div>
            `;
        }

        function copyRawJson() {
            if (!daCurrentPayload || !daCurrentPayload.result) return;
            const text = JSON.stringify(daCurrentPayload.result, null, 2);
            const notifyOk = () => Swal.fire({ icon: 'success', title: 'JSON disalin', toast: true, position: 'top-end', showConfirmButton: false, timer: 2200 });
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(notifyOk).catch(() => fallbackCopyText(text, notifyOk));
            } else {
                fallbackCopyText(text, notifyOk);
            }
        }

        function fallbackCopyText(text, onDone) {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.left = '-9999px';
            document.body.appendChild(ta);
            ta.select();
            try {
                document.execCommand('copy');
                if (typeof onDone === 'function') onDone();
            } finally {
                document.body.removeChild(ta);
            }
        }

        function copyScreeningToInternalNotes() {
            if (!daCurrentPayload || !daCurrentPayload.result) return;
            const r = daCurrentPayload.result;
            const textarea = document.querySelector('textarea[name="internal_notes"]');
            if (!textarea) return;

            const lines = [
                `[Pemeriksaan Awal AI] ${r.tingkat_kecurigaan} (Skor ${r.skor}/100, Keyakinan ${r.keyakinan}%)`,
                `Dokumen: ${r.jenis_dokumen} (${bentukLabel(r.bentuk_dokumen)})`,
                `Ringkasan: ${r.ringkasan}`,
            ];
            if (Array.isArray(r.rekomendasi) && r.rekomendasi.length > 0) {
                lines.push('Rekomendasi: ' + r.rekomendasi.join('; '));
            }
            const noteText = lines.join('\n');
            textarea.value = textarea.value.trim() ? textarea.value.trim() + '\n\n' + noteText : noteText;
            textarea.focus();
            Swal.fire({ icon: 'success', title: 'Disalin ke Catatan Internal', toast: true, position: 'top-end', showConfirmButton: false, timer: 2200 });
        }

        function setDaError(msg) {
            const banner = document.getElementById('daErrorBanner');
            if (!banner) return;
            if (!msg) {
                banner.classList.add('d-none');
                banner.textContent = '';
            } else {
                banner.classList.remove('d-none');
                banner.textContent = msg;
            }
        }

        const btnScreenAll = document.getElementById('btnScreenAllDocs');
        btnScreenAll?.addEventListener('click', async function () {
            const loading = document.getElementById('daLoadingState');
            const origHtml = btnScreenAll.innerHTML;
            setDaError('');
            btnScreenAll.disabled = true;
            btnScreenAll.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memeriksa...';
            loading?.classList.remove('d-none');

            try {
                const payload = {
                    tahun_terbit: document.getElementById('ctxTahunTerbit')?.value?.trim() || null,
                    instansi_penerbit: document.getElementById('ctxInstansi')?.value?.trim() || null,
                    tempat_tanggal_lahir: document.getElementById('ctxTtl')?.value?.trim() || null,
                    nama_orang_tua_pasangan: document.getElementById('ctxOrtu')?.value?.trim() || null,
                    catatan_petugas: document.getElementById('ctxCatatan')?.value?.trim() || null,
                };

                const response = await fetch('{{ route("kecamatan.pelayanan.screen-documents", $complaint->id) }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(payload)
                });
                const data = await response.json();

                if (response.ok && data.success) {
                    daHistory.unshift({ screening: data.screening, result: data.result });
                    renderScreeningResult({ screening: data.screening, result: data.result });
                    renderHistoryList();
                    Swal.fire({
                        icon: data.screening.tingkat_kecurigaan === 'RENDAH' ? 'success' : 'warning',
                        title: `Pemeriksaan selesai: ${data.screening.tingkat_kecurigaan} (${data.screening.skor}/100)`,
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 3500
                    });
                } else {
                    setDaError(data.message || 'Gagal menjalankan pemeriksaan awal dokumen.');
                }
            } catch (err) {
                setDaError('Gagal menghubungi server aplikasi saat memeriksa dokumen.');
            } finally {
                loading?.classList.add('d-none');
                btnScreenAll.disabled = false;
                btnScreenAll.innerHTML = origHtml;
            }
        });

        async function validateAttachment(attachmentId, btnEl) {
            const btn = btnEl || (window.event ? window.event.currentTarget : null);
            const originalContent = btn ? btn.innerHTML : '';
            const resultDiv = document.getElementById(`ai-result-${attachmentId}`);
            const loading = document.getElementById('daLoadingState');

            setDaError('');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Memeriksa...';
            }
            loading?.classList.remove('d-none');

            try {
                const response = await fetch(`/kecamatan/pelayanan/attachment/${attachmentId}/validate`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    }
                });
                const data = await response.json();

                if (response.ok && data.success) {
                    const cls = data.status === 'valid' ? 'is-valid' : (data.status === 'suspicious' ? 'is-suspicious' : 'is-invalid');
                    if (resultDiv) {
                        resultDiv.innerHTML = `<span class="da-att-pill ${cls}">${escapeHtml(data.suspicion_level || '')} &middot; ${Number(data.score || 0)}/100</span>`;
                    }
                    if (data.screening && data.result) {
                        daHistory.unshift({ screening: data.screening, result: data.result });
                        renderScreeningResult({ screening: data.screening, result: data.result });
                        renderHistoryList();
                        document.getElementById('daResultContainer')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                    const pillLabel = data.result?.status_label || data.suspicion_level || 'Selesai';
                    if (resultDiv) {
                        resultDiv.innerHTML = `<span class="da-att-pill ${cls}">${escapeHtml(pillLabel)} &middot; ${Number(data.score || 0)}/100</span>`;
                    }
                } else {
                    setDaError(data.message || 'Pemeriksaan lampiran gagal.');
                }
            } catch (error) {
                setDaError('Gagal menghubungi server AI untuk memeriksa lampiran.');
            } finally {
                loading?.classList.add('d-none');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalContent;
                }
            }
        }

        // Render latest screening and history list on initial page load
        if (daCurrentPayload) {
            renderScreeningResult(daCurrentPayload);
        }
        renderHistoryList();
    </script>
@endsection
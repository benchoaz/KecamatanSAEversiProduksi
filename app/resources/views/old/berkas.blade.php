<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Berkas OLD — {{ $submission->tracking_code }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body style="background:#f8fafc;color:#0f172a;">
<div class="container py-4" style="max-width:720px;">
    <div class="bg-white border rounded-4 shadow-sm p-4" style="border-color:#e2e8f0;">
        <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
            <div>
                <div class="small fw-semibold" style="color:#0f5c4d;">TAUTAN AMAN OPERATOR LAYANAN DESA (BERLAKU 30 MENIT)</div>
                <h1 class="h4 fw-bold mb-0 mt-1">Berkas Permohonan #{{ $submission->tracking_code }}</h1>
            </div>
            <span class="badge" style="background:#e6f4f1;color:#0f5c4d;">Desa {{ $submission->desa?->nama_desa ?? '-' }}</span>
        </div>

        <dl class="row small mb-4">
            <dt class="col-4 text-secondary">Nama Pemohon</dt>
            <dd class="col-8 fw-semibold">{{ $submission->nama_pemohon }}</dd>
            <dt class="col-4 text-secondary">NIK (Disensor)</dt>
            <dd class="col-8"><code>{{ $maskedNik }}</code></dd>
            <dt class="col-4 text-secondary">Jenis Layanan</dt>
            <dd class="col-8">{{ $submission->jenis_layanan }}</dd>
            <dt class="col-4 text-secondary">Uraian</dt>
            <dd class="col-8">{{ $submission->uraian }}</dd>
        </dl>

        <h2 class="h6 fw-bold mb-2">Lampiran Dokumen Pemohon</h2>
        <div class="list-group mb-4">
            @forelse($submission->attachments as $att)
                @php
                    $fileUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute('old.berkas.file', now()->addMinutes(30), ['token' => $token, 'attachmentId' => $att->id]);
                @endphp
                <a href="{{ $fileUrl }}" target="_blank" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    <span>{{ $att->label ?: $att->original_name }}</span>
                    <span class="badge bg-secondary">Buka Berkas</span>
                </a>
            @empty
                <div class="list-group-item text-secondary small">Tidak ada lampiran dokumen.</div>
            @endforelse
        </div>

        <div class="rounded-3 p-3 small" style="background:#f1f5f9;border:1px solid #cbd5e1;">
            <strong>Balas melalui WhatsApp bot resmi:</strong><br>
            • Setujui: <code>VALID {{ $submission->tracking_code }}</code><br>
            • Tolak: <code>TOLAK {{ $submission->tracking_code }} alasan penolakan</code>
        </div>
    </div>
</div>
</body>
</html>

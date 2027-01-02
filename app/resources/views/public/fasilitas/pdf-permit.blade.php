<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Bukti Izin Pemakaian Fasilitas — {{ $booking->booking_code }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #1e293b; line-height: 1.5; }
        .header { border-bottom: 2px solid #0f766e; padding-bottom: 12px; margin-bottom: 18px; }
        .title { font-size: 16px; font-weight: bold; color: #0f172a; margin: 0; }
        .subtitle { font-size: 11px; color: #475569; margin: 3px 0 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        td { padding: 6px 8px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .label { width: 34%; color: #475569; font-weight: bold; }
        .badge { display: inline-block; padding: 3px 10px; border-radius: 4px; background: #dcfce7; color: #166534; font-weight: bold; font-size: 11px; }
        .qr-box { margin-top: 22px; text-align: right; }
        .footer { margin-top: 20px; font-size: 10px; color: #64748b; border-top: 1px dashed #cbd5e1; padding-top: 8px; }
    </style>
</head>
<body>
    <div class="header">
        <p class="title">BUKTI IZIN PEMAKAIAN FASILITAS PUBLIK</p>
        <p class="subtitle">{{ strtoupper($appProfile?->full_region_name ?: 'KECAMATAN') }} — {{ $appProfile?->address ?: '' }}</p>
    </div>

    <table>
        <tr><td class="label">Kode Booking</td><td><strong>{{ $booking->booking_code }}</strong></td></tr>
        <tr><td class="label">Status Izin</td><td><span class="badge">{{ strtoupper($booking->status_label) }}</span></td></tr>
        <tr><td class="label">Fasilitas</td><td><strong>{{ $booking->facility?->name }}</strong></td></tr>
        <tr><td class="label">Nama Kegiatan</td><td>{{ $booking->event_title }}</td></tr>
        <tr><td class="label">Pemohon / Organisasi</td><td>{{ $booking->applicant_name }}{{ $booking->organization_name ? ' (' . $booking->organization_name . ')' : '' }}</td></tr>
        <tr><td class="label">Jadwal Mulai</td><td>{{ $booking->start_at?->timezone('Asia/Jakarta')->translatedFormat('l, d F Y H:i') }} WIB</td></tr>
        <tr><td class="label">Jadwal Selesai</td><td>{{ $booking->end_at?->timezone('Asia/Jakarta')->translatedFormat('l, d F Y H:i') }} WIB</td></tr>
        @if($booking->decision_note)
            <tr><td class="label">Catatan Petugas</td><td>{{ $booking->decision_note }}</td></tr>
        @endif
    </table>

    <div class="qr-box">
        <img src="data:image/svg+xml;base64,{{ $qrSvgBase64 }}" width="120" height="120" alt="QR Verifikasi"><br>
        <span style="font-size: 9px; color: #64748b;">Pindai QR untuk verifikasi keabsahan izin di lokasi</span>
    </div>

    <div class="footer">
        Dokumen diterbitkan secara elektronik oleh sistem {{ $appProfile?->app_name ?: 'Kecamatan' }}. Tautan verifikasi: {{ $verifyUrl }}
    </div>
</body>
</html>

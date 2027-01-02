<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Berita Acara Jejak Digital — LAPOR-{{ $pengaduan->tracking_code }}</title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; color: #0f172a; margin: 0; padding: 24px; background: #f8fafc; font-size: 12.5px; line-height: 1.5; }
        .sheet { max-width: 820px; margin: 0 auto; background: #fff; border: 1px solid #cbd5e1; padding: 32px 38px; }
        .kop { border-bottom: 3px double #0f172a; padding-bottom: 12px; margin-bottom: 18px; text-align: center; }
        .kop h1 { font-size: 15px; margin: 0; letter-spacing: 0.04em; text-transform: uppercase; }
        .kop h2 { font-size: 18px; margin: 2px 0; text-transform: uppercase; }
        .kop p { margin: 2px 0 0; font-size: 11px; color: #334155; }
        .doc-title { text-align: center; margin: 16px 0 18px; }
        .doc-title h3 { margin: 0; font-size: 14px; text-transform: uppercase; text-decoration: underline; }
        .doc-title .sub { font-family: monospace; font-size: 11.5px; color: #334155; margin-top: 4px; }
        table.meta { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        table.meta th, table.meta td { border: 1px solid #cbd5e1; padding: 6px 9px; text-align: left; vertical-align: top; }
        table.meta th { width: 28%; background: #f8fafc; font-weight: 600; color: #334155; }
        .sec-title { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; border-bottom: 1px solid #0f172a; padding-bottom: 3px; margin: 18px 0 10px; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 11px; word-break: break-all; }
        .box { background: #f8fafc; border: 1px solid #cbd5e1; padding: 10px 12px; white-space: pre-line; }
        .sign-grid { display: flex; justify-content: space-between; margin-top: 34px; }
        .sign-col { width: 42%; text-align: center; }
        .sign-space { height: 64px; }
        .toolbar { max-width: 820px; margin: 0 auto 14px; display: flex; justify-content: space-between; align-items: center; }
        .btn { padding: 7px 14px; border-radius: 6px; border: 1px solid #0f5c4d; background: #0f5c4d; color: #fff; font-weight: 600; font-size: 12px; cursor: pointer; text-decoration: none; }
        .btn-sec { background: #fff; color: #0f172a; border-color: #cbd5e1; }
        @media print {
            body { background: #fff; padding: 0; }
            .sheet { border: 0; padding: 0; max-width: 100%; }
            .toolbar { display: none; }
        }
    </style>
</head>
<body>
    @php
        $profile = appProfile();
        $regionFull = $profile->full_region_name ?: 'Kecamatan';
        $regionUpper = strtoupper($regionFull);
        $parentRegion = $profile->parent_region_name;
        $hideReporter = in_array($pengaduan->privacy_type, ['anonim', 'rahasia'], true) || $pengaduan->is_sensitive;
    @endphp
    <div class="toolbar">
        <a href="{{ route('kecamatan.pelayanan.pengaduan.show', $pengaduan->id) }}" class="btn btn-sec">&larr; Kembali ke Detail</a>
        <button type="button" class="btn" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    <div class="sheet">
        <div class="kop">
            <h1>Pemerintah {{ $parentRegion }}</h1>
            <h2>{{ $regionUpper }}</h2>
            <p>{{ $profile->address ?: 'Kantor '.$regionFull }} · Telp: {{ $profile->phone ?? '-' }}</p>
        </div>

        <div class="doc-title">
            <h3>Berita Acara Jejak Digital Penanganan Pengaduan</h3>
            <div class="sub">Nomor Tiket: LAPOR-{{ $pengaduan->tracking_code }} | Dicetak: {{ now('Asia/Jakarta')->format('d/m/Y H:i:s') }} WIB</div>
        </div>

        <table class="meta">
            <tr><th>PIN / Kode Lacak</th><td class="mono">LAPOR-{{ $pengaduan->tracking_code }} (UUID: {{ $pengaduan->uuid }})</td></tr>
            <tr><th>Waktu Masuk</th><td>{{ $pengaduan->created_at?->timezone('Asia/Jakarta')->format('d F Y, H:i:s') }} WIB (Kanal: {{ strtoupper($pengaduan->source ?? 'WEB') }})</td></tr>
            <tr><th>Lokasi / Desa</th><td>{{ $pengaduan->desa ? 'Desa '.$pengaduan->desa->nama_desa : 'Umum / Kecamatan' }}</td></tr>
            <tr><th>Urgensi &amp; Privasi</th><td>Urgensi: <strong>{{ strtoupper($pengaduan->urgency ?? 'NORMAL') }}</strong> | Privasi: <strong>{{ strtoupper($pengaduan->privacy_type ?? 'NORMAL') }}</strong>{{ $pengaduan->is_sensitive ? ' | JALUR RAHASIA PIMPINAN' : '' }}</td></tr>
            <tr><th>Identitas Pelapor</th><td>{{ $hideReporter ? 'DIRAHASIAKAN (Sesuai Mode Privasi / Perlindungan Pelapor)' : ($pengaduan->nama_pemohon ?? '-') }}</td></tr>
            <tr><th>Status Terkini</th><td><strong>{{ $pengaduan->status_label }}</strong> (Respons pertama: {{ ($pengaduan->first_responded_at ?? $pengaduan->responded_at)?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-' }} WIB)</td></tr>
            <tr><th>Hash Keutuhan (SHA-256)</th><td class="mono">{{ $pengaduan->intake_hash ?? '-' }}</td></tr>
        </table>

        <div class="sec-title">1. Uraian Pengaduan Awal</div>
        <div class="box">{{ $pengaduan->uraian }}</div>

        @if($pengaduan->public_response)
            <div class="sec-title">2. Tanggapan Resmi Kecamatan</div>
            <div class="box">{{ $pengaduan->public_response }}</div>
        @endif

        <div class="sec-title">3. Riwayat Disposisi Mitra Wilayah ({{ $pengaduan->dispositions->count() }})</div>
        @if($pengaduan->dispositions->isEmpty())
            <p style="color: #475569;">Ditangani langsung oleh internal Kecamatan (tanpa disposisi mitra eksternal).</p>
        @else
            <table class="meta">
                <tr>
                    <th style="width: 14%;">Kode</th>
                    <th style="width: 24%;">Mitra Wilayah</th>
                    <th style="width: 16%;">Status</th>
                    <th>Catatan &amp; Respons Mitra</th>
                </tr>
                @foreach($pengaduan->dispositions as $d)
                    <tr>
                        <td class="mono">DISP-{{ $d->dispatch_code }}</td>
                        <td><strong>{{ $d->partner?->name ?? 'Mitra' }}</strong><br>{{ $d->partner?->institution_name ?? '' }}</td>
                        <td>{{ $d->status_label }}<br><span class="mono">{{ $d->dispatched_at?->timezone('Asia/Jakarta')->format('d/m/y H:i') }}</span></td>
                        <td>
                            @if($d->instruction_note)<div><em>Arahan:</em> {{ $d->instruction_note }}</div>@endif
                            @if($d->partner_response)<div><em>Respons:</em> {{ $d->partner_response }}</div>@endif
                            @if($d->partner_evidence_sha256)<div class="mono">Bukti SHA-256: {{ substr($d->partner_evidence_sha256, 0, 24) }}...</div>@endif
                        </td>
                    </tr>
                @endforeach
            </table>
        @endif

        <div class="sec-title">4. Lampiran Bukti &amp; Integritas File ({{ $pengaduan->attachments->count() }})</div>
        @if($pengaduan->attachments->isEmpty())
            <p style="color: #475569;">Tidak ada lampiran file.</p>
        @else
            <table class="meta">
                <tr><th style="width: 22%;">Peran Pengunggah</th><th style="width: 28%;">Label &amp; Nama File</th><th>Checksum SHA-256</th></tr>
                @foreach($pengaduan->attachments as $att)
                    <tr>
                        <td>{{ strtoupper($att->uploaded_by_role ?? 'pelapor') }}</td>
                        <td>{{ $att->label }} ({{ $att->original_name }})</td>
                        <td class="mono">{{ $att->file_sha256 ?? '-' }}</td>
                    </tr>
                @endforeach
            </table>
        @endif

        <div class="sec-title">5. Kronologi Audit Trail (Append-Only)</div>
        <table class="meta">
            <tr><th style="width: 19%;">Waktu (WIB)</th><th style="width: 22%;">Aksi / Status</th><th>Keterangan &amp; Jejak Persetujuan</th></tr>
            @forelse($pengaduan->histories as $h)
                <tr>
                    <td class="mono">{{ $h->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }}</td>
                    <td><strong>{{ $h->action_type ?? 'update' }}</strong><br>{{ $h->status_from }} &rarr; {{ $h->status_to }}</td>
                    <td>
                        {{ $h->comment }}
                        @if(is_array($h->metadata) && !empty($h->metadata['raw_input']))
                            <div class="mono" style="margin-top:4px; color:#334155;">
                                Input Asli: "{{ $h->metadata['raw_input'] }}"
                                @if(!empty($h->metadata['confirm_wa_message_id'])) | Konfirmasi WA ID: {{ $h->metadata['confirm_wa_message_id'] }} @endif
                                @if(!empty($h->metadata['outbound_wa_message_id'])) | Terkirim WA ID: {{ $h->metadata['outbound_wa_message_id'] }} @endif
                            </div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="3">Belum ada riwayat perubahan status.</td></tr>
            @endforelse
        </table>

        <div class="sign-grid">
            <div class="sign-col">
                <div>Petugas / Operator Pengaduan</div>
                <div class="sign-space"></div>
                <div><strong>{{ $pengaduan->handler?->nama_lengkap ?? auth()->user()?->nama_lengkap ?? '........................' }}</strong></div>
            </div>
            <div class="sign-col">
                <div>Mengetahui, Pimpinan {{ $profile->full_region_name ?? 'Kecamatan' }}</div>
                <div class="sign-space"></div>
                <div><strong>{{ $profile->leader_name ?? '........................' }}</strong></div>
            </div>
        </div>
    </div>
</body>
</html>

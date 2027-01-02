{{-- Panel Panduan Operator Ringkas (Civic Editorial Crisp — Anti-Slop, Collapsible) --}}
@php
    $gId = $guideId ?? 'socialOperatorGuide';
    $gCtx = ($guideContext ?? 'umkm') === 'berita' ? 'berita' : 'umkm';

    $steps = $gCtx === 'berita'
        ? [
            ['num' => '01', 'title' => 'Tulis 5W+1H', 'desc' => 'Isi judul & isi berita manual atau pakai Asisten AI dari catatan/WA mentah di Tab 1.'],
            ['num' => '02', 'title' => 'Unggah Foto & Klip', 'desc' => 'Di Tab 2, unggah Thumbnail + 2–12 Foto Galeri (+ maks 2 klip HP) lalu simpan Draft.'],
            ['num' => '03', 'title' => 'Rakit Video 9:16', 'desc' => 'Klik Studio Video 9:16, pilih Mode A/B/C, klik Auto-Isi 1-Klik, pilih musik/VO, lalu Render.'],
            ['num' => '04', 'title' => 'Distribusi & Pantau', 'desc' => 'Centang website/medsos di Tab 3, Jadwalkan atau Terbitkan, pantau klik & Tarik Medsos di Tab 4.'],
        ]
        : [
            ['num' => '01', 'title' => 'Buat Draf', 'desc' => 'Klik Auto-Buat Draf (giliran adil) atau pilih UMKM + unggah 1–5 foto di kolom kiri.'],
            ['num' => '02', 'title' => 'Olah Media & Audio', 'desc' => 'Klik Studio Media & Audio pada kartu untuk merakit video 9:16, musik, & suara VO.'],
            ['num' => '03', 'title' => 'Cek Caption & Jadwal', 'desc' => 'Periksa tab FB / IG / TikTok / WA, isi jadwal (atau pintasan 17:00 / 08:00), lalu Simpan.'],
            ['num' => '04', 'title' => 'Tayangkan / Tarik', 'desc' => 'Klik Tayangkan (antrean background). Jika stok habis/ralat, buka menu titik tiga lalu Tarik Promosi.'],
        ];
@endphp

<div class="collapse mb-3" id="{{ $gId }}">
    <div class="border rounded-3 bg-white overflow-hidden" style="border-color:#e2e8f0;border-left:3px solid #0f5c4d;">
        <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom" style="background:#f8fafc;border-color:#e2e8f0;">
            <span class="fw-bold small" style="color:#0f172a;">
                <i class="fas fa-book-open me-2" style="color:#0f5c4d;"></i>Panduan Singkat Operator — Alur Foto, Video 9:16 &amp; Distribusi
            </span>
            <button type="button" class="btn-close btn-sm" data-bs-toggle="collapse" data-bs-target="#{{ $gId }}" aria-label="Tutup panduan"></button>
        </div>

        <div class="p-3">
            <div class="row g-2 mb-3">
                @foreach($steps as $st)
                    <div class="col-md-6 col-xl-3">
                        <div class="h-100 rounded-2 border p-2 px-3" style="background:#f8fafc;border-color:#e2e8f0;">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="badge fw-bold" style="background:#eef6f4;color:#0f5c4d;border:1px solid #cce3dd;font-variant-numeric:tabular-nums;font-size:0.7rem;">{{ $st['num'] }}</span>
                                <span class="fw-bold small" style="color:#0f172a;">{{ $st['title'] }}</span>
                            </div>
                            <div style="font-size:0.74rem;color:#475569;line-height:1.4;">{{ $st['desc'] }}</div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="row g-3 pt-2 border-top small" style="border-color:#e2e8f0;">
                <div class="col-lg-6">
                    <div class="fw-bold mb-1" style="color:#0f172a;font-size:0.76rem;">Kapan Memilih Format Media?</div>
                    <ul class="mb-0 ps-3" style="color:#475569;font-size:0.74rem;line-height:1.5;">
                        <li><strong>Foto / Carousel:</strong> cukup untuk pengumuman cepat (2–12 foto tanpa render).</li>
                        <li><strong>Video Mode A (Montage Beat):</strong> terbaik untuk 4–12 foto kegiatan + klip HP berirama musik.</li>
                        <li><strong>Video Mode B (Narasi + VO) / Mode C (Raw Video):</strong> Mode B untuk penjelasan bersuara + subtitle otomatis; Mode C untuk 1 klip mentah HP berteks <em>safe-zone</em>.</li>
                    </ul>
                </div>
                <div class="col-lg-6">
                    <div class="fw-bold mb-1" style="color:#0f172a;font-size:0.76rem;">Jalan Pintas WhatsApp (Admin Terdaftar)</div>
                    <ul class="mb-0 ps-3" style="color:#475569;font-size:0.74rem;line-height:1.5;">
                        <li><code>BUAT VIDEO</code> / <code>VIDEO BERITA #ID</code> / <code>VIDEO UMKM #ID</code> — kirim Voice Note di langkah VO untuk suara asli.</li>
                        @if($gCtx === 'umkm')
                            <li><code>SETUJU BLAST #ID</code> · <code>REVISI #ID: catatan</code></li>
                        @else
                            <li><code>TARIK BERITA #ID alasan</code> · <code>SELESAI TARIK BERITA #ID</code></li>
                        @endif
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

@extends('layouts.kecamatan')

@section('title', 'Detail Pengaduan WhatsApp')

@section('content')
<div class="container-fluid py-4">
    <!-- Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <a href="{{ route('kecamatan.pelayanan.pengaduan') }}" class="btn btn-link text-blue-600 fw-bold text-decoration-none p-0 mb-2 d-inline-block">
                        <i class="fas fa-arrow-left me-1"></i> Kembali ke Daftar Pengaduan
                    </a>
                    <h1 class="text-slate-900 fw-bold fs-3 mb-1">
                        <i class="fab fa-whatsapp text-success me-2"></i>
                        Detail Pengaduan
                    </h1>
                    {{-- PIN Display - More Prominent --}}
                    <div class="bg-gradient-teal d-inline-flex px-3 py-2 rounded-3 text-white shadow-sm mt-2">
                        <div class="d-flex align-items-center gap-2">
                            <i class="fas fa-key text-white-50"></i>
                            <span class="small text-white-70">PIN:</span>
                            <span class="fw-bold fs-5 font-monospace" style="letter-spacing: 2px;">{{ $pengaduan->tracking_code }}</span>
                        </div>
                    </div>
                </div>
                <div>
                    @php
                        $statusConfig = [
                            'menunggu_verifikasi' => ['bg' => 'bg-amber-100', 'text' => 'text-amber-700', 'icon' => 'fa-clock', 'label' => 'Menunggu Verifikasi'],
                            'diproses' => ['bg' => 'bg-blue-100', 'text' => 'text-blue-700', 'icon' => 'fa-spinner', 'label' => 'Sedang Diproses'],
                            'selesai' => ['bg' => 'bg-emerald-100', 'text' => 'text-emerald-700', 'icon' => 'fa-check', 'label' => 'Selesai'],
                            'ditolak' => ['bg' => 'bg-rose-100', 'text' => 'text-rose-700', 'icon' => 'fa-times', 'label' => 'Ditolak'],
                        ];
                        $cfg = $statusConfig[$pengaduan->status] ?? $statusConfig['menunggu_verifikasi'];

                        $privacyConfig = [
                            'normal' => ['bg' => 'bg-slate-100', 'text' => 'text-slate-600', 'icon' => 'fa-globe', 'label' => 'Publik'],
                            'rahasia' => ['bg' => 'bg-rose-100', 'text' => 'text-rose-700', 'icon' => 'fa-shield-alt', 'label' => 'Rahasia'],
                            'anonim' => ['bg' => 'bg-purple-100', 'text' => 'text-purple-700', 'icon' => 'fa-user-secret', 'label' => 'Anonim'],
                        ];
                        $pCfg = $privacyConfig[$pengaduan->privacy_type] ?? $privacyConfig['normal'];
                    @endphp
                    <div class="d-flex flex-wrap gap-2">
                        @if($pengaduan->urgency === \App\Models\PublicService::URGENCY_DARURAT)
                            <span class="badge bg-danger text-white text-xs px-2 py-1.5 rounded-pill">
                                <i class="fas fa-exclamation-circle me-1"></i> DARURAT
                            </span>
                        @elseif($pengaduan->urgency === \App\Models\PublicService::URGENCY_TINGGI)
                            <span class="badge bg-warning text-dark text-xs px-2 py-1.5 rounded-pill">
                                <i class="fas fa-bolt me-1"></i> PRIORITAS TINGGI
                            </span>
                        @endif
                        @if($pengaduan->is_sensitive)
                            <span class="badge bg-dark text-white text-xs px-2 py-1.5 rounded-pill">
                                <i class="fas fa-lock me-1"></i> RAHASIA PIMPINAN
                            </span>
                        @endif
                        @if($pengaduan->isSlaOverdue())
                            <span class="badge bg-danger text-white text-xs px-2 py-1.5 rounded-pill">
                                <i class="fas fa-hourglass-end me-1"></i> SLA LEWAT
                            </span>
                        @endif
                        <span class="badge {{ $pCfg['bg'] }} {{ $pCfg['text'] }} text-xs px-2 py-1.5 rounded-pill border">
                            <i class="fas {{ $pCfg['icon'] }} me-1"></i>
                            {{ $pCfg['label'] }}
                        </span>
                        <span class="badge {{ $cfg['bg'] }} {{ $cfg['text'] }} text-xs px-2 py-1.5 rounded-pill border">
                            <i class="fas {{ $cfg['icon'] }} me-1"></i>
                            {{ $cfg['label'] }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Left Column - Pengaduan Info -->
        <div class="col-lg-8">
            <!-- Pengirim Card -->
            <form class="card border-0 shadow-sm mb-4" action="{{ route('kecamatan.pelayanan.pengaduan.update-sender', $pengaduan->id) }}" method="POST">
                @csrf
                @method('PUT')
                <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-slate-700">
                        <i class="fas fa-user-edit me-2"></i> Informasi Pengirim (Verifikasi)
                    </h6>
                    <button type="submit" class="btn btn-sm btn-primary">
                        <i class="fas fa-save me-1"></i> Simpan Data Verifikasi
                    </button>
                </div>
                <div class="card-body">
                    @if($pengaduan->privacy_type === 'anonim')
                    <div class="alert alert-purple border-0 bg-purple-50 text-purple-700 rounded-3 py-2 px-3 mb-3 d-flex align-items-center gap-2">
                        <i class="fas fa-user-secret fs-5"></i>
                        <div class="small">
                            <b class="d-block">Laporan Anonim</b>
                            Identitas asli pelapor disembunyikan sesuai permintaan privasi.
                        </div>
                    </div>
                    @elseif($pengaduan->privacy_type === 'rahasia')
                    <div class="alert alert-danger border-0 bg-rose-50 text-rose-700 rounded-3 py-2 px-3 mb-3 d-flex align-items-center gap-2">
                        <i class="fas fa-shield-alt fs-5"></i>
                        <div class="small">
                            <b class="d-block">Laporan Rahasia</b>
                            Identitas pelapor harus dijaga kerahasiaannya dan tidak boleh dipublikasikan.
                        </div>
                    </div>
                    @endif
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="text-[10px] text-slate-700 uppercase tracking-wider fw-black mb-1 d-block">Nama Lengkap</label>
                            <input type="text" name="nama_pemohon" class="form-control form-control-sm" value="{{ $pengaduan->nama ?? '' }}" placeholder="Belum disebutkan">
                        </div>
                        <div class="col-md-6">
                            <label class="text-[10px] text-slate-400 uppercase tracking-wider font-bold mb-1 d-block">No. WhatsApp</label>
                            <input type="text" name="whatsapp" class="form-control form-control-sm" value="{{ $pengaduan->whatsapp ?? '' }}" placeholder="Belum disebutkan">
                            @if($pengaduan->whatsapp)
                            <div class="mt-1">
                                <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $pengaduan->whatsapp) }}" target="_blank" class="text-success text-[11px] text-decoration-none">
                                    <i class="fab fa-whatsapp me-1"></i> Chat WhatsApp
                                </a>
                            </div>
                            @endif
                        </div>
                        <div class="col-md-6">
                            <label class="text-[10px] text-slate-400 uppercase tracking-wider font-bold mb-1 d-block">NIK KTP <span class="text-danger">*</span></label>
                            <input type="text" name="nik" class="form-control form-control-sm" value="{{ $pengaduan->nik ?? '' }}" placeholder="Masukkan 16 digit NIK">
                        </div>
                        <div class="col-md-6">
                            <label class="text-[10px] text-slate-700 uppercase tracking-wider fw-black mb-1 d-block">Desa/Kelurahan</label>
                            <select name="desa_id" class="form-select form-select-sm">
                                <option value="">-- Pilih Desa --</option>
                                @foreach($desas ?? [] as $desa)
                                <option value="{{ $desa->id }}" {{ $pengaduan->desa_id == $desa->id ? 'selected' : '' }}>
                                    {{ $desa->nama_desa }}
                                </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 mt-3 pt-3 border-top">
                            <div class="p-2 bg-slate-50 rounded-3 text-[11px] text-slate-500">
                                <i class="fas fa-info-circle me-1 text-primary"></i> 
                                Pastikan Anda memverifikasi data diri pelapor sebelum memproses lebih lanjut untuk menghindari laporan palsu. Edit dan klik tombol <b>Simpan Data Verifikasi</b> di kanan atas kartu ini bila diperlukan.
                            </div>
                        </div>
                    </div>
                </div>
            </form>

            <!-- Isi Pengaduan Card -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="mb-0 fw-bold text-slate-700">
                        <i class="fas fa-comment-alt me-2"></i> Isi Pengaduan
                    </h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="text-[10px] text-slate-700 uppercase tracking-wider fw-black">Jenis Layanan</label>
                        <p class="text-slate-700 mb-0">
                            <span class="badge bg-slate-100 text-slate-600">
                                {{ $pengaduan->jenis_layanan ?? 'Umum' }}
                            </span>
                        </p>
                    </div>
                    <div class="mb-3">
                        <label class="text-[10px] text-slate-700 uppercase tracking-wider fw-black">Uraian</label>
                        <div class="bg-slate-50 rounded-3 p-3 mt-1">
                            <p class="text-slate-700 mb-0 whitespace-pre-line">{{ $pengaduan->uraian }}</p>
                        </div>
                    </div>
                    @if($pengaduan->intake_hash)
                        <div class="mb-3 p-2 bg-slate-50 border rounded-3 small text-slate-600">
                            <i class="fas fa-fingerprint text-primary me-1"></i>
                            <strong>Jejak Keutuhan Digital (SHA-256):</strong>
                            <code class="ms-1" title="{{ $pengaduan->intake_hash }}">{{ substr($pengaduan->intake_hash, 0, 20) }}...</code>
                        </div>
                    @endif
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="text-[10px] text-slate-700 uppercase tracking-wider fw-black">Waktu Pengaduan</label>
                            <p class="text-slate-700 mb-0">
                                <i class="fas fa-calendar me-1 text-slate-400"></i>
                                {{ $pengaduan->created_at->format('d M Y, H:i') }}
                            </p>
                        </div>
                        <div class="col-md-6">
                            <label class="text-[10px] text-slate-700 uppercase tracking-wider fw-black">Sumber</label>
                            <p class="mb-0">
                                <span class="badge bg-success text-white">
                                    <i class="fab fa-whatsapp me-1"></i> WhatsApp Bot
                                </span>
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Lampiran -->
            @if($pengaduan->attachments && $pengaduan->attachments->count() > 0)
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="mb-0 fw-bold text-slate-700">
                        <i class="fas fa-paperclip me-2"></i> Lampiran
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row g-2">
                        @foreach($pengaduan->attachments as $attachment)
                        <div class="col-md-4">
                            <div class="border rounded-3 p-2 text-center">
                                @if($attachment->is_image)
                                <a href="{{ route('kecamatan.pelayanan.attachment.file', $attachment->id) }}" target="_blank" rel="noopener">
                                    <img src="{{ route('kecamatan.pelayanan.attachment.file', $attachment->id) }}" 
                                         class="img-fluid rounded-2 mb-2" style="max-height: 120px;" alt="{{ $attachment->original_name }}">
                                </a>
                                @else
                                <a href="{{ route('kecamatan.pelayanan.attachment.file', $attachment->id) }}" target="_blank" rel="noopener" class="text-decoration-none">
                                    <i class="fas fa-file-pdf text-3xl text-rose-500 mb-2"></i>
                                </a>
                                @endif
                                <p class="text-[10px] text-slate-500 mb-0">{{ $attachment->original_name }}</p>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>
            @endif
        </div>

        <!-- Right Column - Actions -->
        <div class="col-lg-4">
            <!-- Update Status Card -->
            <div class="card border-0 shadow-sm sticky-top" style="top: 20px;">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="mb-0 fw-bold text-slate-700">
                        <i class="fas fa-edit me-2"></i> Tindak Lanjut
                    </h6>
                </div>
                <div class="card-body">
                    <form action="{{ route('kecamatan.pelayanan.pengaduan.update-status', $pengaduan->id) }}" method="POST">
                        @csrf
                        @method('PUT')

                        <!-- Status -->
                        <div class="mb-3">
                            <label class="form-label text-[10px] text-slate-500 uppercase tracking-wider font-bold">
                                Status
                            </label>
                            <select name="status" class="form-select form-select-sm rounded-3">
                                <option value="{{ \App\Models\PublicService::STATUS_MENUNGGU }}" 
                                    {{ $pengaduan->status == \App\Models\PublicService::STATUS_MENUNGGU ? 'selected' : '' }}>
                                    Menunggu Verifikasi
                                </option>
                                <option value="{{ \App\Models\PublicService::STATUS_DIPROSES }}" 
                                    {{ $pengaduan->status == \App\Models\PublicService::STATUS_DIPROSES ? 'selected' : '' }}>
                                    Sedang Diproses
                                </option>
                                <option value="{{ \App\Models\PublicService::STATUS_SELESAI }}" 
                                    {{ $pengaduan->status == \App\Models\PublicService::STATUS_SELESAI ? 'selected' : '' }}>
                                    Selesai
                                </option>
                                <option value="{{ \App\Models\PublicService::STATUS_DITOLAK }}" 
                                    {{ $pengaduan->status == \App\Models\PublicService::STATUS_DITOLAK ? 'selected' : '' }}>
                                    Ditolak / Tidak Valid
                                </option>
                            </select>
                        </div>

                        <!-- Respon Publik -->
                        <div class="mb-3">
                            <label class="form-label text-[10px] text-slate-500 uppercase tracking-wider font-bold">
                                Respon untuk Warga
                            </label>
                            <textarea name="public_response" class="form-control form-control-sm rounded-3" rows="3"
                                placeholder="Tulis respon yang akan dikirim ke warga via WhatsApp...">{{ old('public_response', $pengaduan->public_response) }}</textarea>
                            <p class="text-[9px] text-slate-400 mt-1 mb-0">
                                <i class="fas fa-info-circle me-1"></i>
                                Respon ini akan dikirim ke WhatsApp pengirim
                            </p>
                        </div>

                        <!-- Catatan Internal -->
                        <div class="mb-3">
                            <label class="form-label text-[10px] text-slate-500 uppercase tracking-wider font-bold">
                                Catatan Internal
                            </label>
                            <textarea name="internal_notes" class="form-control form-control-sm rounded-3" rows="2"
                                placeholder="Catatan internal (tidak terlihat warga)...">{{ old('internal_notes', $pengaduan->internal_notes) }}</textarea>
                        </div>

                        <!-- WhatsApp Notification -->
                        <div class="mb-3">
                            <div class="form-check">
                                <input type="checkbox" name="send_whatsapp" value="1" id="sendWhatsapp" 
                                    class="form-check-input" {{ $pengaduan->whatsapp ? 'checked' : '' }}>
                                <label for="sendWhatsapp" class="form-check-label text-[11px] text-slate-600">
                                    <i class="fab fa-whatsapp text-success me-1"></i>
                                    Kirim notifikasi ke WhatsApp pengirim
                                </label>
                            </div>
                        </div>

                        <!-- Handler Info -->
                        @if($pengaduan->handler)
                        <div class="bg-slate-50 rounded-3 p-2 mb-3">
                            <p class="text-[10px] text-slate-600 mb-1 fw-bold">Ditangani oleh:</p>
                            <p class="text-[11px] text-slate-700 mb-0">
                                {{ $pengaduan->handler->nama_lengkap }}
                                <span class="text-slate-400">· {{ $pengaduan->handled_at?->format('d M Y H:i') }}</span>
                            </p>
                        </div>
                        @endif

                        <button type="submit" class="btn btn-primary w-100 rounded-3 py-2">
                            <i class="fas fa-save me-1"></i> Simpan Perubahan
                        </button>
                    </form>
                </div>
            </div>

            <!-- Disposisi Mitra Wilayah (1 Klik via WA) -->
            <div class="card border-0 shadow-sm mt-4">
                <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-slate-700">
                        <i class="fas fa-share-square me-2 text-primary"></i> Disposisi Mitra Wilayah
                    </h6>
                    <a href="{{ route('kecamatan.pelayanan.pengaduan.partners.index') }}" class="small text-decoration-none fw-semibold">Kelola Mitra</a>
                </div>
                <div class="card-body">
                    @if($pengaduan->is_sensitive)
                        <div class="alert alert-dark border-0 small mb-0">
                            <i class="fas fa-lock me-1"></i>
                            <strong>Aduan Rahasia Pimpinan:</strong> Disposisi ke mitra eksternal dinonaktifkan secara otomatis demi perlindungan pelapor dan pencegahan konflik kepentingan.
                        </div>
                    @else
                        @if($activePartners->isEmpty())
                            <p class="small text-slate-500 mb-2">Belum ada kontak mitra terdaftar.</p>
                            <a href="{{ route('kecamatan.pelayanan.pengaduan.partners.index') }}" class="btn btn-sm btn-outline-primary w-100">
                                + Daftarkan Kades / Polsek / Puskesmas / Mitra
                            </a>
                        @else
                            <form action="{{ route('kecamatan.pelayanan.pengaduan.disposisi', $pengaduan->id) }}" method="POST">
                                @csrf
                                @if($suggestedPartners->isNotEmpty())
                                    <div class="mb-2">
                                        <span class="text-[10px] text-slate-500 uppercase fw-bold d-block mb-1">Saran Mitra Relevan:</span>
                                        <div class="d-flex flex-wrap gap-1">
                                            @foreach($suggestedPartners as $sp)
                                                <span class="badge bg-emerald-100 text-emerald-700 border">{{ $sp->name }} ({{ $sp->role_label }})</span>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                                <div class="mb-2">
                                    <label class="form-label text-[10px] text-slate-500 uppercase fw-bold mb-1">Pilih Mitra Tujuan (bisa >1)</label>
                                    <select name="partner_ids[]" class="form-select form-select-sm" multiple size="5" required>
                                        @foreach($activePartners as $ap)
                                            <option value="{{ $ap->id }}" @selected($suggestedPartners->contains('id', $ap->id))>
                                                [{{ $ap->role_label }}] {{ $ap->name }}{{ $ap->desa ? ' - Desa '.$ap->desa->nama_desa : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label text-[10px] text-slate-500 uppercase fw-bold mb-1">Arahan / Catatan Kecamatan</label>
                                    <textarea name="instruction_note" rows="2" class="form-control form-control-sm" placeholder="Contoh: Mohon dicek ke lokasi & laporkan perkembangan via Reply WA."></textarea>
                                </div>
                                <button type="submit" class="btn btn-dark btn-sm w-100 fw-semibold">
                                    <i class="fab fa-whatsapp me-1"></i> Kirim Disposisi via WA
                                </button>
                            </form>
                        @endif

                        @if($pengaduan->dispositions->isNotEmpty())
                            <div class="mt-3 pt-3 border-top">
                                <div class="text-[10px] text-slate-500 uppercase fw-bold mb-2">Riwayat Disposisi ({{ $pengaduan->dispositions->count() }})</div>
                                @foreach($pengaduan->dispositions as $disp)
                                    <div class="p-2 bg-slate-50 border rounded-3 mb-2 small">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <strong>{{ $disp->partner?->name ?? 'Mitra' }}</strong>
                                            <span class="badge bg-slate-200 text-slate-800">{{ $disp->status_label }}</span>
                                        </div>
                                        <div class="text-slate-500" style="font-size: 11px;">
                                            Kode: <code>DISP-{{ $disp->dispatch_code }}</code> · {{ $disp->dispatched_at?->timezone('Asia/Jakarta')->format('d/m H:i') }} WIB
                                        </div>
                                        @if($disp->partner_response)
                                            <div class="mt-1 p-2 bg-white border rounded-2 text-slate-700">
                                                <strong>Balasan Mitra:</strong> {{ $disp->partner_response }}
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @endif
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="card border-0 shadow-sm mt-4">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="mb-0 fw-bold text-slate-700">
                        <i class="fas fa-bolt me-2"></i> Aksi Cepat &amp; Berita Acara
                    </h6>
                </div>
                <div class="card-body">
                    <a href="{{ route('kecamatan.pelayanan.pengaduan.berita-acara', $pengaduan->id) }}"
                       target="_blank" class="btn btn-dark btn-sm w-100 rounded-3 mb-2 fw-semibold">
                        <i class="fas fa-file-pdf me-1"></i> Cetak Berita Acara Jejak Digital (PDF)
                    </a>
                    @if($pengaduan->whatsapp)
                    <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $pengaduan->whatsapp) }}" 
                       target="_blank" class="btn btn-outline-success btn-sm w-100 rounded-3 mb-2">
                        <i class="fab fa-whatsapp me-1"></i> Hubungi via WhatsApp
                    </a>
                    @endif
                    <a href="{{ route('receipt.preview', $pengaduan->uuid) }}" 
                       class="btn btn-outline-slate btn-sm w-100 rounded-3">
                        <i class="fas fa-receipt me-1"></i> Lihat Struk
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
@extends('layouts.kecamatan')

@php
    $pageTitle = 'Inbox ';
    $pageDesc = '';
    $accentColor = 'slate';
    
    if ($category === 'ekonomi') {
        $pageTitle .= 'Usaha & Jasa';
        $pageDesc = 'Verifikasi pendaftaran UMKM dan Jasa baru dari warga.';
        $accentColor = 'teal';
    } elseif ($category === 'umkm') {
        $pageTitle .= 'UMKM';
        $pageDesc = 'Verifikasi pendaftaran UMKM baru dari warga.';
        $accentColor = 'blue';
    } elseif ($category === 'loker') {
        $pageTitle .= 'Loker';
        $pageDesc = 'Verifikasi informasi lowongan kerja baru dari warga.';
        $accentColor = 'emerald';
    } else {
        $pageTitle .= 'Pelayanan Berkas';
        $pageDesc = 'Daftar permohonan layanan administrasi dan berkas dari masyarakat.';
        $accentColor = 'rose';
    }
@endphp

@section('title', $pageTitle)

@section('content')
    <div class="container-fluid px-4 py-4">
        <div class="d-flex justify-content-between align-items-center mb-4 pb-2">
            <div>
                <h1 class="text-slate-900 fw-bold fs-3 mb-1">{{ $pageTitle }}</h1>
                <p class="text-slate-400 small mb-0">{{ $pageDesc }}</p>
            </div>
            <div class="d-flex gap-2">
                @if(app()->environment('local') && auth()->user()?->isSuperAdmin())
                    <form action="{{ route('kecamatan.pelayanan.clear-all') }}" method="POST" onsubmit="return confirm('PERHATIAN: Anda akan menghapus SELURUH data pelayanan di kategori ini. Tindakan ini tidak dapat dibatalkan. Lanjutkan?')">
                        @csrf
                        <input type="hidden" name="category" value="pelayanan">
                        <button type="submit" class="btn btn-outline-danger rounded-3 px-3 small fw-bold shadow-sm">
                            <i class="fas fa-trash-alt me-2"></i> Bersihkan (Local Only)
                        </button>
                    </form>
                @endif
                @if($category == 'umkm' || $category == 'ekonomi')
                    <a href="{{ route('economy.create') }}" class="btn btn-brand-600 rounded-3 px-3 small fw-bold text-white shadow-sm hover-up">
                        <i class="fas fa-plus me-2"></i> Bantu Daftar Ekonomi
                    </a>
                @elseif($category == 'pelayanan')
                    <button type="button" class="btn btn-primary rounded-3 px-3 small fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#walkInLoketModal">
                        <i class="fas fa-user-check me-2"></i> Catat Loket Tatap Muka
                    </button>
                @endif
            </div>
        </div>

        @if(!empty($inboxStats))
            <div class="row g-3 mb-4">
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm rounded-3 h-100">
                        <div class="card-body py-3 px-3 d-flex align-items-center justify-content-between">
                            <div>
                                <div class="text-muted small">Menunggu</div>
                                <h4 class="fw-bold mb-0 text-warning">{{ $inboxStats['menunggu'] ?? 0 }}</h4>
                            </div>
                            <i class="fas fa-clock text-warning fa-lg opacity-50"></i>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm rounded-3 h-100">
                        <div class="card-body py-3 px-3 d-flex align-items-center justify-content-between">
                            <div>
                                <div class="text-muted small">Diproses</div>
                                <h4 class="fw-bold mb-0 text-primary">{{ $inboxStats['diproses'] ?? 0 }}</h4>
                            </div>
                            <i class="fas fa-spinner text-primary fa-lg opacity-50"></i>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm rounded-3 h-100">
                        <div class="card-body py-3 px-3 d-flex align-items-center justify-content-between">
                            <div>
                                <div class="text-muted small">Menunggu Desa</div>
                                <h4 class="fw-bold mb-0 text-info">{{ $inboxStats['menunggu_desa'] ?? 0 }}</h4>
                            </div>
                            <i class="fas fa-house-user text-info fa-lg opacity-50"></i>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm rounded-3 h-100">
                        <div class="card-body py-3 px-3 d-flex align-items-center justify-content-between">
                            <div>
                                <div class="text-muted small">Selesai</div>
                                <h4 class="fw-bold mb-0 text-success">{{ $inboxStats['selesai'] ?? 0 }}</h4>
                            </div>
                            <i class="fas fa-check-circle text-success fa-lg opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <div class="card border-0 shadow-sm rounded-4 overflow-hidden border border-slate-100 mb-4 bg-white p-3">
            <form action="{{ route('kecamatan.pelayanan.inbox') }}" method="GET" class="row g-2 align-items-center m-0">
                <input type="hidden" name="category" value="{{ $category }}">
                <div class="col-md-3">
                    <div class="input-group">
                        <span class="input-group-text bg-slate-50 border-slate-200 text-slate-400"><i class="fas fa-search"></i></span>
                        <input type="text" name="search" class="form-control border-slate-200 bg-slate-50 text-sm" placeholder="Cari Nama, Kode, WA, NIK..." value="{{ request('search') }}">
                    </div>
                </div>
                <div class="col-md-3">
                    <select name="status" class="form-select border-slate-200 bg-slate-50 text-sm">
                        <option value="">Semua Status</option>
                        <option value="{{ \App\Models\PublicService::STATUS_MENUNGGU }}" {{ request('status') === \App\Models\PublicService::STATUS_MENUNGGU ? 'selected' : '' }}>Menunggu Verifikasi</option>
                        <option value="{{ \App\Models\PublicService::STATUS_MENUNGGU_KELENGKAPAN }}" {{ request('status') === \App\Models\PublicService::STATUS_MENUNGGU_KELENGKAPAN ? 'selected' : '' }}>Menunggu Kelengkapan Berkas</option>
                        <option value="{{ \App\Models\PublicService::STATUS_DIPROSES }}" {{ request('status') === \App\Models\PublicService::STATUS_DIPROSES ? 'selected' : '' }}>Sedang Diproses</option>
                        <option value="{{ \App\Models\PublicService::STATUS_SELESAI }}" {{ request('status') === \App\Models\PublicService::STATUS_SELESAI ? 'selected' : '' }}>Selesai</option>
                        <option value="{{ \App\Models\PublicService::STATUS_DITOLAK }}" {{ request('status') === \App\Models\PublicService::STATUS_DITOLAK ? 'selected' : '' }}>Ditolak / Tidak Valid</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <select name="desa_confirmation_status" class="form-select border-slate-200 bg-slate-50 text-sm">
                        <option value="">Semua Konfirmasi Desa</option>
                        <option value="menunggu" {{ request('desa_confirmation_status') === 'menunggu' ? 'selected' : '' }}>Menunggu Desa</option>
                        <option value="terkonfirmasi" {{ request('desa_confirmation_status') === 'terkonfirmasi' ? 'selected' : '' }}>Terkonfirmasi OLD</option>
                        <option value="ditolak" {{ request('desa_confirmation_status') === 'ditolak' ? 'selected' : '' }}>Ditolak OLD</option>
                        <option value="dibatalkan_warga" {{ request('desa_confirmation_status') === 'dibatalkan_warga' ? 'selected' : '' }}>Dibatalkan Warga</option>
                        <option value="kedaluwarsa_sla" {{ request('desa_confirmation_status') === 'kedaluwarsa_sla' ? 'selected' : '' }}>SLA Lewat</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2 align-items-center">
                    <button type="submit" class="btn btn-primary flex-grow-1 rounded-3 text-sm fw-bold justify-content-center" style="min-height: 38px; width: auto !important;">Terapkan</button>
                    @if(request('search') || request('status') || request('desa_confirmation_status'))
                        <a href="{{ route('kecamatan.pelayanan.inbox', ['category' => $category]) }}" class="btn btn-light rounded-3 text-sm px-3 border border-slate-200 flex-shrink-0" style="min-height: 38px;" title="Hapus Filter"><i class="fas fa-times text-slate-400"></i></a>
                    @endif
                </div>
            </form>
        </div>

        <div class="card border-0 shadow-sm rounded-4 overflow-hidden border border-slate-100">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <form id="bulk-delete-form" action="{{ route('kecamatan.pelayanan.bulk-destroy') }}" method="POST">
                        @csrf
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bg-slate-50/50 border-bottom border-slate-100">
                                <tr>
                                    <th class="ps-4 py-3" style="width: 40px;">
                                        <input type="checkbox" class="form-check-input" id="check-all">
                                    </th>
                                    <th class="py-3 text-slate-400 text-[11px] fw-bold uppercase tracking-wider">Tanggal</th>
                                <th class="py-3 text-slate-400 text-[11px] fw-bold uppercase tracking-wider">Informasi / Judul</th>
                                <th class="py-3 text-slate-400 text-[11px] fw-bold uppercase tracking-wider">Sumber</th>
                                <th class="py-3 text-slate-400 text-[11px] fw-bold uppercase tracking-wider">Wilayah</th>
                                <th class="py-3 text-slate-400 text-[11px] fw-bold uppercase tracking-wider">Kontak (WA)</th>
                                <th class="py-3 text-slate-400 text-[11px] fw-bold uppercase tracking-wider">Status</th>
                                <th class="pe-4 py-3 text-end text-slate-400 text-[11px] fw-bold uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($complaints as $item)
                                <tr class="transition-all hover:bg-slate-50/50">
                                    <td class="ps-4 py-3">
                                        <input type="checkbox" name="ids[]" value="{{ $item->id }}" class="form-check-input check-item">
                                    </td>
                                    <td class="py-3">
                                        <div class="fw-semibold text-slate-700 small">{{ $item->created_at->format('d/m/y') }}</div>
                                        <div class="text-[10px] text-slate-400 text-nowrap">{{ $item->created_at->format('H:i') }} WIB</div>
                                    </td>
                                     <td class="py-3" style="max-width: 300px;">
                                        <div class="fw-bold text-slate-800 small truncate">
                                            @if($category == 'umkm' || $category == 'loker')
                                                {{ Str::limit($item->uraian, 60) }}
                                            @else
                                                {{ $item->nama_pemohon ?? 'Pemohon / Warga' }}
                                                @if(str_contains($item->uraian, '[ANONIM]'))
                                                    <i class="fas fa-user-secret text-slate-400 ms-1" title="Pelapor meminta anonimitas"></i>
                                                @endif
                                                @if(str_contains($item->uraian, '[RAHASIA]'))
                                                    <span class="badge bg-rose-100 text-rose-600 border border-rose-200 text-[8px] ms-1 px-1 py-0"><i class="fas fa-lock me-1"></i>RAHASIA</span>
                                                @endif
                                                @if($item->recent_similar_service)
                                                    <span class="badge bg-rose-500 text-white text-[8px] ms-1 px-1 py-0" title="Terdeteksi Perubahan Berulang"><i class="fas fa-exclamation-triangle"></i></span>
                                                @endif
                                            @endif
                                        </div>
                                        <div class="text-[10px] text-slate-400 d-flex align-items-center gap-1 flex-wrap">
                                            @if($category == 'pelayanan')
                                                {{ Str::limit($item->uraian, 40) }}
                                            @elseif($category == 'ekonomi' || $category == 'umkm')
                                                @if($item->category == 'umkm')
                                                    <span class="badge bg-blue-50 text-blue-600 border border-blue-100 text-[8px] px-1 py-0">UMKM</span>
                                                @else
                                                    <span class="badge bg-teal-50 text-teal-600 border border-teal-100 text-[8px] px-1 py-0">JASA</span>
                                                @endif
                                                Pendaftaran Terpadu
                                            @else
                                                <span class="badge bg-emerald-50 text-emerald-600 border border-emerald-100 text-[8px] px-1 py-0">LOKER</span>
                                                Info Kerja Warga
                                            @endif
                                            @if($item->attachments_count > 0)
                                                <span class="badge bg-slate-100 text-slate-500 border border-slate-200 text-[8px] px-1 py-0"><i class="fas fa-paperclip me-1"></i>{{ $item->attachments_count }}</span>
                                            @endif
                                            @if($item->latestDocumentScreening)
                                                @php
                                                    $sc = $item->latestDocumentScreening;
                                                    $scStyle = match($sc->tingkat_kecurigaan) {
                                                        'TINGGI' => 'background:#fef2f2;color:#991b1b;border:1px solid #fecaca;',
                                                        'SEDANG' => 'background:#fff7ed;color:#9a3412;border:1px solid #fed7aa;',
                                                        default => 'background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;',
                                                    };
                                                @endphp
                                                <span style="{{ $scStyle }} font-size: 9px; font-weight: 700; padding: 1px 5px; border-radius: 4px; font-variant-numeric: tabular-nums;" title="Hasil pemeriksaan awal dokumen AI">
                                                    AI: {{ $sc->tingkat_kecurigaan }} {{ $sc->skor }}
                                                </span>
                                            @endif
                                            @if($item->desa_confirmation_status && $item->desa_confirmation_status !== 'tidak_perlu')
                                                @php $oldBadge = $item->desa_confirmation_badge; @endphp
                                                <span style="background:{{ $oldBadge['bg'] }};color:{{ $oldBadge['color'] }};font-size:9px;font-weight:700;padding:1px 6px;border-radius:4px;" title="{{ $oldBadge['label'] }}">
                                                    <i class="fas {{ $oldBadge['icon'] }} me-1"></i>{{ $oldBadge['short'] }}
                                                </span>
                                            @endif
                                            @if($item->source === 'operator_layanan_desa')
                                                <span style="background:#e0f2fe;color:#075985;font-size:9px;font-weight:700;padding:1px 6px;border-radius:4px;">Diajukan OLD</span>
                                            @endif
                                            @if($item->risk_flag)
                                                <span style="background:#fee2e2;color:#991b1b;font-size:9px;font-weight:700;padding:1px 6px;border-radius:4px;" title="Terdeteksi >3 NIK berbeda dari nomor WA yang sama dalam 24 jam">RISIKO TINGGI</span>
                                            @endif
                                        </div>
                                     </td>
                                    <td class="py-3">
                                        @php 
                                            $sourceInfo = match($item->source) {
                                                'whatsapp' => ['icon' => 'fab fa-whatsapp', 'label' => 'WhatsApp', 'class' => 'bg-success-subtle text-success border-success-subtle'],
                                                'operator_layanan_desa' => ['icon' => 'fas fa-user-check', 'label' => 'Operator Desa', 'class' => 'bg-info-subtle text-info border-info-subtle'],
                                                'chatbox' => ['icon' => 'fas fa-comment-dots', 'label' => 'Chatbox', 'class' => 'bg-primary-subtle text-primary border-primary-subtle'],
                                                default => ['icon' => 'fas fa-globe', 'label' => 'Portal Web', 'class' => 'bg-light text-dark border'],
                                            };
                                        @endphp
                                        <span class="badge rounded-pill border fw-semibold {{ $sourceInfo['class'] }}" style="font-size: 11px;">
                                            <i class="{{ $sourceInfo['icon'] }} me-1"></i> {{ $sourceInfo['label'] }}
                                        </span>
                                    </td>
                                    <td class="py-3">
                                        <span class="text-slate-600 small">{{ $item->desa ? $item->desa->nama_desa : ($item->nama_desa_manual ?? 'Umum') }}</span>
                                    </td>
                                    <td class="py-3">
                                        @php $waNum = preg_replace('/[^0-9]/', '', $item->whatsapp); @endphp
                                        <a href="https://wa.me/{{ str_starts_with($waNum, '0') ? '62'.substr($waNum, 1) : $waNum }}" target="_blank"
                                            class="text-emerald-600 small fw-medium text-decoration-none hover:underline">
                                            <i class="fab fa-whatsapp me-1"></i> {{ $item->whatsapp }}
                                        </a>
                                    </td>
                                    <td class="py-3">
                                        <span class="text-{{ $item->status_color }}-500 text-[10px] fw-bold border border-{{ $item->status_color }}-100 px-2 py-1 rounded uppercase">
                                            @if($item->status == \App\Models\PublicService::STATUS_MENUNGGU)
                                                <i class="fas fa-clock me-1"></i> ANTRIAN
                                            @elseif($item->status == \App\Models\PublicService::STATUS_SELESAI)
                                                <i class="fas fa-check-double me-1"></i> {{ $item->status_label }}
                                            @else
                                                {{ $item->status_label }}
                                            @endif
                                        </span>
                                    </td>
                                    <td class="pe-4 py-3 text-end">
                                        <div class="d-flex justify-content-end gap-1">
                                            <a href="{{ route('kecamatan.pelayanan.show', $item->id) }}"
                                                class="btn btn-sm btn-white border border-slate-200 rounded-3 px-2 fw-bold text-slate-600">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            @if(auth()->user()?->isSuperAdmin())
                                                <button type="button" class="btn btn-sm btn-outline-danger border-slate-200 rounded-3 px-2" 
                                                    onclick="deleteItem({{ $item->id }})" title="Hapus">
                                                    <i class="fas fa-trash-alt text-[10px]"></i>
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center py-5">
                                        <div class="py-4 text-slate-300">
                                            <i class="fas fa-inbox fa-2x mb-2"></i>
                                            <p class="small mb-0">Belum ada item masuk di kategori ini.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        </table>
                    </form>
                </div>

                <!-- Floating Bulk Actions -->
                <div id="bulk-actions" class="position-fixed bottom-0 start-50 translate-middle-x mb-4 d-none" style="z-index: 1050;">
                    <div class="bg-slate-900 text-white px-4 py-3 rounded-pill shadow-lg d-flex align-items-center gap-3">
                        <span class="small fw-bold"><span id="selected-count">0</span> Data Terpilih</span>
                        <div class="vr bg-slate-700"></div>
                        <button type="button" class="btn btn-danger btn-sm rounded-pill px-3 fw-bold" onclick="submitBulkDelete()">
                            <i class="fas fa-trash-alt me-2"></i> Hapus Terpilih
                        </button>
                    </div>
                </div>

                <form id="delete-form" method="POST" style="display: none;">
                    @csrf
                    @method('DELETE')
                </form>
            </div>
            @if($complaints->hasPages())
                <div class="card-footer bg-white border-top border-slate-100 py-3 px-4">
                    {{ $complaints->links() }}
                </div>
            @endif
        </div>
    </div>

    @if($category === 'pelayanan')
        <div class="modal fade" id="walkInLoketModal" tabindex="-1" aria-labelledby="walkInLoketLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                    <div class="modal-header border-0 bg-slate-50 px-4 py-3">
                        <div>
                            <h5 class="modal-title fw-bold mb-0" id="walkInLoketLabel">Catat Loket Tatap Muka (Walk-In)</h5>
                            <small class="text-slate-500">Otomatis melewati konfirmasi desa &amp; masuk buku tamu.</small>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <form action="{{ route('kecamatan.pelayanan.loket-store') }}" method="POST">
                        @csrf
                        <div class="modal-body px-4 py-4">
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-slate-700">Jenis Layanan <span class="text-danger">*</span></label>
                                <select name="master_layanan_id" class="form-select rounded-3 bg-slate-50 border-slate-200" required>
                                    <option value="">-- Pilih Layanan --</option>
                                    @foreach(($masterLayanans ?? collect()) as $ml)
                                        <option value="{{ $ml->id }}" data-requires-camat="{{ $ml->requires_camat_sign ? '1' : '0' }}">
                                            {{ $ml->nama_layanan }}{{ $ml->requires_camat_sign ? ' (TTD Camat)' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-slate-700">Nama Pemohon <span class="text-danger">*</span></label>
                                <input type="text" name="nama_pemohon" class="form-control rounded-3 bg-slate-50 border-slate-200" placeholder="Sesuai KTP / berkas fisik" required>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-slate-700">Desa Asal</label>
                                    <select name="desa_id" class="form-select rounded-3 bg-slate-50 border-slate-200">
                                        <option value="">-- Pilih Desa --</option>
                                        @foreach(($desas ?? collect()) as $d)
                                            <option value="{{ $d->id }}">{{ $d->nama_desa }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-slate-700">No. WA Pemohon (Opsional)</label>
                                    <input type="text" name="whatsapp" class="form-control rounded-3 bg-slate-50 border-slate-200" placeholder="08xxxxxxxxxx">
                                </div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-bold text-slate-700">Catatan Verifikasi (Opsional)</label>
                                <textarea name="catatan" rows="2" class="form-control rounded-3 bg-slate-50 border-slate-200" placeholder="Mis. berkas pengantar desa lengkap, draf rekom siap TTD Camat"></textarea>
                            </div>
                        </div>
                        <div class="modal-footer border-0 bg-slate-50 px-4 py-3 d-flex flex-wrap gap-2 justify-content-between">
                            <button type="submit" name="mode" value="acc_camat" class="btn btn-outline-primary rounded-3 px-3 fw-bold">
                                <i class="fab fa-whatsapp me-1"></i> Ajukan ACC Camat
                            </button>
                            <button type="submit" name="mode" value="selesai" class="btn btn-success rounded-3 px-4 fw-bold">
                                <i class="fas fa-check me-1"></i> Simpan &amp; Selesai (TTD di Tempat)
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
@endsection
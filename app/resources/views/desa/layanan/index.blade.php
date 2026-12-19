@extends('layouts.desa')

@section('title', 'Antrean Konfirmasi Operator Layanan Desa')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h1 class="fw-bold fs-3 text-slate-900 mb-1">Konfirmasi Layanan Desa</h1>
            <p class="text-slate-500 small mb-0">Verifikasi warga &amp; keaslian surat pengantar desa sebelum diproses Kecamatan.</p>
        </div>
        <a href="{{ route('desa.layanan-bantuan.create') }}" class="btn text-white btn-sm rounded-3 px-3 fw-semibold" style="background:#0f5c4d;">
            <i class="fas fa-plus me-1"></i> Ajukan Jalur Bantuan Warga
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success border-0 rounded-3 small shadow-sm mb-3">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger border-0 rounded-3 small shadow-sm mb-3">{{ session('error') }}</div>
    @endif

    <form method="GET" action="{{ route('desa.layanan.index') }}" class="row g-2 mb-3">
        <div class="col-md-4">
            <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="Cari Kode, Nama, NIK...">
        </div>
        <div class="col-md-3">
            <select name="desa_confirmation_status" class="form-select">
                <option value="">Semua Status</option>
                <option value="menunggu" {{ $statusFilter === 'menunggu' ? 'selected' : '' }}>Menunggu Konfirmasi</option>
                <option value="terkonfirmasi" {{ $statusFilter === 'terkonfirmasi' ? 'selected' : '' }}>Terkonfirmasi</option>
                <option value="ditolak" {{ $statusFilter === 'ditolak' ? 'selected' : '' }}>Ditolak</option>
                <option value="dibatalkan_warga" {{ $statusFilter === 'dibatalkan_warga' ? 'selected' : '' }}>Dibatalkan Warga</option>
                <option value="kedaluwarsa_sla" {{ $statusFilter === 'kedaluwarsa_sla' ? 'selected' : '' }}>SLA Lewat</option>
            </select>
        </div>
        @if($isAdmin)
            <div class="col-md-3">
                <select name="desa_id" class="form-select">
                    <option value="">Semua Desa</option>
                    @foreach($desaList as $d)
                        <option value="{{ $d->id }}" {{ request('desa_id') == $d->id ? 'selected' : '' }}>{{ $d->nama_desa }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="col-md-2">
            <button type="submit" class="btn btn-primary w-100 fw-semibold">Filter</button>
        </div>
    </form>

    <div class="card border shadow-sm rounded-4" style="border-color:#e2e8f0;">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead style="background:#f8fafc;">
                    <tr class="text-slate-600">
                        <th class="ps-4">Kode &amp; Tanggal</th>
                        <th>Pemohon &amp; Layanan</th>
                        <th>Lampiran</th>
                        <th>Status Konfirmasi</th>
                        <th class="text-end pe-4">Keputusan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        @php $badge = $item->desa_confirmation_badge; @endphp
                        <tr>
                            <td class="ps-4">
                                <code class="fw-bold text-slate-800">{{ $item->tracking_code }}</code>
                                <div class="text-slate-500">{{ $item->created_at->timezone('Asia/Jakarta')->format('d/m/y H:i') }}</div>
                            </td>
                            <td>
                                <div class="fw-bold text-slate-800">{{ $item->nama_pemohon }}</div>
                                <div class="text-slate-500">{{ $item->jenis_layanan }} · Desa {{ $item->desa?->nama_desa ?? '-' }}</div>
                                @if($item->source === 'operator_layanan_desa')
                                    <span class="badge mt-1" style="background:#e0f2fe;color:#075985;">Diajukan OLD</span>
                                @endif
                            </td>
                            <td>
                                @forelse($item->attachments as $att)
                                    <a href="{{ route('desa.layanan.attachment', [$item->id, $att->id]) }}" target="_blank" class="d-inline-block me-2 text-decoration-none">
                                        <i class="fas fa-paperclip me-1"></i>{{ Str::limit($att->label ?: 'Berkas', 18) }}
                                    </a>
                                @empty
                                    <span class="text-slate-400">Tidak ada</span>
                                @endforelse
                            </td>
                            <td>
                                <span class="badge" style="background:{{ $badge['bg'] }};color:{{ $badge['color'] }};">
                                    <i class="fas {{ $badge['icon'] }} me-1"></i>{{ $badge['short'] }}
                                </span>
                            </td>
                            <td class="text-end pe-4">
                                @if($item->desa_confirmation_status === 'menunggu')
                                    <div class="d-inline-flex gap-1 align-items-center">
                                        <form action="{{ route('desa.layanan.confirm', $item->id) }}" method="POST">
                                            @csrf
                                            <input type="hidden" name="decision" value="valid">
                                            <button type="submit" class="btn btn-success btn-sm rounded-3">VALID</button>
                                        </form>
                                        <button type="button" class="btn btn-outline-danger btn-sm rounded-3" data-bs-toggle="collapse" data-bs-target="#tolak-{{ $item->id }}">TOLAK</button>
                                    </div>
                                    <div class="collapse mt-2" id="tolak-{{ $item->id }}">
                                        <form action="{{ route('desa.layanan.confirm', $item->id) }}" method="POST" class="d-flex gap-1 justify-content-end">
                                            @csrf
                                            <input type="hidden" name="decision" value="tolak">
                                            <input type="text" name="reason" minlength="5" class="form-control form-control-sm" style="max-width:210px;" placeholder="Alasan penolakan (min 5 huruf)" required>
                                            <button type="submit" class="btn btn-danger btn-sm">Kirim</button>
                                        </form>
                                    </div>
                                @else
                                    <span class="text-slate-400">Final</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center py-4 text-slate-500">Tidak ada berkas yang memerlukan konfirmasi desa saat ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($items->hasPages())
            <div class="card-footer bg-white">{{ $items->links() }}</div>
        @endif
    </div>

    {{-- Antrean Verifikasi Jasa Warga (Desa) --}}
    <div class="card border shadow-sm rounded-4 mt-4" style="border-color:#e2e8f0;">
        <div class="card-header bg-white border-bottom py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="fw-bold text-slate-900 mb-0"><i class="fas fa-tools me-2" style="color:#0f5c4d;"></i>Verifikasi Pendaftaran Jasa Warga</h6>
                <div class="text-slate-500 small">Pastikan pendaftar benar-benar warga setempat yang dikenal sebelum tampil dengan tanda <strong>Terverifikasi</strong> di WhatsApp &amp; Website.</div>
            </div>
            <span class="badge bg-light text-slate-700 border">{{ ($pendingJasa ?? collect())->count() }} menunggu</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead style="background:#f8fafc;">
                    <tr class="text-slate-600">
                        <th class="ps-4">Nama &amp; Keahlian</th>
                        <th>Desa / Tarif</th>
                        <th>Kontak WA</th>
                        <th>Foto</th>
                        <th class="text-end pe-4">Keputusan Desa</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse(($pendingJasa ?? collect()) as $jasa)
                        <tr>
                            <td class="ps-4">
                                <div class="fw-bold text-slate-800">{{ $jasa->display_name }}</div>
                                <div class="text-slate-600">{{ $jasa->job_title }} <span class="badge bg-light text-slate-600 border ms-1">{{ $jasa->job_category }}</span></div>
                                @if($jasa->short_description)
                                    <div class="text-slate-500" style="font-size:0.75rem;">{{ Str::limit($jasa->short_description, 80) }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="fw-semibold text-slate-700">Desa {{ trim((string) preg_replace('/^desa\s+/iu', '', (string) $jasa->service_area)) ?: '-' }}</div>
                                <div class="text-slate-500">
                                    {{ (!empty($jasa->price) && (float) $jasa->price > 0) ? 'Mulai Rp '.number_format((float) $jasa->price, 0, ',', '.') : 'Nego' }}
                                </div>
                            </td>
                            <td>
                                <a href="{{ $jasa->whatsapp_link }}" target="_blank" rel="noopener" class="text-decoration-none text-success fw-semibold">
                                    <i class="fab fa-whatsapp me-1"></i>{{ $jasa->contact_phone }}
                                </a>
                            </td>
                            <td>
                                @if($jasa->image_path)
                                    <a href="{{ asset('storage/'.$jasa->image_path) }}" target="_blank" class="text-decoration-none">
                                        <i class="fas fa-image me-1"></i>Lihat Foto
                                    </a>
                                @else
                                    <span class="text-slate-400">Tanpa foto</span>
                                @endif
                            </td>
                            <td class="text-end pe-4">
                                <div class="d-inline-flex gap-1 align-items-center">
                                    <form action="{{ route('desa.layanan.jasa.verify', $jasa->id) }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="decision" value="approve">
                                        <button type="submit" class="btn btn-success btn-sm rounded-3">Setujui &amp; Tayangkan</button>
                                    </form>
                                    <button type="button" class="btn btn-outline-danger btn-sm rounded-3" data-bs-toggle="collapse" data-bs-target="#tolak-jasa-{{ $jasa->id }}">Tolak</button>
                                </div>
                                <div class="collapse mt-2" id="tolak-jasa-{{ $jasa->id }}">
                                    <form action="{{ route('desa.layanan.jasa.verify', $jasa->id) }}" method="POST" class="d-flex gap-1 justify-content-end">
                                        @csrf
                                        <input type="hidden" name="decision" value="reject">
                                        <input type="text" name="reason" class="form-control form-control-sm" style="max-width:210px;" placeholder="Alasan (opsional)">
                                        <button type="submit" class="btn btn-danger btn-sm">Kirim</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center py-4 text-slate-500">Tidak ada pendaftaran jasa warga yang menunggu verifikasi desa.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

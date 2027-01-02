@extends('layouts.kecamatan')

@section('title', 'Operator Layanan Desa (OLD)')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h1 class="fw-bold fs-3 text-slate-900 mb-1">Operator Layanan Desa (OLD)</h1>
            <p class="text-slate-500 small mb-0">Konfirmasi otomatis keaslian pemohon &amp; surat pengantar desa sebelum diproses Kecamatan (maks. 3 OLD aktif per desa).</p>
        </div>
        <a href="{{ route('kecamatan.pelayanan.inbox') }}" class="btn btn-outline-secondary btn-sm rounded-3 px-3">
            <i class="fas fa-inbox me-1"></i> Kembali ke Inbox
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success border-0 rounded-3 shadow-sm mb-3 small"><i class="fas fa-check-circle me-2"></i>{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger border-0 rounded-3 shadow-sm mb-3 small"><i class="fas fa-exclamation-triangle me-2"></i>{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger border-0 rounded-3 shadow-sm mb-3 small">
            <ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    {{-- Metric Summary Strip --}}
    <div class="row g-3 mb-4">
        @foreach([
            ['label' => 'OLD Aktif', 'value' => $stats['active_old'], 'sub' => $stats['desa_covered'].' / '.($stats['total_desa'] ?? appProfile()->desaCount()).' desa tercakup', 'accent' => '#0f5c4d'],
            ['label' => 'Menunggu OTP', 'value' => $stats['pending_otp'], 'sub' => 'Perlu verifikasi WA', 'accent' => '#b45309'],
            ['label' => 'Menunggu Desa', 'value' => $stats['pending_confirmations'], 'sub' => 'Antrean konfirmasi', 'accent' => '#1d4ed8'],
            ['label' => 'Ditolak OLD', 'value' => $stats['rejected_by_old'], 'sub' => $stats['expired_sla'].' lewat SLA', 'accent' => '#b91c1c'],
        ] as $m)
            <div class="col-6 col-lg-3">
                <div class="bg-white border rounded-3 p-3 h-100" style="border-color:#e2e8f0;border-left:3px solid {{ $m['accent'] }};">
                    <div class="text-slate-500 small fw-semibold">{{ $m['label'] }}</div>
                    <div class="fs-3 fw-bold text-slate-900 my-1">{{ $m['value'] }}</div>
                    <div class="text-slate-500" style="font-size:0.74rem;">{{ $m['sub'] }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-4">
        {{-- Left: Add OLD Form --}}
        <div class="col-lg-4">
            <div class="card border shadow-sm rounded-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4">
                    <h6 class="fw-bold text-slate-800 mb-0"><i class="fas fa-user-plus me-2" style="color:#0f5c4d;"></i>Tambah Operator Layanan Desa</h6>
                </div>
                <div class="card-body p-4">
                    <form action="{{ route('kecamatan.pelayanan.operator-desa.store') }}" method="POST">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label fw-semibold small text-slate-700">Desa</label>
                            <select name="desa_id" class="form-select" required>
                                <option value="">— Pilih Desa —</option>
                                @foreach($desas as $d)
                                    <option value="{{ $d->id }}" {{ old('desa_id') == $d->id ? 'selected' : '' }}>{{ $d->nama_desa }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small text-slate-700">Nama Lengkap</label>
                            <input type="text" name="nama" value="{{ old('nama') }}" class="form-control" placeholder="Nama perangkat / OLD" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small text-slate-700">Jabatan</label>
                            <input type="text" name="jabatan" value="{{ old('jabatan', 'Kaur Umum / Operator Layanan Desa') }}" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small text-slate-700">Nomor WhatsApp</label>
                            <input type="text" name="whatsapp" value="{{ old('whatsapp') }}" class="form-control" placeholder="0812xxxxxxxx" required>
                            <div class="form-text small text-slate-500">Wajib diverifikasi OTP sebelum aktif menerima perintah VALID/TOLAK.</div>
                        </div>
                        <div class="form-check mb-2">
                            <input type="checkbox" class="form-check-input" id="is_primary" name="is_primary" value="1" checked>
                            <label class="form-check-label small text-slate-700" for="is_primary">Operator Utama (prioritas notifikasi)</label>
                        </div>
                        <div class="form-check mb-2">
                            <input type="checkbox" class="form-check-input" id="send_otp_now" name="send_otp_now" value="1" checked>
                            <label class="form-check-label small text-slate-700" for="send_otp_now">Kirim OTP WhatsApp sekarang</label>
                        </div>
                        <div class="form-check mb-3">
                            <input type="checkbox" class="form-check-input" id="create_account" name="create_account" value="1" onchange="document.getElementById('old-acc-fields').classList.toggle('d-none', !this.checked)">
                            <label class="form-check-label small text-slate-700" for="create_account">Buatkan akun login dasbor <code>/desa/layanan</code></label>
                        </div>
                        <div id="old-acc-fields" class="d-none p-3 rounded-3 mb-3" style="background:#f8fafc;border:1px solid #e2e8f0;">
                            <div class="mb-2">
                                <label class="form-label small fw-semibold mb-1">Username</label>
                                <input type="text" name="username" class="form-control form-control-sm" placeholder="mis. old_bago">
                            </div>
                            <div>
                                <label class="form-label small fw-semibold mb-1">Password Awal</label>
                                <input type="password" name="password" class="form-control form-control-sm" placeholder="Min. 6 karakter">
                            </div>
                        </div>
                        <button type="submit" class="btn text-white w-100 rounded-3 fw-semibold" style="background:#0f5c4d;">
                            <i class="fas fa-save me-1"></i> Daftarkan Operator
                        </button>
                    </form>
                </div>
            </div>
        </div>

        {{-- Right: Operators Table & Rules --}}
        <div class="col-lg-8">
            <div class="card border shadow-sm rounded-4 mb-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold text-slate-800 mb-0">Daftar Whitelist Operator Layanan Desa</h6>
                    <span class="badge rounded-pill" style="background:#e6f4f1;color:#0f5c4d;">{{ $operators->count() }} terdaftar</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead style="background:#f8fafc;">
                            <tr class="text-slate-600">
                                <th class="ps-4">Desa &amp; Nama</th>
                                <th>WhatsApp</th>
                                <th>Status</th>
                                <th class="text-end pe-4">Verifikasi &amp; Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($operators as $op)
                                <tr>
                                    <td class="ps-4">
                                        <div class="fw-bold text-slate-800">{{ $op->nama }} @if($op->is_primary)<span class="badge ms-1" style="background:#e0f2fe;color:#075985;">Utama</span>@endif</div>
                                        <div class="text-slate-500">Desa {{ $op->desa?->nama_desa ?? '-' }} · {{ $op->jabatan }}</div>
                                    </td>
                                    <td><code class="text-slate-700">{{ $op->whatsapp }}</code></td>
                                    <td>
                                        @if($op->status === 'aktif')
                                            <span class="badge" style="background:#dcfce7;color:#166534;">Aktif</span>
                                        @elseif($op->status === 'nonaktif')
                                            <span class="badge" style="background:#f1f5f9;color:#475569;">Nonaktif</span>
                                        @else
                                            <span class="badge" style="background:#fef3c7;color:#92400e;">Menunggu OTP</span>
                                        @endif
                                    </td>
                                    <td class="text-end pe-4">
                                        <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                            @if($op->status !== 'aktif')
                                                <form action="{{ route('kecamatan.pelayanan.operator-desa.send-otp', $op->id) }}" method="POST">
                                                    @csrf
                                                    <button type="submit" class="btn btn-outline-primary btn-sm rounded-3">Kirim OTP</button>
                                                </form>
                                                <form action="{{ route('kecamatan.pelayanan.operator-desa.verify-otp', $op->id) }}" method="POST" class="d-inline-flex gap-1">
                                                    @csrf
                                                    <input type="text" name="otp_code" maxlength="6" class="form-control form-control-sm" style="width:78px;" placeholder="OTP" required>
                                                    <button type="submit" class="btn btn-success btn-sm rounded-3">OK</button>
                                                </form>
                                            @endif
                                            <form action="{{ route('kecamatan.pelayanan.operator-desa.destroy', $op->id) }}" method="POST" onsubmit="return confirm('Hapus OLD {{ $op->nama }}?')">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-outline-danger btn-sm rounded-3"><i class="fas fa-trash"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center py-4 text-slate-500">Belum ada Operator Layanan Desa terdaftar. Tambahkan dari formulir di sebelah kiri.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Per-service mandatory confirmation toggle --}}
            <div class="card border shadow-sm rounded-4 mb-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4">
                    <h6 class="fw-bold text-slate-800 mb-0">Aturan Wajib Konfirmasi OLD per Layanan &amp; SLA</h6>
                </div>
                <form action="{{ route('kecamatan.pelayanan.operator-desa.layanan-rules.update') }}" method="POST">
                    @csrf @method('PUT')
                    <div class="table-responsive">
                        <table class="table align-middle mb-0 small">
                            <thead style="background:#f8fafc;">
                                <tr class="text-slate-600">
                                    <th class="ps-4">Layanan</th>
                                    <th class="text-center">Wajib Konfirmasi Desa</th>
                                    <th class="pe-4" style="width:150px;">Pengingat SLA (Jam)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($masterLayanans as $ml)
                                    <tr>
                                        <td class="ps-4 fw-semibold text-slate-800">{{ $ml->nama_layanan }}</td>
                                        <td class="text-center">
                                            <input type="checkbox" class="form-check-input" name="layanan_rules[{{ $ml->id }}][requires_desa_confirmation]" value="1" {{ $ml->requires_desa_confirmation ? 'checked' : '' }}>
                                        </td>
                                        <td class="pe-4">
                                            <input type="number" min="1" max="48" name="layanan_rules[{{ $ml->id }}][desa_sla_hours]" value="{{ $ml->desa_sla_hours ?? 2 }}" class="form-control form-control-sm">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer bg-white text-end py-3 px-4">
                        <button type="submit" class="btn btn-sm text-white fw-semibold rounded-3 px-3" style="background:#0f5c4d;">
                            <i class="fas fa-save me-1"></i> Simpan Aturan Layanan
                        </button>
                    </div>
                </form>
            </div>

            {{-- Recent Audit Log --}}
            <div class="card border shadow-sm rounded-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4">
                    <h6 class="fw-bold text-slate-800 mb-0">Log Audit Konfirmasi Terbaru</h6>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 small">
                        <thead style="background:#f8fafc;">
                            <tr class="text-slate-600">
                                <th class="ps-4">Waktu</th>
                                <th>Kode</th>
                                <th>Keputusan</th>
                                <th>Aktor / Sumber</th>
                                <th class="pe-4">Catatan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recentConfirmations as $log)
                                <tr>
                                    <td class="ps-4 text-nowrap">{{ $log->created_at->timezone('Asia/Jakarta')->format('d/m H:i') }}</td>
                                    <td><code>{{ $log->publicService?->tracking_code ?? '-' }}</code></td>
                                    <td><span class="badge" style="background:#f1f5f9;color:#0f172a;">{{ strtoupper($log->decision) }}</span></td>
                                    <td>{{ $log->operator?->nama ?? $log->responded_from ?? 'Sistem' }} <span class="text-slate-400">({{ $log->channel }})</span></td>
                                    <td class="pe-4 text-slate-600">{{ Str::limit($log->reason ?: '-', 60) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center py-3 text-slate-500">Belum ada aktivitas konfirmasi desa.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

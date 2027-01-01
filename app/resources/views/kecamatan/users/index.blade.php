@extends('layouts.kecamatan')

@section('title', 'Manajemen Pengguna')

@section('content')
    <div class="container-fluid py-4">
        <!-- Header Page -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h4 class="fw-bold mb-1">Manajemen Pengguna</h4>
                <p class="text-muted small mb-0">
                    @if($isDelegatedMode)
                        Kelola akun Operator Desa dan Operator Layanan Desa pada wilayah kecamatan.
                    @else
                        Kelola hak akses, keamanan sesi, dan audit pengguna kecamatan maupun desa.
                    @endif
                </p>
            </div>
            <a href="{{ route('kecamatan.users.create') }}" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-3">
                <i class="fas fa-user-plus"></i>
                <span>Tambah Pengguna</span>
            </a>
        </div>

        @if($isDelegatedMode)
            <div class="alert border-0 rounded-3 mb-4 d-flex align-items-start gap-3" style="background: #eff6ff; color: #1e3a8a;">
                <i class="fas fa-shield-halved mt-1 text-primary"></i>
                <div class="small">
                    <strong>Mode Delegasi Operator Kecamatan</strong> — Anda hanya dapat melihat, menambah, dan mengelola akun tingkat Desa (Operator Desa &amp; Operator Layanan Desa).
                </div>
            </div>
        @endif

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show border-0 rounded-3 mb-3" role="alert">
                <i class="fas fa-check-circle me-2"></i>{{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show border-0 rounded-3 mb-3" role="alert">
                <i class="fas fa-circle-exclamation me-2"></i>{{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        @endif

        @if(session('reset_credentials'))
            @php $cred = session('reset_credentials'); @endphp
            <div class="alert border border-warning rounded-4 mb-4 p-4" style="background: #fffbeb;">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                    <div>
                        <h6 class="fw-bold text-dark mb-1">
                            <i class="fas fa-key text-warning me-2"></i>Password Sementara Baru (Hanya Ditampilkan Sekali)
                        </h6>
                        <p class="small text-muted mb-2">
                            Akun: <strong class="text-dark">{{ $cred['nama'] }}</strong> (<code>{{ $cred['username'] }}</code>).
                            Pengguna wajib mengganti password ini saat login pertama.
                        </p>
                        <div class="d-inline-flex align-items-center gap-2 bg-white border rounded-3 px-3 py-2">
                            <code id="oneTimePassword" class="fs-6 fw-bold text-dark user-select-all">{{ $cred['password'] }}</code>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="copyOneTimePassword(this)">
                                <i class="fas fa-copy me-1"></i>Salin
                            </button>
                        </div>
                        @if(!empty($cred['wa_requested']))
                            <div class="small mt-2 {{ !empty($cred['wa_sent']) ? 'text-success' : 'text-danger' }}">
                                @if(!empty($cred['wa_sent']))
                                    <i class="fab fa-whatsapp me-1"></i>Kredensial telah dikirim ke WhatsApp pengguna.
                                @else
                                    <i class="fas fa-triangle-exclamation me-1"></i>Pengiriman WhatsApp gagal: {{ $cred['wa_message'] ?? 'Nomor belum diisi/tidak valid.' }}
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        <!-- KPI Summary Cards -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body d-flex align-items-center justify-content-between py-3 px-4">
                        <div>
                            <div class="text-muted small mb-1">Total Pengguna</div>
                            <div class="h4 fw-bold mb-0 text-dark">{{ number_format($stats['total']) }}</div>
                        </div>
                        <div class="kpi-icon bg-soft-primary text-primary">
                            <i class="fas fa-users"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body d-flex align-items-center justify-content-between py-3 px-4">
                        <div>
                            <div class="text-muted small mb-1">Akun Aktif</div>
                            <div class="h4 fw-bold mb-0 text-success">{{ number_format($stats['aktif']) }}</div>
                        </div>
                        <div class="kpi-icon bg-soft-success text-success">
                            <i class="fas fa-user-check"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body d-flex align-items-center justify-content-between py-3 px-4">
                        <div>
                            <div class="text-muted small mb-1">Non-Aktif</div>
                            <div class="h4 fw-bold mb-0 text-danger">{{ number_format($stats['nonaktif']) }}</div>
                        </div>
                        <div class="kpi-icon bg-soft-danger text-danger">
                            <i class="fas fa-user-slash"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body d-flex align-items-center justify-content-between py-3 px-4">
                        <div>
                            <div class="text-muted small mb-1">Operator Desa</div>
                            <div class="h4 fw-bold mb-0 text-dark">{{ number_format($stats['operator_desa']) }}</div>
                        </div>
                        <div class="kpi-icon bg-soft-teal text-teal">
                            <i class="fas fa-house-user"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Table Card -->
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
            <div class="card-header bg-white py-3 border-bottom border-light">
                <form action="{{ route('kecamatan.users.index') }}" method="GET" class="row g-2 align-items-center">
                    <div class="col-lg-3 col-md-6">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light border-end-0"><i class="fas fa-search text-muted"></i></span>
                            <input type="text" name="search" class="form-control bg-light border-start-0"
                                placeholder="Nama, username, atau WA..." value="{{ request('search') }}">
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <select name="role_id" class="form-select form-select-sm bg-light" onchange="this.form.submit()">
                            <option value="">Semua Role</option>
                            @foreach($roles as $role)
                                <option value="{{ $role->id }}" {{ request('role_id') == $role->id ? 'selected' : '' }}>
                                    {{ ucwords(str_replace('_', ' ', $role->nama_role)) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <select name="desa_id" class="form-select form-select-sm bg-light" onchange="this.form.submit()">
                            <option value="">Semua Desa / Unit</option>
                            @foreach($villages as $desa)
                                <option value="{{ $desa->id }}" {{ request('desa_id') == $desa->id ? 'selected' : '' }}>
                                    {{ $desa->nama_desa }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <select name="status" class="form-select form-select-sm bg-light" onchange="this.form.submit()">
                            <option value="">Semua Status</option>
                            <option value="aktif" {{ request('status') === 'aktif' ? 'selected' : '' }}>Aktif</option>
                            <option value="nonaktif" {{ request('status') === 'nonaktif' ? 'selected' : '' }}>Non-Aktif</option>
                        </select>
                    </div>
                    <div class="col-lg-2 d-flex gap-2 justify-content-lg-end">
                        <button type="submit" class="btn btn-sm btn-teal px-3">Filter</button>
                        @if(request()->anyFilled(['search', 'role_id', 'desa_id', 'status']))
                            <a href="{{ route('kecamatan.users.index') }}" class="btn btn-sm btn-light" title="Reset filter">
                                <i class="fas fa-rotate-left"></i>
                            </a>
                        @endif
                    </div>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="ps-4 py-3 text-muted small fw-semibold text-uppercase">Pengguna</th>
                            <th class="py-3 text-muted small fw-semibold text-uppercase">Role &amp; Unit Kerja</th>
                            <th class="py-3 text-muted small fw-semibold text-uppercase text-center">Status &amp; Keamanan</th>
                            <th class="py-3 text-muted small fw-semibold text-uppercase text-center">Login Terakhir</th>
                            <th class="pe-4 py-3 text-end text-muted small fw-semibold text-uppercase" style="min-width: 220px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($users as $user)
                            @php
                                $roleLabel = $user->role?->nama_role ?? $user->role?->name ?? null;
                                $isSelf = $user->id === auth()->id();
                                $isCoreAdmin = $user->username === 'admin';
                                $canManage = in_array($user->id, $manageableTargetIds, true);
                                $canPermanentDelete = in_array($user->id, $deletableIds, true);
                            @endphp
                            <tr>
                                <td class="ps-4 py-3">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="avatar-sm bg-soft-primary text-primary rounded-circle fw-bold d-flex align-items-center justify-content-center shrink-0">
                                            {{ strtoupper(mb_substr($user->nama_lengkap ?? 'U', 0, 1)) }}
                                        </div>
                                        <div class="min-w-0">
                                            <div class="fw-semibold text-dark text-truncate">
                                                {{ $user->nama_lengkap }}
                                                @if($isSelf)
                                                    <span class="badge bg-light text-muted border ms-1" style="font-size: 0.65rem;">Anda</span>
                                                @endif
                                            </div>
                                            <div class="small text-muted d-flex flex-wrap align-items-center gap-2">
                                                <span>&#64;{{ $user->username }}</span>
                                                @if($user->no_hp)
                                                    <span class="text-secondary"><i class="fab fa-whatsapp text-success me-1"></i>{{ $user->no_hp }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    @if($roleLabel)
                                        <span class="badge bg-soft-info text-info rounded-pill px-3 mb-1 d-inline-block">
                                            {{ ucwords(str_replace('_', ' ', $roleLabel)) }}
                                        </span>
                                    @else
                                        <span class="badge bg-soft-danger text-danger rounded-pill px-3 mb-1 d-inline-block">
                                            Tanpa Role
                                        </span>
                                    @endif
                                    <div class="small text-muted">
                                        @if($user->desa)
                                            <i class="fas fa-location-dot me-1 opacity-75"></i>Desa {{ $user->desa->nama_desa }}
                                        @else
                                            <i class="fas fa-building me-1 opacity-75"></i>Internal Kecamatan
                                        @endif
                                    </div>
                                </td>
                                <td class="text-center">
                                    <div class="d-flex flex-column align-items-center gap-1">
                                        @if($user->status === \App\Models\User::STATUS_AKTIF)
                                            <span class="badge bg-soft-success text-success rounded-pill px-3">Aktif</span>
                                        @else
                                            <span class="badge bg-soft-danger text-danger rounded-pill px-3">Non-Aktif</span>
                                        @endif
                                        @if($user->must_change_password)
                                            <span class="badge bg-soft-warning text-warning-dark rounded-pill px-2" style="font-size: 0.68rem;">
                                                <i class="fas fa-key me-1"></i>Wajib Ganti Sandi
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-center small text-muted">
                                    @if($user->last_login)
                                        <span title="{{ $user->last_login->format('d M Y H:i') }}">
                                            {{ $user->last_login->diffForHumans() }}
                                        </span>
                                    @else
                                        <span class="text-secondary fst-italic">Belum pernah</span>
                                    @endif
                                </td>
                                <td class="pe-4 text-end">
                                    <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                        @if($canManage)
                                            <a href="{{ route('kecamatan.users.edit', $user->id) }}"
                                                class="btn btn-sm btn-outline-primary rounded-2" title="Ubah Data">
                                                <i class="fas fa-pen"></i>
                                            </a>

                                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-2"
                                                title="Riwayat Aktivitas (10 Terakhir)"
                                                onclick="openAuditModal({{ $user->id }}, {{ Js::from($user->nama_lengkap) }})">
                                                <i class="fas fa-clock-rotate-left"></i>
                                            </button>

                                            @if(! $isSelf && (! $isCoreAdmin || auth()->user()->username === 'admin' || auth()->user()->isKabupatenSuperAdmin()))
                                                <button type="button" class="btn btn-sm btn-outline-warning rounded-2"
                                                    title="Reset Password Acak"
                                                    onclick="openResetModal({{ $user->id }}, {{ Js::from($user->nama_lengkap) }}, {{ Js::from($user->username) }}, {{ Js::from((string) ($user->no_hp ?? '')) }})">
                                                    <i class="fas fa-key"></i>
                                                </button>
                                            @endif

                                            @if(! $isSelf)
                                                <form action="{{ route('kecamatan.users.force-logout', $user->id) }}" method="POST"
                                                    class="d-inline" onsubmit="return confirm('Putus semua sesi login aktif pengguna ini?')">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-dark rounded-2" title="Paksa Logout">
                                                        <i class="fas fa-right-from-bracket"></i>
                                                    </button>
                                                </form>
                                            @endif

                                            @if(! $isSelf && ! $isCoreAdmin)
                                                <form action="{{ route('kecamatan.users.toggle-status', $user->id) }}" method="POST"
                                                    class="d-inline"
                                                    onsubmit="return confirm('{{ $user->status === \App\Models\User::STATUS_AKTIF ? 'Nonaktifkan akun dan putus sesi aktif pengguna ini?' : 'Aktifkan kembali akun pengguna ini?' }}')">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit"
                                                        class="btn btn-sm {{ $user->status === \App\Models\User::STATUS_AKTIF ? 'btn-outline-danger' : 'btn-outline-success' }} rounded-2"
                                                        title="{{ $user->status === \App\Models\User::STATUS_AKTIF ? 'Nonaktifkan Akun' : 'Aktifkan Akun' }}">
                                                        <i class="fas fa-power-off"></i>
                                                    </button>
                                                </form>
                                            @endif

                                            @if($canPermanentDelete)
                                                <form action="{{ route('kecamatan.users.destroy-permanent', $user->id) }}" method="POST"
                                                    class="d-inline"
                                                    data-user-name="{{ $user->nama_lengkap }}"
                                                    onsubmit="return confirm('HAPUS PERMANEN akun ' + this.dataset.userName + '? Tindakan ini tidak dapat dibatalkan.')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-danger rounded-2" title="Hapus Permanen (Belum Pernah Login)">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                            @endif
                                        @else
                                            <span class="badge bg-light text-muted border fw-normal">Dilindungi</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">
                                    Tidak ditemukan data pengguna sesuai filter.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($users->hasPages())
                <div class="card-footer bg-white border-top border-light py-3">
                    {{ $users->links() }}
                </div>
            @endif
        </div>
    </div>

    <!-- Modal Reset Password -->
    <div class="modal fade" id="resetPasswordModal" tabindex="-1" aria-labelledby="resetPasswordModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form id="resetPasswordForm" method="POST" action="" class="modal-content border-0 shadow rounded-4">
                @csrf
                <div class="modal-header border-bottom border-light">
                    <h6 class="modal-title fw-bold" id="resetPasswordModalLabel">
                        <i class="fas fa-key text-warning me-2"></i>Reset Password Acak
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        Sistem akan membuat password acak kuat (12 karakter) untuk
                        <strong id="resetTargetName" class="text-dark"></strong>
                        (<code id="resetTargetUsername"></code>), memutus sesi aktifnya, dan mewajibkan penggantian password saat login berikutnya.
                    </p>
                    <div id="resetWaWrapper" class="form-check p-3 rounded-3 bg-light border d-none">
                        <input class="form-check-input ms-0 me-2" type="checkbox" name="send_via_whatsapp" value="1" id="sendWaCheckbox">
                        <label class="form-check-label small" for="sendWaCheckbox">
                            Kirim password sementara ke WhatsApp (<span id="resetTargetPhone" class="fw-semibold"></span>)
                        </label>
                    </div>
                    <div id="resetNoWaNote" class="small text-secondary fst-italic d-none">
                        Pengguna belum memiliki nomor WhatsApp. Password baru akan ditampilkan satu kali di layar setelah reset.
                    </div>
                </div>
                <div class="modal-footer border-top border-light">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-warning btn-sm fw-semibold px-3">
                        <i class="fas fa-rotate me-1"></i>Reset Password Sekarang
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Riwayat Aktivitas Audit -->
    <div class="modal fade" id="auditLogModal" tabindex="-1" aria-labelledby="auditLogModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow rounded-4">
                <div class="modal-header border-bottom border-light">
                    <h6 class="modal-title fw-bold" id="auditLogModalLabel">
                        <i class="fas fa-clock-rotate-left text-primary me-2"></i>Riwayat Aktivitas — <span id="auditTargetName"></span>
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body p-0">
                    <div id="auditLoading" class="text-center py-5 text-muted small">
                        <i class="fas fa-spinner fa-spin me-2"></i>Memuat riwayat aktivitas...
                    </div>
                    <div id="auditEmpty" class="text-center py-5 text-muted small d-none">
                        Belum ada catatan aktivitas untuk akun ini.
                    </div>
                    <div id="auditList" class="list-group list-group-flush d-none"></div>
                </div>
                <div class="modal-footer border-top border-light">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            const resetUrlTemplate = @json(route('kecamatan.users.reset-password', ['user' => '__ID__']));
            const auditUrlTemplate = @json(route('kecamatan.users.audit-logs', ['user' => '__ID__']));

            function copyOneTimePassword(btn) {
                const pwd = document.getElementById('oneTimePassword')?.textContent || '';
                if (!pwd) return;
                navigator.clipboard.writeText(pwd).then(() => {
                    const original = btn.innerHTML;
                    btn.innerHTML = '<i class="fas fa-check me-1"></i>Tersalin';
                    setTimeout(() => { btn.innerHTML = original; }, 1800);
                });
            }

            function openResetModal(userId, nama, username, phone) {
                document.getElementById('resetPasswordForm').action = resetUrlTemplate.replace('__ID__', userId);
                document.getElementById('resetTargetName').textContent = nama;
                document.getElementById('resetTargetUsername').textContent = username;

                const waWrap = document.getElementById('resetWaWrapper');
                const noWa = document.getElementById('resetNoWaNote');
                const waCb = document.getElementById('sendWaCheckbox');

                waCb.checked = false;
                if (phone && phone.trim() !== '') {
                    document.getElementById('resetTargetPhone').textContent = phone;
                    waWrap.classList.remove('d-none');
                    noWa.classList.add('d-none');
                } else {
                    waWrap.classList.add('d-none');
                    noWa.classList.remove('d-none');
                }

                bootstrap.Modal.getOrCreateInstance(document.getElementById('resetPasswordModal')).show();
            }

            function escapeHtml(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            function openAuditModal(userId, nama) {
                document.getElementById('auditTargetName').textContent = nama;
                const loading = document.getElementById('auditLoading');
                const empty = document.getElementById('auditEmpty');
                const list = document.getElementById('auditList');

                loading.classList.remove('d-none');
                empty.classList.add('d-none');
                list.classList.add('d-none');
                list.innerHTML = '';

                bootstrap.Modal.getOrCreateInstance(document.getElementById('auditLogModal')).show();

                fetch(auditUrlTemplate.replace('__ID__', userId), {
                    headers: { 'Accept': 'application/json' }
                })
                .then(res => {
                    if (!res.ok) throw new Error('Gagal memuat log.');
                    return res.json();
                })
                .then(data => {
                    loading.classList.add('d-none');
                    const logs = data.logs || [];
                    if (logs.length === 0) {
                        empty.classList.remove('d-none');
                        return;
                    }

                    list.innerHTML = logs.map(log => {
                        const detail = log.new_values ? `<pre class="small bg-light rounded p-2 mb-0 mt-1 text-muted" style="font-size:0.72rem; white-space: pre-wrap;">${escapeHtml(JSON.stringify(log.new_values))}</pre>` : '';
                        return `
                            <div class="list-group-item px-4 py-3">
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <span class="badge bg-light text-dark border fw-semibold">${escapeHtml(log.action)}</span>
                                    <span class="small text-muted" title="${escapeHtml(log.created_at)}">${escapeHtml(log.created_at_human)}</span>
                                </div>
                                <div class="small text-muted mt-1">
                                    Oleh: <strong class="text-dark">${escapeHtml(log.actor)}</strong>
                                    ${log.ip_address ? ` &middot; IP: ${escapeHtml(log.ip_address)}` : ''}
                                    ${log.table_name ? ` &middot; Tabel: <code>${escapeHtml(log.table_name)}</code>` : ''}
                                </div>
                                ${detail}
                            </div>
                        `;
                    }).join('');

                    list.classList.remove('d-none');
                })
                .catch(() => {
                    loading.classList.add('d-none');
                    empty.textContent = 'Gagal memuat riwayat aktivitas.';
                    empty.classList.remove('d-none');
                });
            }
        </script>
    @endpush

    <style>
        .bg-soft-primary { background: rgba(37, 99, 235, 0.1); }
        .bg-soft-success { background: rgba(16, 185, 129, 0.12); }
        .bg-soft-danger { background: rgba(239, 68, 68, 0.12); }
        .bg-soft-info { background: rgba(14, 165, 233, 0.12); }
        .bg-soft-warning { background: rgba(245, 158, 11, 0.14); }
        .bg-soft-teal { background: rgba(20, 184, 166, 0.12); }
        .text-info { color: #0284c7; }
        .text-teal { color: #0d9488; }
        .text-warning-dark { color: #b45309; }
        .btn-teal { background: #0d9488; color: #fff; border: none; }
        .btn-teal:hover { background: #0f766e; color: #fff; }
        .avatar-sm { width: 38px; height: 38px; font-size: 0.9rem; }
        .kpi-icon { width: 42px; height: 42px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.05rem; }
    </style>
@endsection

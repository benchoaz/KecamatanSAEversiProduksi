@extends('layouts.kecamatan')

@section('title', 'Pengaturan Backup & Recovery')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h4 class="fw-bold mb-1">Backup Database &amp; Monitoring</h4>
            <p class="text-muted small mb-0">Jadwal otomatis harian pukul 02:00 WIB (host cron + verifikasi 3 lapis + dead-man switch 06:00 WIB).</p>
        </div>
        @if($isStale)
            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2 rounded-pill">
                <i class="fas fa-triangle-exclamation me-1"></i> Backup Terlambat / Belum Ada (&gt; {{ $staleThresholdHours }} jam)
            </span>
        @elseif($latestLog && $latestLog->status === 'failed')
            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2 rounded-pill">
                <i class="fas fa-circle-xmark me-1"></i> Run Terakhir Gagal
            </span>
        @elseif($latestLog && $latestLog->status === 'warning')
            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2 rounded-pill">
                <i class="fas fa-exclamation-circle me-1"></i> Ada Peringatan
            </span>
        @else
            <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill">
                <i class="fas fa-circle-check me-1"></i> Sistem Backup Sehat
            </span>
        @endif
    </div>

    {{-- Ringkasan Status Terakhir --}}
    <div class="row g-3 mb-4">
        <div class="col-md-3 col-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="text-muted small fw-semibold mb-1">Backup Sehat Terakhir</div>
                    <div class="fw-bold text-slate-800">
                        {{ $latestHealthy?->completed_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? 'Belum tercatat' }}
                    </div>
                    <div class="text-muted" style="font-size: 11px;">
                        {{ $latestHealthy?->completed_at ? $latestHealthy->completed_at->diffForHumans() : 'Menunggu cron 02:00 WIB' }}
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="text-muted small fw-semibold mb-1">Ukuran Dump Terakhir</div>
                    <div class="fw-bold text-slate-800">{{ $latestHealthy?->formatted_size ?? '-' }}</div>
                    <div class="text-muted font-monospace" style="font-size: 11px;">
                        SHA256: {{ $latestHealthy?->sha256_checksum ? substr($latestHealthy->sha256_checksum, 0, 12).'...' : '-' }}
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="text-muted small fw-semibold mb-1">Upload Off-site</div>
                    <div class="fw-bold text-slate-800">
                        @if($offsiteEnabled)
                            <span class="text-success">Aktif</span>
                        @else
                            <span class="text-secondary">Belum Aktif</span>
                        @endif
                    </div>
                    <div class="text-muted" style="font-size: 11px;">
                        Status terakhir: {{ $latestLog?->offsite_status ?? 'skipped' }}
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="text-muted small fw-semibold mb-1">Retensi Lokal</div>
                    <div class="fw-bold text-slate-800">{{ $retentionLocalDays }} Hari</div>
                    <div class="text-muted" style="font-size: 11px;">
                        Batas alert stale: {{ $staleThresholdHours }} jam
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold"><i class="fas fa-sliders text-brand-600 me-2"></i> Konfigurasi Backup &amp; Peringatan</h5>
                </div>
                <div class="card-body">
                    <form action="{{ route('kecamatan.settings.backup.update') }}" method="POST">
                        @csrf
                        <div class="row g-3">
                            <div class="col-12">
                                <label for="gdrive_path" class="form-label fw-bold small">Alamat Folder Off-site (Rclone Path)</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0"><i class="fas fa-folder-open text-muted"></i></span>
                                    <input type="text" class="form-control border-start-0 ps-0 @error('gdrive_path') is-invalid @enderror"
                                        id="gdrive_path" name="gdrive_path" value="{{ old('gdrive_path', $gdrivePath) }}"
                                        placeholder="gdrive:besuksae-backup/db/" required>
                                </div>
                                <div class="form-text">
                                    Format wajib: <span class="font-monospace text-primary">remote:folder/</span> (tanpa spasi, <code>..</code>, atau karakter khusus).
                                    Contoh: <span class="font-monospace">gdrive:besuksae-backup/db/</span> atau <span class="font-monospace">r2:besuksae-db/</span>.
                                </div>
                                @error('gdrive_path')
                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-6">
                                <label for="alert_wa_number" class="form-label fw-bold small">Nomor WhatsApp Penerima Alert</label>
                                <input type="text" class="form-control @error('alert_wa_number') is-invalid @enderror"
                                    id="alert_wa_number" name="alert_wa_number" value="{{ old('alert_wa_number', $alertWaNumber) }}"
                                    placeholder="Kosongkan untuk pakai WA Admin UMKM">
                                <div class="form-text">Contoh: <code>6281234567890</code>. Dipakai saat gagal/anomali/&gt;{{ $staleThresholdHours }} jam.</div>
                                @error('alert_wa_number')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-3 col-6">
                                <label for="retention_local_days" class="form-label fw-bold small">Retensi Lokal (Hari)</label>
                                <input type="number" min="3" max="90" class="form-control @error('retention_local_days') is-invalid @enderror"
                                    id="retention_local_days" name="retention_local_days" value="{{ old('retention_local_days', $retentionLocalDays) }}" required>
                                @error('retention_local_days')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-3 col-6">
                                <label for="stale_threshold_hours" class="form-label fw-bold small">Batas Alert (Jam)</label>
                                <input type="number" min="6" max="168" class="form-control @error('stale_threshold_hours') is-invalid @enderror"
                                    id="stale_threshold_hours" name="stale_threshold_hours" value="{{ old('stale_threshold_hours', $staleThresholdHours) }}" required>
                                @error('stale_threshold_hours')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12">
                                <div class="form-check form-switch pt-1">
                                    <input class="form-check-input" type="checkbox" id="offsite_enabled" name="offsite_enabled" value="1"
                                        {{ old('offsite_enabled', $offsiteEnabled) ? 'checked' : '' }}>
                                    <label class="form-check-label fw-semibold small" for="offsite_enabled">
                                        Aktifkan upload otomatis off-site (pastikan <code>rclone</code> sudah dikonfigurasi di VPS)
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end mt-4">
                            <button type="submit" class="btn btn-brand-600 px-4 py-2 rounded-3 text-white">
                                <i class="fas fa-save me-2"></i> Simpan Pengaturan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card shadow-sm border-0 bg-brand-600 text-white h-100">
                <div class="card-body p-4">
                    <h6 class="fw-bold mb-3"><i class="fas fa-shield-halved me-2"></i> Standar Keamanan Backup</h6>
                    <ul class="list-unstyled small mb-0">
                        <li class="mb-3 d-flex align-items-start">
                            <i class="fas fa-check-circle mt-1 me-2"></i>
                            <span><strong>Verifikasi 3 Lapis:</strong> exit code, uji <code>gzip -t</code>, cek marker SQL <code>-- Dump completed</code>, checksum SHA-256, dan deteksi penyusutan &gt; 50%.</span>
                        </li>
                        <li class="mb-3 d-flex align-items-start">
                            <i class="fas fa-check-circle mt-1 me-2"></i>
                            <span><strong>Least Privilege:</strong> Dump dijalankan oleh akun MariaDB read-only (<code>backup_ro</code>) dengan izin file <code>600 root:root</code>.</span>
                        </li>
                        <li class="d-flex align-items-start">
                            <i class="fas fa-check-circle mt-1 me-2"></i>
                            <span><strong>Kunci Terpisah:</strong> Simpan cadangan <code>APP_KEY</code> di luar folder cloud backup database.</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    {{-- Riwayat Backup --}}
    <div class="card shadow-sm border-0 mt-4">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold"><i class="fas fa-clock-rotate-left text-brand-600 me-2"></i> Riwayat Backup Database</h5>
            <span class="text-muted small">{{ $logs->total() }} catatan</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">Waktu (WIB)</th>
                            <th>Pemicu</th>
                            <th>Ukuran</th>
                            <th>Durasi</th>
                            <th>Checksum</th>
                            <th class="text-center">Lokal</th>
                            <th class="text-center">Off-site</th>
                            <th class="text-center">Status</th>
                            <th class="pe-4">Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $item)
                            <tr>
                                <td class="ps-4 text-nowrap">
                                    {{ $item->completed_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '-' }}
                                </td>
                                <td><span class="badge bg-light text-dark border">{{ $item->trigger_type }}</span></td>
                                <td class="text-nowrap">{{ $item->formatted_size }}</td>
                                <td class="text-nowrap">{{ $item->duration_ms ? number_format($item->duration_ms / 1000, 1).' dtk' : '-' }}</td>
                                <td class="font-monospace text-muted">{{ $item->sha256_checksum ? substr($item->sha256_checksum, 0, 10) : '-' }}</td>
                                <td class="text-center">
                                    <span class="badge {{ $item->local_status === 'success' ? 'bg-success-subtle text-success' : ($item->local_status === 'failed' ? 'bg-danger-subtle text-danger' : 'bg-secondary-subtle text-secondary') }}">
                                        {{ $item->local_status }}
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="badge {{ $item->offsite_status === 'success' ? 'bg-success-subtle text-success' : ($item->offsite_status === 'failed' ? 'bg-danger-subtle text-danger' : 'bg-secondary-subtle text-secondary') }}">
                                        {{ $item->offsite_status }}
                                    </span>
                                </td>
                                <td class="text-center">
                                    @if($item->status === 'success')
                                        <span class="badge bg-success">Sukses</span>
                                    @elseif($item->status === 'warning')
                                        <span class="badge bg-warning text-dark">Peringatan</span>
                                    @else
                                        <span class="badge bg-danger">Gagal</span>
                                    @endif
                                </td>
                                <td class="pe-4 text-muted" style="max-width: 260px;">
                                    {{ $item->error_message ?? ($item->filename ? basename($item->filename) : '-') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center py-4 text-muted">
                                    Belum ada riwayat backup yang tercatat di database. Jalankan <code>backup-db.sh --manual</code> atau tunggu cron 02:00 WIB.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($logs->hasPages())
            <div class="card-footer bg-white py-3">
                {{ $logs->links() }}
            </div>
        @endif
    </div>
</div>
@endsection

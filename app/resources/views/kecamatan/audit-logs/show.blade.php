@extends('layouts.kecamatan')

@section('title', 'Detail Audit Aktivitas')

@section('content')
    <div class="container-fluid py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold mb-1">Detail Audit Log #{{ $auditLog->id }}</h4>
                <p class="text-muted small mb-0">{{ $auditLog->created_at?->format('d M Y H:i:s') }}</p>
            </div>
            <a href="{{ route('kecamatan.audit-logs.index') }}" class="btn btn-light border">
                <i class="fas fa-arrow-left me-1"></i> Kembali
            </a>
        </div>

        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4">
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <div class="text-muted small">Pengguna</div>
                        <div class="fw-semibold">{{ $auditLog->user?->nama_lengkap ?? 'System' }}</div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small">Aksi</div>
                        <span class="badge bg-primary-subtle text-primary">{{ ucfirst((string) $auditLog->action) }}</span>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small">Target</div>
                        <div class="fw-semibold">{{ $auditLog->table_name ?? '-' }} {{ $auditLog->record_id ? '#'.$auditLog->record_id : '' }}</div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small">IP Address</div>
                        <code>{{ $auditLog->ip_address ?? '-' }}</code>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small">Domain</div>
                        <div>{{ $auditLog->domain ?? '-' }}</div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small">User Agent</div>
                        <div class="small text-break">{{ $auditLog->user_agent ?? '-' }}</div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold small text-muted">Nilai Sebelum (old_values)</label>
                        <pre class="bg-light rounded-3 p-3 small mb-0" style="max-height: 360px; overflow: auto;">{{ is_string($auditLog->old_values) ? $auditLog->old_values : json_encode($auditLog->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold small text-muted">Nilai Sesudah (new_values)</label>
                        <pre class="bg-light rounded-3 p-3 small mb-0" style="max-height: 360px; overflow: auto;">{{ is_string($auditLog->new_values) ? $auditLog->new_values : json_encode($auditLog->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

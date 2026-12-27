@extends('layouts.kecamatan')

@section('title', 'Detail Kunci Akses')

@section('content')
    <style>
        .bsk-detail-wrap {
            --bsk-ink: #0f172a;
            --bsk-muted: #475569;
            --bsk-subtle: #64748b;
            --bsk-surface: #f8fafc;
            --bsk-border: #e2e8f0;
            --bsk-accent: #1d4ed8;
            --bsk-accent-hover: #1e40af;
            max-width: 820px;
            color: var(--bsk-ink);
        }

        .bsk-card {
            background: #ffffff;
            border: 1px solid var(--bsk-border);
            border-radius: 10px;
            overflow: hidden;
        }

        .bsk-mono {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        }

        .bsk-tabular {
            font-variant-numeric: tabular-nums;
        }

        .bsk-btn-primary {
            background-color: var(--bsk-accent);
            border: 1px solid var(--bsk-accent);
            color: #ffffff;
            font-weight: 500;
            font-size: 0.875rem;
            padding: 0.5rem 1rem;
            border-radius: 8px;
        }

        .bsk-btn-primary:hover {
            background-color: var(--bsk-accent-hover);
            border-color: var(--bsk-accent-hover);
            color: #ffffff;
        }

        .bsk-btn-primary:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }
    </style>

    <div class="container-fluid py-4">
        <div class="mx-auto bsk-detail-wrap">

            <div class="mb-3">
                <a href="{{ route('kecamatan.settings.api-tokens.index') }}"
                    class="text-decoration-none small fw-medium" style="color: var(--bsk-muted);">
                    <i class="fas fa-arrow-left me-1"></i>Kembali ke Pusat Berbagi Data
                </a>
            </div>

            @if($plainToken)
                {{-- SHOW-ONCE TOKEN PANEL --}}
                <div class="bsk-card mb-4" style="border-color: #bbf7d0;">
                    <div class="px-4 py-3 d-flex align-items-center justify-content-between"
                        style="background: #f0fdf4; border-bottom: 1px solid #bbf7d0;">
                        <div class="d-flex align-items-center gap-2">
                            <i class="fas fa-check-circle" style="color: #15803d;"></i>
                            <span class="fw-semibold small" style="color: #15803d;">
                                Kunci Akses Berhasil Dibuat — Salin Sekarang
                            </span>
                        </div>
                        <span class="badge rounded-pill"
                            style="background: #ffffff; color: #15803d; border: 1px solid #bbf7d0; font-weight: 600;">
                            Hanya Tampil Sekali
                        </span>
                    </div>

                    <div class="p-4">
                        <p class="small mb-2" style="color: var(--bsk-muted);">
                            Simpan kunci ini di aplikasi mitra Anda. Setelah Anda meninggalkan halaman ini, kunci penuh tidak dapat dilihat lagi.
                        </p>

                        <div class="input-group mb-3">
                            <input type="text" class="form-control bsk-mono fw-medium" id="plainTokenField"
                                value="{{ $plainToken }}" readonly
                                style="background: #0f172a; color: #f8fafc; border: 1px solid #0f172a; font-size: 0.875rem; padding: 0.65rem 0.9rem;">
                            <button class="btn bsk-btn-primary" type="button" id="copyPlainBtn"
                                onclick="bskCopyToken()">
                                <i class="fas fa-copy me-1"></i>Salin Kunci
                            </button>
                        </div>

                        <div class="p-3 rounded mb-3"
                            style="background: var(--bsk-surface); border: 1px solid var(--bsk-border);">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="small fw-semibold" style="color: var(--bsk-ink);">Header HTTP Siap Pakai</span>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2"
                                    onclick="bskCopyHeader(this)">
                                    <i class="fas fa-copy me-1"></i>Salin Header
                                </button>
                            </div>
                            <code class="bsk-mono small d-block text-break" style="color: var(--bsk-muted);">
                                Authorization: Bearer {{ $plainToken }}
                            </code>
                        </div>

                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="confirmSavedCheck">
                            <label class="form-check-label small fw-medium" for="confirmSavedCheck"
                                style="color: var(--bsk-ink);">
                                Saya sudah menyalin dan menyimpan kunci akses ini di tempat yang aman.
                            </label>
                        </div>

                        <a href="{{ route('kecamatan.settings.api-tokens.index') }}"
                            id="doneBackBtn" class="btn bsk-btn-primary disabled" aria-disabled="true">
                            Selesai &amp; Kembali ke Daftar
                        </a>
                    </div>
                </div>
            @else
                {{-- MASKED TOKEN NOTICE --}}
                <div class="p-3 rounded mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3"
                    style="background: var(--bsk-surface); border: 1px solid var(--bsk-border);">
                    <div class="d-flex align-items-start gap-2 small" style="max-width: 560px; color: var(--bsk-muted);">
                        <i class="fas fa-lock mt-1" style="color: var(--bsk-subtle);"></i>
                        <div>
                            <strong style="color: var(--bsk-ink);">Kunci Penuh Tidak Disimpan di Server.</strong>
                            Identifikasi kunci ini adalah <code class="bsk-mono">{{ $apiToken->maskedToken() }}</code>.
                            Jika kunci hilang, putar kunci untuk membuat kunci baru dengan masa transisi 24 jam.
                        </div>
                    </div>
                    @if($apiToken->isValid())
                        <form action="{{ route('kecamatan.settings.api-tokens.rotate', $apiToken) }}" method="POST"
                            onsubmit="return confirm('Putar kunci akses ini? Kunci lama tetap aktif selama 24 jam masa transisi.')">
                            @csrf
                            <button type="submit" class="btn btn-sm bsk-btn-primary">
                                <i class="fas fa-sync-alt me-1"></i>Putar Kunci
                            </button>
                        </form>
                    @endif
                </div>
            @endif

            {{-- DETAIL METADATA --}}
            <div class="bsk-card">
                <div class="px-4 py-3 border-bottom d-flex justify-content-between align-items-center"
                    style="background: var(--bsk-surface); border-color: var(--bsk-border) !important;">
                    <h6 class="mb-0 fw-semibold">Informasi Kunci Akses</h6>
                    @if($apiToken->isRevoked())
                        <span class="badge" style="background:#fef2f2; color:#b91c1c; border:1px solid #fecaca;">Dicabut</span>
                    @elseif($apiToken->isExpired())
                        <span class="badge" style="background:#fffbeb; color:#b45309; border:1px solid #fde68a;">Kedaluwarsa</span>
                    @else
                        <span class="badge" style="background:#f0fdf4; color:#15803d; border:1px solid #bbf7d0;">Aktif</span>
                    @endif
                </div>

                <div class="p-4">
                    <div class="row g-3 mb-4 small">
                        <div class="col-md-6">
                            <div class="text-uppercase fw-semibold mb-1" style="font-size:0.7rem; color: var(--bsk-subtle);">Nama Aplikasi Mitra</div>
                            <div class="fw-semibold" style="font-size: 0.95rem;">{{ $apiToken->name }}</div>
                            @if($apiToken->description)
                                <div style="color: var(--bsk-muted);">{{ $apiToken->description }}</div>
                            @endif
                        </div>
                        <div class="col-md-6">
                            <div class="text-uppercase fw-semibold mb-1" style="font-size:0.7rem; color: var(--bsk-subtle);">Identifikasi Kunci</div>
                            <code class="bsk-mono px-2 py-1 rounded"
                                style="background: var(--bsk-surface); border: 1px solid var(--bsk-border); color: var(--bsk-ink);">
                                {{ $apiToken->maskedToken() }}
                            </code>
                        </div>
                        <div class="col-md-4 bsk-tabular">
                            <div class="text-uppercase fw-semibold mb-1" style="font-size:0.7rem; color: var(--bsk-subtle);">Dibuat Oleh</div>
                            <div>{{ $apiToken->user->nama_lengkap ?? 'Admin' }}</div>
                            <div style="color: var(--bsk-subtle);">{{ $apiToken->created_at->format('d M Y H:i') }}</div>
                        </div>
                        <div class="col-md-4 bsk-tabular">
                            <div class="text-uppercase fw-semibold mb-1" style="font-size:0.7rem; color: var(--bsk-subtle);">Pemakaian Terakhir</div>
                            <div>{{ $apiToken->last_used_at ? $apiToken->last_used_at->diffForHumans() : 'Belum pernah dipakai' }}</div>
                        </div>
                        <div class="col-md-4 bsk-tabular">
                            <div class="text-uppercase fw-semibold mb-1" style="font-size:0.7rem; color: var(--bsk-subtle);">Batas &amp; Kedaluwarsa</div>
                            <div>{{ $apiToken->rate_limit_per_minute ?? 60 }} req/menit</div>
                            <div style="color: var(--bsk-subtle);">
                                {{ $apiToken->expires_at ? 'Sampai '.$apiToken->expires_at->format('d M Y H:i') : 'Tanpa batas waktu' }}
                            </div>
                        </div>
                    </div>

                    <div class="pt-3 border-top" style="border-color: var(--bsk-border) !important;">
                        <div class="text-uppercase fw-semibold mb-2" style="font-size:0.72rem; color: var(--bsk-subtle);">
                            Izin Akses yang Diberikan
                        </div>
                        @if($apiToken->abilities && count($apiToken->abilities) > 0)
                            <div class="row g-2">
                                @foreach($apiToken->abilities as $ability)
                                    <div class="col-md-6">
                                        <div class="p-2 rounded small"
                                            style="background: var(--bsk-surface); border: 1px solid var(--bsk-border);">
                                            <span class="bsk-mono fw-semibold">{{ $ability }}</span>
                                            <div style="color: var(--bsk-muted); font-size: 0.78rem;">
                                                {{ \App\Models\ApiToken::getAbilityDescription($ability) }}
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <span class="small" style="color: #b45309;">
                                Akses penuh (kunci legacy sebelum pembatasan izin diaktifkan).
                            </span>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            @if($plainToken)
                const plainVal = @js($plainToken);

                function bskCopyToken() {
                    navigator.clipboard.writeText(plainVal).then(() => {
                        const btn = document.getElementById('copyPlainBtn');
                        btn.innerHTML = '<i class="fas fa-check me-1"></i>Disalin';
                        setTimeout(() => {
                            btn.innerHTML = '<i class="fas fa-copy me-1"></i>Salin Kunci';
                        }, 2200);
                    });
                }

                function bskCopyHeader(btn) {
                    navigator.clipboard.writeText('Authorization: Bearer ' + plainVal).then(() => {
                        const original = btn.innerHTML;
                        btn.innerHTML = '<i class="fas fa-check me-1"></i>Disalin';
                        setTimeout(() => { btn.innerHTML = original; }, 2200);
                    });
                }

                document.getElementById('confirmSavedCheck').addEventListener('change', function () {
                    const link = document.getElementById('doneBackBtn');
                    if (this.checked) {
                        link.classList.remove('disabled');
                        link.setAttribute('aria-disabled', 'false');
                    } else {
                        link.classList.add('disabled');
                        link.setAttribute('aria-disabled', 'true');
                    }
                });
            @endif
        </script>
    @endpush
@endsection

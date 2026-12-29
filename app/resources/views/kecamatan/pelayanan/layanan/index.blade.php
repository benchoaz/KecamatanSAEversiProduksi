@extends('layouts.kecamatan')

@section('title', 'Manajemen Daftar Layanan')

@push('styles')
<style>
    .layanan-page {
        --ls-surface: #ffffff;
        --ls-surface-muted: #f8fafc;
        --ls-border: #e2e8f0;
        --ls-border-row: #f1f5f9;
        --ls-text: #0f172a;
        --ls-text-secondary: #475569;
        --ls-text-muted: #64748b;
        --ls-accent: #1d4ed8;
        --ls-accent-hover: #1e40af;
        --ls-active-track: #0f766e;
        --ls-active-text: #0f766e;
        --ls-inactive-track: #cbd5e1;
        --ls-inactive-text: #64748b;
    }

    .layanan-card {
        background: var(--ls-surface);
        border: 1px solid var(--ls-border);
        border-radius: 12px;
        overflow: hidden;
    }

    .layanan-btn-primary {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        background: var(--ls-accent);
        color: #ffffff;
        border: 1px solid transparent;
        border-radius: 8px;
        padding: 0.55rem 1rem;
        font-size: 0.875rem;
        font-weight: 600;
        text-decoration: none;
        transition: background-color 0.15s ease, transform 0.1s ease;
    }
    .layanan-btn-primary:hover {
        background: var(--ls-accent-hover);
        color: #ffffff;
    }
    .layanan-btn-primary:focus-visible {
        outline: 2px solid var(--ls-accent);
        outline-offset: 2px;
    }

    .layanan-table {
        margin-bottom: 0;
        border-collapse: separate;
        border-spacing: 0;
    }
    .layanan-table thead th {
        background: var(--ls-surface-muted);
        color: var(--ls-text-secondary);
        font-size: 0.7rem;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        padding: 0.8rem 1rem;
        border-bottom: 1px solid var(--ls-border);
        white-space: nowrap;
    }
    .layanan-table tbody tr {
        background: var(--ls-surface);
        transition: background-color 0.12s ease;
    }
    .layanan-table tbody tr:hover {
        background: #f8fafc;
    }
    .layanan-table tbody tr.is-inactive td {
        color: var(--ls-text-muted);
    }
    .layanan-table tbody tr.is-inactive .layanan-title {
        color: var(--ls-text-secondary);
    }
    .layanan-table tbody td {
        padding: 0.9rem 1rem;
        border-bottom: 1px solid var(--ls-border-row);
        vertical-align: middle;
    }
    .layanan-table tbody tr:last-child td {
        border-bottom: none;
    }

    .layanan-order {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 28px;
        height: 28px;
        padding: 0 0.4rem;
        border-radius: 6px;
        background: #f1f5f9;
        color: var(--ls-text-secondary);
        font-size: 0.78rem;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
    }

    .layanan-icon-box {
        width: 36px;
        height: 36px;
        border-radius: 8px;
        border: 1px solid var(--ls-border);
        background: var(--ls-surface-muted);
        color: var(--ls-text-secondary);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        font-size: 0.9rem;
    }

    .layanan-title {
        font-size: 0.875rem;
        font-weight: 600;
        color: var(--ls-text);
        line-height: 1.3;
    }

    .layanan-desc {
        color: var(--ls-text-secondary);
        font-size: 0.8rem;
        line-height: 1.45;
        max-width: 310px;
    }

    .layanan-meta-tag {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        font-size: 0.75rem;
        font-weight: 500;
        color: var(--ls-text-secondary);
        background: var(--ls-surface-muted);
        border: 1px solid var(--ls-border);
        border-radius: 6px;
        padding: 0.28rem 0.55rem;
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }
    .layanan-meta-tag--popular {
        color: #92400e;
        background: #fffbeb;
        border-color: #fde68a;
    }

    /* Inline Status Switch (Anti-Slop) */
    .status-toggle {
        display: inline-flex;
        align-items: center;
        gap: 0.55rem;
        min-width: 112px;
        padding: 0.3rem 0.45rem;
        margin: -0.3rem -0.45rem;
        background: transparent;
        border: 1px solid transparent;
        border-radius: 8px;
        cursor: pointer;
        text-align: left;
        transition: background-color 0.15s ease, border-color 0.15s ease, opacity 0.15s ease;
    }
    .status-toggle:hover:not(:disabled) {
        background: #f1f5f9;
        border-color: var(--ls-border);
    }
    .status-toggle:focus-visible {
        outline: 2px solid var(--ls-accent);
        outline-offset: 1px;
    }
    .status-toggle:disabled {
        cursor: wait;
        opacity: 0.65;
    }

    .status-toggle__track {
        position: relative;
        width: 34px;
        height: 18px;
        border-radius: 999px;
        background: var(--ls-inactive-track);
        flex-shrink: 0;
        transition: background-color 0.16s ease;
    }
    .status-toggle__thumb {
        position: absolute;
        top: 2px;
        left: 2px;
        width: 14px;
        height: 14px;
        border-radius: 50%;
        background: #ffffff;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.22);
        transition: transform 0.16s ease;
    }
    .status-toggle[aria-checked="true"] .status-toggle__track {
        background: var(--ls-active-track);
    }
    .status-toggle[aria-checked="true"] .status-toggle__thumb {
        transform: translateX(16px);
    }

    .status-toggle__label {
        font-size: 0.78rem;
        font-weight: 600;
        color: var(--ls-inactive-text);
        line-height: 1;
        min-width: 56px;
    }
    .status-toggle[aria-checked="true"] .status-toggle__label {
        color: var(--ls-active-text);
    }

    /* Action buttons */
    .layanan-action-node {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        font-size: 0.75rem;
        font-weight: 600;
        padding: 0.38rem 0.65rem;
        border-radius: 6px;
        border: 1px solid var(--ls-border);
        background: var(--ls-surface);
        color: var(--ls-text-secondary);
        text-decoration: none;
        white-space: nowrap;
        transition: background-color 0.12s ease, border-color 0.12s ease, color 0.12s ease;
    }
    .layanan-action-node:hover {
        background: var(--ls-surface-muted);
        color: var(--ls-text);
        border-color: #cbd5e1;
    }
    .layanan-action-node--active {
        background: #eff6ff;
        border-color: #bfdbfe;
        color: #1d4ed8;
    }
    .layanan-action-node--active:hover {
        background: #dbeafe;
        border-color: #93c5fd;
        color: #1e40af;
    }

    .layanan-icon-btn {
        width: 32px;
        height: 32px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 6px;
        border: 1px solid var(--ls-border);
        background: var(--ls-surface);
        color: var(--ls-text-secondary);
        text-decoration: none;
        cursor: pointer;
        transition: background-color 0.12s ease, border-color 0.12s ease, color 0.12s ease;
    }
    .layanan-icon-btn:hover {
        background: var(--ls-surface-muted);
        border-color: #cbd5e1;
        color: var(--ls-text);
    }
    .layanan-icon-btn--danger:hover {
        background: #fef2f2;
        border-color: #fecaca;
        color: #b91c1c;
    }
    .layanan-icon-btn:focus-visible,
    .layanan-action-node:focus-visible {
        outline: 2px solid var(--ls-accent);
        outline-offset: 1px;
    }

    .layanan-summary {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        margin-top: 0.35rem;
        font-size: 0.78rem;
        color: var(--ls-text-muted);
        font-variant-numeric: tabular-nums;
    }
    .layanan-summary strong {
        color: var(--ls-text);
        font-weight: 600;
    }

    /* Non-intrusive inline toast */
    .layanan-toast {
        position: fixed;
        right: 1.5rem;
        bottom: 1.5rem;
        z-index: 1080;
        display: inline-flex;
        align-items: center;
        gap: 0.55rem;
        max-width: 360px;
        padding: 0.65rem 0.95rem;
        border-radius: 8px;
        background: #0f172a;
        color: #f8fafc;
        font-size: 0.8125rem;
        font-weight: 500;
        border: 1px solid #334155;
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.18);
        opacity: 0;
        transform: translateY(8px);
        pointer-events: none;
        transition: opacity 0.18s ease, transform 0.18s ease;
    }
    .layanan-toast.is-visible {
        opacity: 1;
        transform: translateY(0);
    }
    .layanan-toast.is-error {
        background: #7f1d1d;
        border-color: #991b1b;
    }
</style>
@endpush

@section('content')
    @php
        $totalLayanan = $layanan->count();
        $aktifCount = $layanan->where('is_active', true)->count();
        $nonaktifCount = $totalLayanan - $aktifCount;
    @endphp
    <div class="container-fluid py-4 layanan-page">
        @if(session('error'))
            <div class="alert alert-danger border d-flex align-items-center py-2 px-3 rounded-3 mb-3 small">
                <i class="fas fa-circle-exclamation me-2"></i>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        <div class="row mb-4 align-items-end">
            <div class="col-md-7">
                <h4 class="fw-bold mb-1" style="color: #0f172a; letter-spacing: -0.015em;">Daftar Layanan (Self Service)</h4>
                <p class="small mb-0" style="color: #475569;">Kelola daftar dan status tayang layanan di halaman depan aplikasi.</p>
                <div class="layanan-summary" aria-live="polite">
                    <span>Total <strong id="count-total">{{ $totalLayanan }}</strong></span>
                    <span aria-hidden="true">&middot;</span>
                    <span>Aktif <strong id="count-active">{{ $aktifCount }}</strong></span>
                    <span aria-hidden="true">&middot;</span>
                    <span>Nonaktif <strong id="count-inactive">{{ $nonaktifCount }}</strong></span>
                </div>
            </div>
            <div class="col-md-5 text-md-end mt-3 mt-md-0">
                <a href="{{ route('kecamatan.pelayanan.layanan.create') }}" class="layanan-btn-primary">
                    <i class="fas fa-plus" style="font-size: 0.75rem;"></i>
                    <span>Tambah Layanan Baru</span>
                </a>
            </div>
        </div>

        <div class="layanan-card">
            <div class="table-responsive">
                <table class="table layanan-table align-middle">
                    <thead>
                        <tr>
                            <th class="ps-4" style="width: 76px;">Urutan</th>
                            <th>Ikon &amp; Nama Layanan</th>
                            <th>Persyaratan</th>
                            <th style="width: 130px;">Estimasi</th>
                            <th style="width: 100px;">Populer</th>
                            <th style="width: 144px;">Status</th>
                            <th class="pe-4 text-end" style="width: 210px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($layanan as $item)
                            <tr class="{{ $item->is_active ? '' : 'is-inactive' }}" data-row-id="{{ $item->id }}">
                                <td class="ps-4">
                                    <span class="layanan-order">{{ $item->urutan }}</span>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="layanan-icon-box" aria-hidden="true">
                                            <i class="fas {{ $item->ikon }}"></i>
                                        </div>
                                        <div class="layanan-title">{{ $item->nama_layanan }}</div>
                                    </div>
                                </td>
                                <td>
                                    <div class="layanan-desc text-wrap">
                                        {{ Str::limit($item->deskripsi_syarat, 100) }}
                                    </div>
                                </td>
                                <td>
                                    <span class="layanan-meta-tag">
                                        <i class="far fa-clock" style="font-size: 0.7rem;" aria-hidden="true"></i>
                                        {{ $item->estimasi_waktu }}
                                    </span>
                                </td>
                                <td>
                                    @if($item->is_popular)
                                        <span class="layanan-meta-tag layanan-meta-tag--popular">
                                            <i class="fas fa-star" style="font-size: 0.65rem;" aria-hidden="true"></i>
                                            Hero
                                        </span>
                                    @else
                                        <span class="small" style="color: #94a3b8;">&mdash;</span>
                                    @endif
                                </td>
                                <td>
                                    <form action="{{ route('kecamatan.pelayanan.layanan.toggle-status', $item->id) }}"
                                          method="POST"
                                          class="d-inline js-toggle-status-form">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                                role="switch"
                                                aria-checked="{{ $item->is_active ? 'true' : 'false' }}"
                                                aria-label="Ubah status {{ $item->nama_layanan }} (saat ini {{ $item->is_active ? 'Aktif' : 'Nonaktif' }})"
                                                title="{{ $item->is_active ? 'Klik untuk menonaktifkan' : 'Klik untuk mengaktifkan' }}"
                                                class="status-toggle js-status-toggle"
                                                data-id="{{ $item->id }}"
                                                data-name="{{ $item->nama_layanan }}"
                                                data-url="{{ route('kecamatan.pelayanan.layanan.toggle-status', $item->id) }}">
                                            <span class="status-toggle__track" aria-hidden="true">
                                                <span class="status-toggle__thumb"></span>
                                            </span>
                                            <span class="status-toggle__label">{{ $item->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                        </button>
                                    </form>
                                </td>
                                <td class="pe-4 text-end">
                                    <div class="d-inline-flex align-items-center justify-content-end gap-2">
                                        <a href="{{ route('kecamatan.pelayanan.layanan.nodes.index', $item->id) }}"
                                           class="layanan-action-node {{ $item->has_nodes ? 'layanan-action-node--active' : '' }}"
                                           title="Kelola Decision Tree">
                                            <i class="fas fa-sitemap" style="font-size: 0.7rem;" aria-hidden="true"></i>
                                            <span>{{ $item->has_nodes ? 'Node Aktif' : 'Buat Node' }}</span>
                                        </a>
                                        <a href="{{ route('kecamatan.pelayanan.layanan.edit', $item->id) }}"
                                           class="layanan-icon-btn"
                                           title="Edit {{ $item->nama_layanan }}"
                                           aria-label="Edit {{ $item->nama_layanan }}">
                                            <i class="fas fa-pen-to-square" style="font-size: 0.8rem;" aria-hidden="true"></i>
                                        </a>
                                        <form action="{{ route('kecamatan.pelayanan.layanan.destroy', $item->id) }}"
                                              method="POST" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="layanan-icon-btn layanan-icon-btn--danger"
                                                    onclick="return confirm('Hapus layanan {{ addslashes($item->nama_layanan) }}?')"
                                                    title="Hapus {{ $item->nama_layanan }}"
                                                    aria-label="Hapus {{ $item->nama_layanan }}">
                                                <i class="fas fa-trash-can" style="font-size: 0.8rem;" aria-hidden="true"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-5 text-center">
                                    <div style="color: #64748b;">
                                        <i class="fas fa-layer-group fa-2x mb-2" style="opacity: 0.35;" aria-hidden="true"></i>
                                        <p class="mb-0 small">Belum ada daftar layanan yang dibuat.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div id="layananToast" class="layanan-toast" role="status" aria-live="polite" aria-atomic="true"></div>
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const toastEl = document.getElementById('layananToast');
        const activeCountEl = document.getElementById('count-active');
        const inactiveCountEl = document.getElementById('count-inactive');
        let toastTimer = null;

        function showToast(message, isError = false) {
            if (!toastEl) return;
            clearTimeout(toastTimer);
            toastEl.textContent = message;
            toastEl.classList.toggle('is-error', isError);
            toastEl.classList.add('is-visible');
            toastTimer = setTimeout(() => {
                toastEl.classList.remove('is-visible');
            }, 2800);
        }

        function setButtonState(btn, isActive) {
            const name = btn.dataset.name || 'layanan';
            const row = btn.closest('tr');
            const label = btn.querySelector('.status-toggle__label');

            btn.setAttribute('aria-checked', isActive ? 'true' : 'false');
            btn.setAttribute(
                'aria-label',
                `Ubah status ${name} (saat ini ${isActive ? 'Aktif' : 'Nonaktif'})`
            );
            btn.setAttribute(
                'title',
                isActive ? 'Klik untuk menonaktifkan' : 'Klik untuk mengaktifkan'
            );
            if (label) {
                label.textContent = isActive ? 'Aktif' : 'Nonaktif';
            }
            if (row) {
                row.classList.toggle('is-inactive', !isActive);
            }
        }

        function refreshCounters() {
            const buttons = document.querySelectorAll('.js-status-toggle');
            let active = 0;
            buttons.forEach((b) => {
                if (b.getAttribute('aria-checked') === 'true') active++;
            });
            const inactive = buttons.length - active;
            if (activeCountEl) activeCountEl.textContent = String(active);
            if (inactiveCountEl) inactiveCountEl.textContent = String(inactive);
        }

        document.querySelectorAll('.js-toggle-status-form').forEach((form) => {
            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                const btn = form.querySelector('.js-status-toggle');
                if (!btn || btn.disabled) return;

                const prevState = btn.getAttribute('aria-checked') === 'true';
                const nextState = !prevState;
                const url = btn.dataset.url || form.getAttribute('action');

                btn.disabled = true;
                btn.setAttribute('aria-busy', 'true');
                setButtonState(btn, nextState);
                refreshCounters();

                try {
                    const response = await fetch(url, {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({ is_active: nextState }),
                    });

                    if (!response.ok) {
                        throw new Error(`HTTP ${response.status}`);
                    }

                    const payload = await response.json();
                    const confirmed = Boolean(payload.is_active);
                    setButtonState(btn, confirmed);
                    refreshCounters();
                    showToast(payload.message || `Status diperbarui menjadi ${confirmed ? 'Aktif' : 'Nonaktif'}.`);
                } catch (err) {
                    setButtonState(btn, prevState);
                    refreshCounters();
                    showToast('Gagal memperbarui status layanan. Silakan coba lagi.', true);
                } finally {
                    btn.disabled = false;
                    btn.removeAttribute('aria-busy');
                }
            });
        });
    })();
</script>
@endpush
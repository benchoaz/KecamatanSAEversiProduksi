@extends('layouts.kecamatan')

@section('title', 'Manajemen Berita & Informasi')

@section('content')
@php
    $regionLabel = appProfile()?->region_name ?? 'Kecamatan';
@endphp
<div class="container-fluid px-4 py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1" style="color:#0f172a;">Berita &amp; Informasi</h4>
            <p class="small mb-0" style="color:#475569;">Kelola publikasi berita web, galeri multi-foto, video 9:16, dan distribusi medsos {{ $regionLabel }}.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($activeTab === 'news')
                <button type="button" class="btn btn-outline-secondary btn-sm rounded-3 px-3 fw-semibold"
                        data-bs-toggle="collapse" data-bs-target="#beritaOperatorGuide" aria-expanded="false">
                    <i class="fas fa-book-open me-1"></i> Panduan
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm rounded-3 px-3 fw-semibold"
                        onclick="window.openAudioLibraryModal && window.openAudioLibraryModal()">
                    <i class="fas fa-music me-1"></i> Pustaka Musik &amp; Suara
                </button>
                <form action="{{ route('kecamatan.berita.sync-desa') }}" method="POST"
                    onsubmit="const b=this.querySelector('button'); b.disabled=true; b.innerHTML='<i class=\'fas fa-spinner fa-spin me-1\'></i> Menarik...';">
                    @csrf
                    <button type="submit" class="btn btn-outline-success btn-sm px-3 rounded-3 fw-semibold">
                        <i class="fas fa-sync-alt me-1"></i> Tarik Berita {{ $desaCount }} Desa
                    </button>
                </form>
                <form action="{{ route('kecamatan.berita.weekly-roundup') }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-outline-secondary btn-sm px-3 rounded-3 fw-semibold" title="Buat draf 3 Kabar Utama minggu ini">
                        <i class="fas fa-layer-group me-1"></i> Rekap Mingguan
                    </button>
                </form>
                <a href="{{ route('kecamatan.berita.targets.index') }}" class="btn btn-outline-secondary btn-sm px-3 rounded-3 fw-semibold">
                    <i class="fas fa-globe me-1"></i> Target Website
                </a>
                <a href="{{ route('kecamatan.berita.create') }}" class="btn btn-sm text-white px-3 rounded-3 fw-semibold" style="background:#0f5c4d;">
                    <i class="fas fa-plus me-1"></i> Buat Berita Baru
                </a>
            @else
                <a href="{{ route('kecamatan.berita.banners.create') }}" class="btn btn-sm text-white px-3 rounded-3 fw-semibold" style="background:#0f5c4d;">
                    <i class="fas fa-image me-1"></i> Tambah Banner Iklan
                </a>
            @endif
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success border rounded-3 small mb-3" style="border-color:#bbf7d0;">
            <i class="fas fa-check-circle me-2"></i> {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger border rounded-3 small mb-3">
            <i class="fas fa-exclamation-triangle me-2"></i> {{ session('error') }}
        </div>
    @endif

    @if($activeTab === 'news')
        @include('kecamatan.partials.social_studio._operator-guide-panel', ['guideId' => 'beritaOperatorGuide', 'guideContext' => 'berita'])
    @endif

    {{-- Tab Utama + Filter Ringkas --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <ul class="nav nav-pills gap-1">
            <li class="nav-item">
                <a class="nav-link rounded-pill px-3 py-1 small fw-semibold {{ $activeTab === 'news' ? 'text-white' : 'text-secondary border bg-white' }}"
                   style="{{ $activeTab === 'news' ? 'background:#0f5c4d;' : 'border-color:#e2e8f0;' }}"
                   href="{{ route('kecamatan.berita.index', ['tab' => 'news']) }}">
                    <i class="fas fa-newspaper me-1"></i> Daftar Berita
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link rounded-pill px-3 py-1 small fw-semibold {{ $activeTab === 'banners' ? 'text-white' : 'text-secondary border bg-white' }}"
                   style="{{ $activeTab === 'banners' ? 'background:#0f5c4d;' : 'border-color:#e2e8f0;' }}"
                   href="{{ route('kecamatan.berita.index', ['tab' => 'banners']) }}">
                    <i class="fas fa-ad me-1"></i> Banner Iklan
                </a>
            </li>
        </ul>

        @if($activeTab === 'news')
            <form method="GET" action="{{ route('kecamatan.berita.index') }}" class="d-flex flex-wrap align-items-center gap-2">
                <input type="hidden" name="tab" value="news">
                <select name="source" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                    <option value="all" {{ $sourceFilter === 'all' ? 'selected' : '' }}>Semua Sumber</option>
                    <option value="kecamatan" {{ $sourceFilter === 'kecamatan' ? 'selected' : '' }}>Internal Kecamatan</option>
                    <option value="desa" {{ $sourceFilter === 'desa' ? 'selected' : '' }}>Warta Desa</option>
                </select>
                <select name="status" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                    <option value="all" {{ ($statusFilter ?? 'all') === 'all' ? 'selected' : '' }}>Semua Status</option>
                    <option value="published" {{ ($statusFilter ?? '') === 'published' ? 'selected' : '' }}>Published</option>
                    <option value="scheduled" {{ ($statusFilter ?? '') === 'scheduled' ? 'selected' : '' }}>Dijadwalkan</option>
                    <option value="draft" {{ ($statusFilter ?? '') === 'draft' ? 'selected' : '' }}>Draft</option>
                </select>
                <select name="kategori" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                    <option value="">Semua Kategori</option>
                    @foreach(['Pemerintahan', 'Pembangunan', 'Ekonomi', 'Sosial', 'Kesehatan', 'Pendidikan', 'Umum'] as $cat)
                        <option value="{{ $cat }}" {{ ($kategoriFilter ?? '') === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                    @endforeach
                </select>
                <div class="input-group input-group-sm" style="width:200px;">
                    <input type="search" name="q" value="{{ $search ?? '' }}" class="form-control" placeholder="Cari judul berita...">
                    <button type="submit" class="btn btn-outline-secondary"><i class="fas fa-search"></i></button>
                </div>
            </form>
        @endif
    </div>

    @if($activeTab === 'news' && ! empty($combinedChannelStats))
        <div class="row g-2 mb-3">
            @foreach($combinedChannelStats as $ch)
                <div class="col-6 col-lg-3">
                    <div class="bg-white border rounded-3 px-3 py-2 d-flex justify-content-between align-items-center" style="border-color:#e2e8f0;">
                        <div>
                            <div class="small fw-semibold" style="color:#334155;"><i class="{{ $ch['icon'] }} me-1" style="color:{{ $ch['color'] }};"></i>{{ $ch['label'] }}</div>
                            <div class="text-muted" style="font-size:0.68rem;font-variant-numeric:tabular-nums;">Berita {{ $ch['berita_clicks'] }} · UMKM {{ $ch['umkm_clicks'] }}</div>
                        </div>
                        <div class="fw-bold fs-5" style="color:#0f172a;font-variant-numeric:tabular-nums;">{{ $ch['total_clicks'] }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="card border rounded-4 bg-white" style="border-color:#e2e8f0;">
        <div class="card-body p-0">
            @if($activeTab === 'news')
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead style="background:#f8fafc;">
                            <tr class="small fw-semibold" style="color:#475569;">
                                <th class="px-4 py-3" style="width:48px;">No</th>
                                <th class="px-3 py-3">Berita</th>
                                <th class="px-3 py-3">Media &amp; Medsos</th>
                                <th class="px-3 py-3">Sumber / Kategori</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Tanggal</th>
                                <th class="px-4 py-3 text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($berita as $item)
                                @php
                                    $logs = $item->distributionLogs ?? collect();
                                    $hasVid = ! empty($item->social_video_path) || $item->latestVideoRender?->status === 'ready';
                                    $photoCnt = (is_array($item->gallery_images) ? count($item->gallery_images) : 0) + ($item->thumbnail ? 1 : 0);
                                    $stClass = match($item->status) {
                                        'published' => 'background:#dcfce7;color:#166534;',
                                        'scheduled' => 'background:#dbeafe;color:#1e40af;',
                                        default => 'background:#fef3c7;color:#92400e;',
                                    };
                                    $stText = match($item->status) {
                                        'published' => 'Published',
                                        'scheduled' => 'Dijadwalkan',
                                        default => 'Draft',
                                    };
                                @endphp
                                <tr style="border-left:3px solid {{ $item->desa_id ? '#0f766e' : '#0f5c4d' }};">
                                    <td class="px-4 py-3 small" style="color:#475569;font-variant-numeric:tabular-nums;">
                                        {{ ($berita->currentPage() - 1) * $berita->perPage() + $loop->iteration }}
                                    </td>
                                    <td class="px-3 py-3">
                                        <div class="d-flex align-items-center gap-3">
                                            @if($item->thumbnail)
                                                <img src="{{ $item->thumbnail_url }}" class="rounded-2 object-cover flex-shrink-0" width="60" height="40" alt="">
                                            @else
                                                <div class="rounded-2 d-flex align-items-center justify-content-center flex-shrink-0" style="width:60px;height:40px;background:#f1f5f9;">
                                                    <i class="fas fa-image text-secondary opacity-50"></i>
                                                </div>
                                            @endif
                                            <div style="min-width:0;">
                                                <div class="fw-semibold text-truncate" style="max-width:260px;color:#0f172a;">{{ $item->judul }}</div>
                                                <div class="small" style="color:#64748b;font-size:0.72rem;font-variant-numeric:tabular-nums;">
                                                    {{ number_format($item->view_count) }} views
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-3 py-3">
                                        <div class="d-flex flex-wrap gap-1 align-items-center">
                                            @if($hasVid)
                                                <span class="badge border" style="background:#eef6f4;color:#0f5c4d;border-color:#cce3dd;font-size:0.68rem;">Video 9:16</span>
                                            @elseif($photoCnt >= 2)
                                                <span class="badge bg-light text-dark border" style="font-size:0.68rem;font-variant-numeric:tabular-nums;">{{ $photoCnt }} Foto</span>
                                            @endif
                                            @foreach($logs->take(3) as $lg)
                                                @php
                                                    $pTag = str_starts_with(strtoupper((string)$lg->target_name_snapshot), 'FACEBOOK') ? 'FB'
                                                        : (str_starts_with(strtoupper((string)$lg->target_name_snapshot), 'INSTAGRAM') ? 'IG'
                                                        : (str_starts_with(strtoupper((string)$lg->target_name_snapshot), 'TIKTOK') ? 'TT' : 'WEB'));
                                                    $ok = $lg->status === 'published';
                                                @endphp
                                                <span class="badge" style="font-size:0.66rem;background:{{ $ok ? '#dcfce7' : ($lg->status === 'failed' ? '#fef2f2' : '#f1f5f9') }};color:{{ $ok ? '#166534' : ($lg->status === 'failed' ? '#991b1b' : '#475569') }};">{{ $pTag }}</span>
                                            @endforeach
                                            @if(! $hasVid && $photoCnt < 2 && $logs->isEmpty())
                                                <span class="small text-muted" style="font-size:0.72rem;">—</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-3 py-3">
                                        <div class="small fw-semibold" style="color:#0f172a;font-size:0.74rem;">
                                            {{ $item->desa_id ? 'Desa '.$item->desa?->nama_desa : 'Kecamatan' }}
                                        </div>
                                        <div class="text-muted" style="font-size:0.7rem;">{{ $item->kategori }}</div>
                                    </td>
                                    <td class="px-3 py-3">
                                        <form action="{{ route('kecamatan.berita.toggle-status', $item->id) }}" method="POST">
                                            @csrf @method('PATCH')
                                            <button type="submit" class="border-0 bg-transparent p-0">
                                                <span class="badge rounded-pill px-2 py-1 fw-semibold" style="{{ $stClass }}font-size:0.7rem;">{{ $stText }}</span>
                                            </button>
                                        </form>
                                        @if($item->status === 'scheduled' && $item->scheduled_at)
                                            <div class="text-muted mt-1" style="font-size:0.68rem;font-variant-numeric:tabular-nums;">{{ $item->scheduled_at->format('d/m H:i') }}</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 small" style="color:#475569;font-variant-numeric:tabular-nums;">
                                        <div class="fw-semibold" style="color:#0f172a;font-size:0.76rem;">{{ $item->published_at ? $item->published_at->isoFormat('D MMM YYYY') : '-' }}</div>
                                        <div class="text-muted" style="font-size:0.69rem;">{{ $item->author->nama_lengkap ?? 'System' }}</div>
                                    </td>
                                    <td class="px-4 py-3 text-end">
                                        <div class="d-inline-flex gap-1 align-items-center">
                                            <button type="button" class="btn btn-sm btn-outline-success rounded-2 py-1 px-2 fw-semibold" style="font-size:0.72rem;"
                                                    onclick="window.openUnifiedVideoStudio('berita', {{ $item->id }})" title="Buka Studio Video & Audio 9:16">
                                                <i class="fas fa-film me-1"></i>Studio
                                            </button>
                                            <a href="{{ route('kecamatan.berita.edit', $item->id) }}" class="btn btn-sm btn-light border rounded-2 py-1 px-2" title="Edit Berita">
                                                <i class="fas fa-edit text-secondary"></i>
                                            </a>
                                            <div class="dropdown">
                                                <button type="button" class="btn btn-sm btn-light border rounded-2 py-1 px-2" data-bs-toggle="dropdown" aria-expanded="false">
                                                    <i class="fas fa-ellipsis-v text-secondary"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end shadow-sm small">
                                                    <li><a class="dropdown-item" href="{{ route('public.berita.show', $item->slug) }}" target="_blank"><i class="fas fa-external-link-alt me-2 text-muted"></i>Preview Publik</a></li>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li>
                                                        <form action="{{ route('kecamatan.berita.destroy', $item->id) }}" method="POST" onsubmit="return confirm('Arsipkan berita ini?')">
                                                            @csrf @method('DELETE')
                                                            <button type="submit" class="dropdown-item text-danger"><i class="fas fa-archive me-2"></i>Arsipkan</button>
                                                        </form>
                                                    </li>
                                                </ul>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="py-5 text-center text-muted small">
                                        <i class="fas fa-newspaper fa-2x mb-2 opacity-25 d-block"></i>
                                        Tidak ada berita yang cocok dengan filter saat ini.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead style="background:#f8fafc;">
                            <tr class="small fw-semibold" style="color:#475569;">
                                <th class="px-4 py-3" style="width:50px;">No</th>
                                <th class="px-3 py-3">Banner</th>
                                <th class="px-3 py-3">Posisi Slot</th>
                                <th class="px-3 py-3">Tautan</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Prioritas</th>
                                <th class="px-4 py-3 text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($banners as $banner)
                                <tr>
                                    <td class="px-4 py-3 small">{{ $loop->iteration }}</td>
                                    <td class="px-3 py-3">
                                        <div class="d-flex align-items-center gap-3">
                                            <img src="{{ $banner->image_url }}" class="rounded-2 object-cover" width="120" height="40" alt="{{ $banner->title }}">
                                            <span class="fw-semibold" style="color:#0f172a;">{{ $banner->title }}</span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-3"><span class="badge bg-light text-dark border rounded-pill px-2">{{ $banner->position_label }}</span></td>
                                    <td class="px-3 py-3 small">
                                        @if($banner->safe_link_url)
                                            <a href="{{ $banner->safe_link_url }}" target="_blank" rel="noopener noreferrer">{{ Str::limit($banner->safe_link_url, 40) }}</a>
                                        @else
                                            <span class="text-muted">Tidak ada tautan</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3">
                                        <form action="{{ route('kecamatan.berita.banners.toggle-status', $banner->id) }}" method="POST">
                                            @csrf @method('PATCH')
                                            <button type="submit" class="border-0 bg-transparent p-0">
                                                <span class="badge rounded-pill px-2" style="background:{{ $banner->is_active ? '#dcfce7;color:#166534;' : '#f1f5f9;color:#475569;' }}">{{ $banner->is_active ? 'Aktif' : 'Non-Aktif' }}</span>
                                            </button>
                                        </form>
                                    </td>
                                    <td class="px-3 py-3"><span class="badge bg-light text-dark border" style="font-variant-numeric:tabular-nums;">{{ $banner->priority }}</span></td>
                                    <td class="px-4 py-3 text-end">
                                        <a href="{{ route('kecamatan.berita.banners.edit', $banner->id) }}" class="btn btn-sm btn-light border"><i class="fas fa-edit"></i></a>
                                        <form action="{{ route('kecamatan.berita.banners.destroy', $banner->id) }}" method="POST" onsubmit="return confirm('Hapus banner ini selamanya?')" class="d-inline">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-light border text-danger"><i class="fas fa-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="py-5 text-center text-muted small">Belum ada banner iklan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @if($activeTab === 'news' && $berita->hasPages())
            <div class="card-footer bg-white border-top px-4 py-3" style="border-color:#e2e8f0;">{{ $berita->links() }}</div>
        @endif
    </div>
</div>
@endsection

@section('modal')
    @include('kecamatan.partials.social_studio._video-studio-modal')
    @include('kecamatan.partials.social_studio._audio-library-modal')
@endsection

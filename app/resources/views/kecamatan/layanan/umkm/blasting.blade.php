@extends('layouts.kecamatan')

@section('title', 'Media Sosial Product Blasting UMKM')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h1 class="fw-bold fs-3 text-slate-900 mb-1">Media Sosial Product Blasting UMKM</h1>
            <p class="text-slate-500 small mb-0">Promosi bergiliran 17 desa ke <strong>Facebook, Instagram, TikTok, dan WhatsApp</strong> dengan AI copywriter terisolasi, poster otomatis (1:1 &amp; 9:16), dan pelacak klik WA.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('kecamatan.umkm.index') }}" class="btn btn-outline-secondary btn-sm rounded-3 px-3">
                <i class="fas fa-store me-1"></i> Etalase UMKM
            </a>
            <form action="{{ route('kecamatan.umkm.blasting.generate') }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-sm text-white fw-semibold rounded-3 px-3" style="background:#0f5c4d;">
                    <i class="fas fa-magic me-1"></i> Auto-Buat Draf (Giliran Adil)
                </button>
            </form>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger border-0 rounded-3 shadow-sm small mb-3">
            <ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    {{-- 4 KPI Cards --}}
    <div class="row g-3 mb-4">
        @foreach([
            ['label' => 'Antrean Giliran Adil', 'value' => $stats['ready_queue'], 'sub' => 'UMKM siap dipromosikan', 'accent' => '#0f5c4d'],
            ['label' => 'Tayang Bulan Ini', 'value' => $stats['published_month'], 'sub' => 'Kampanye terpublikasi', 'accent' => '#1d4ed8'],
            ['label' => 'Total Klik Produk', 'value' => $stats['total_views'], 'sub' => 'Dari link UTM medsos/WA', 'accent' => '#0f766e'],
            ['label' => 'Klik Beli via WA', 'value' => $stats['total_wa_clicks'], 'sub' => 'Prospek langsung penjual', 'accent' => '#b45309'],
        ] as $kpi)
            <div class="col-6 col-lg-3">
                <div class="bg-white border rounded-3 p-3 h-100" style="border-color:#e2e8f0;border-left:3px solid {{ $kpi['accent'] }};">
                    <div class="text-slate-500 small fw-semibold">{{ $kpi['label'] }}</div>
                    <div class="fs-3 fw-bold text-slate-900 my-1">{{ $kpi['value'] }}</div>
                    <div class="text-slate-500" style="font-size:0.74rem;">{{ $kpi['sub'] }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-4">
        {{-- Left Column: Manual Pick + Isolated AI Settings --}}
        <div class="col-lg-4">
            <div class="card border shadow-sm rounded-4 mb-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4">
                    <h6 class="fw-bold text-slate-800 mb-0"><i class="fas fa-plus-circle me-2" style="color:#0f5c4d;"></i>Buat Draf Kampanye</h6>
                </div>
                <div class="card-body p-4">
                    <form action="{{ route('kecamatan.umkm.blasting.generate') }}" method="POST">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-slate-700">Pilih UMKM</label>
                            <select name="umkm_id" class="form-select">
                                <option value="">— Otomatis Giliran Adil Berikutnya —</option>
                                @foreach($allUmkms as $u)
                                    <option value="{{ $u->id }}">{{ $u->nama_usaha }} (Desa {{ $u->desa }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-slate-700 d-block">Target Platform</label>
                            <div class="d-flex flex-wrap gap-3 small">
                                <label class="form-check-label"><input type="checkbox" name="platforms[]" value="facebook" class="form-check-input me-1" checked>Facebook</label>
                                <label class="form-check-label"><input type="checkbox" name="platforms[]" value="instagram" class="form-check-input me-1" checked>Instagram</label>
                                <label class="form-check-label"><input type="checkbox" name="platforms[]" value="tiktok" class="form-check-input me-1" checked>TikTok</label>
                                <label class="form-check-label"><input type="checkbox" name="platforms[]" value="whatsapp_group" class="form-check-input me-1">Grup Pasar WA</label>
                            </div>
                        </div>
                        <button type="submit" class="btn w-100 text-white fw-semibold rounded-3" style="background:#0f5c4d;">
                            <i class="fas fa-palette me-1"></i> Generate Poster &amp; Caption AI
                        </button>
                    </form>
                </div>
            </div>

            {{-- Isolated UMKM Marketing AI Panel --}}
            <div class="card border shadow-sm rounded-4 mb-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold text-slate-800 mb-0"><i class="fas fa-key me-2 text-primary"></i>AI Promosi UMKM (Terisolasi)</h6>
                    <span class="badge" style="background:{{ $profile?->is_umkm_ai_active ? '#dcfce7' : '#f1f5f9' }};color:{{ $profile?->is_umkm_ai_active ? '#166534' : '#475569' }};">
                        {{ $profile?->is_umkm_ai_active ? 'AI Aktif' : 'Mode Template' }}
                    </span>
                </div>
                <div class="card-body p-4">
                    <div class="p-2 rounded-3 small mb-3" style="background:#f8fafc;border:1px solid #e2e8f0;color:#475569;font-size:0.75rem;">
                        API key di bawah <strong>wajib terpisah</strong> dari AI Bot WhatsApp dan AI Pemeriksa Dokumen. Bila nonaktif/limit, sistem otomatis memakai template lokal anti-slop.
                    </div>
                    <form action="{{ route('kecamatan.umkm.blasting.settings.update') }}" method="POST">
                        @csrf @method('PUT')
                        <div class="form-check form-switch mb-3">
                            <input type="checkbox" class="form-check-input" id="is_umkm_ai_active" name="is_umkm_ai_active" value="1" {{ $profile?->is_umkm_ai_active ? 'checked' : '' }}>
                            <label class="form-check-label small fw-semibold" for="is_umkm_ai_active">Aktifkan AI Copywriter Khusus</label>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Provider AI</label>
                            <select name="umkm_ai_provider" class="form-select form-select-sm">
                                <option value="gemini" {{ ($profile?->umkm_ai_provider ?? 'gemini') === 'gemini' ? 'selected' : '' }}>Google Gemini (2.5 Flash)</option>
                                <option value="openai" {{ ($profile?->umkm_ai_provider ?? '') === 'openai' ? 'selected' : '' }}>OpenAI (GPT-4o mini)</option>
                                <option value="deepseek" {{ ($profile?->umkm_ai_provider ?? '') === 'deepseek' ? 'selected' : '' }}>DeepSeek Chat</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">API Key Khusus Promosi UMKM</label>
                            <input type="password" name="umkm_ai_key" class="form-control form-control-sm" placeholder="{{ !empty($profile?->umkm_ai_key) ? '•••••••• (tersimpan, isi untuk ganti)' : 'Masukkan API key baru terpisah...' }}">
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Cooldown (Hari)</label>
                                <input type="number" min="1" max="60" name="umkm_blast_cooldown_days" value="{{ $profile?->umkm_blast_cooldown_days ?? 7 }}" class="form-control form-control-sm">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">WA Admin Humas</label>
                                <input type="text" name="umkm_blast_admin_wa" value="{{ $profile?->umkm_blast_admin_wa }}" class="form-control form-control-sm" placeholder="0812xxxx">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-outline-primary btn-sm w-100 fw-semibold rounded-3">
                            <i class="fas fa-save me-1"></i> Simpan Pengaturan AI &amp; Rotasi
                        </button>
                    </form>
                </div>
            </div>

            {{-- Fair-Rotation Preview --}}
            <div class="card border shadow-sm rounded-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4">
                    <h6 class="fw-bold text-slate-800 mb-0">Urutan Giliran Adil Berikutnya</h6>
                </div>
                <div class="list-group list-group-flush small">
                    @forelse($candidates->take(5) as $idx => $cand)
                        <div class="list-group-item d-flex justify-content-between align-items-center py-2 px-4">
                            <div>
                                <div class="fw-semibold text-slate-800">{{ $idx + 1 }}. {{ $cand->nama_usaha }}</div>
                                <div class="text-slate-500" style="font-size:0.74rem;">Desa {{ $cand->desa }} · {{ $cand->jenis_usaha }}</div>
                            </div>
                            <span class="badge bg-light text-slate-700 border">{{ $cand->blast_count }}× tayang</span>
                        </div>
                    @empty
                        <div class="p-3 text-center text-slate-500 small">Semua UMKM sedang dalam masa cooldown rotasi.</div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- Right Column: Campaigns Studio --}}
        <div class="col-lg-8">
            <div class="card border shadow-sm rounded-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold text-slate-800 mb-0">Daftar Kampanye &amp; Studio Preview (FB / IG / TikTok)</h6>
                    <span class="small text-slate-500">TikTok Fase 1: Paket 1-Klik WA Admin (tanpa tunggu audit)</span>
                </div>
                <div class="card-body p-3">
                    @forelse($campaigns as $camp)
                        @php
                            $caps = $camp->captions ?? [];
                            $sqUrl = $camp->poster_square_path ? asset('storage/'.$camp->poster_square_path) : null;
                            $vtUrl = $camp->poster_vertical_path ? asset('storage/'.$camp->poster_vertical_path) : null;
                            $statusBadge = match($camp->status) {
                                'published' => ['#dcfce7', '#166534', 'Tayang'],
                                'ready_manual' => ['#dbeafe', '#1e40af', 'Siap Posting (WA)'],
                                'scheduled' => ['#fef3c7', '#92400e', 'Dijadwalkan'],
                                default => ['#f1f5f9', '#334155', 'Draf'],
                            };
                        @endphp
                        <div class="border rounded-4 p-3 mb-3 bg-white" style="border-color:#e2e8f0;">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                                <div>
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <span class="fw-bold text-slate-900">{{ $camp->title }}</span>
                                        <span class="badge" style="background:{{ $statusBadge[0] }};color:{{ $statusBadge[1] }};">{{ $statusBadge[2] }}</span>
                                        <span class="badge bg-light text-slate-600 border">{{ $camp->ai_source ?: 'template' }}</span>
                                    </div>
                                    <div class="text-slate-500 small mt-1">
                                        Desa {{ $camp->umkm?->desa ?? '-' }} ·
                                        <i class="fas fa-eye ms-1 me-1"></i>{{ $camp->view_clicks_count }} klik ·
                                        <i class="fab fa-whatsapp ms-1 me-1 text-success"></i>{{ $camp->wa_clicks_count }} klik beli
                                        @if($camp->umkm?->slug)
                                            · <a href="{{ route('umkm.smart_link', ['slug' => $camp->umkm->slug, 'c' => $camp->id, 'src' => 'tiktok']) }}" target="_blank" class="text-decoration-none">Preview Landing</a>
                                        @endif
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-1">
                                    <form action="{{ route('kecamatan.umkm.blasting.regenerate', $camp->id) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-secondary btn-sm rounded-3" title="Regenerasi AI & Poster"><i class="fas fa-sync-alt"></i></button>
                                    </form>
                                    <form action="{{ route('kecamatan.umkm.blasting.send-wa-pack', $camp->id) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn btn-success btn-sm rounded-3"><i class="fab fa-whatsapp me-1"></i>Kirim Paket WA</button>
                                    </form>
                                    @if($camp->status !== 'published')
                                        <form action="{{ route('kecamatan.umkm.blasting.mark-published', $camp->id) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-primary btn-sm rounded-3">Tandai Tayang</button>
                                        </form>
                                    @endif
                                    <form action="{{ route('kecamatan.umkm.blasting.destroy', $camp->id) }}" method="POST" onsubmit="return confirm('Hapus kampanye ini beserta posternya?')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm rounded-3"><i class="fas fa-trash"></i></button>
                                    </form>
                                </div>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-4">
                                    <div class="row g-2 align-items-start">
                                        @if($sqUrl)
                                            <div class="col-7">
                                                <a href="{{ $sqUrl }}" download class="d-block border rounded-3 overflow-hidden text-decoration-none" title="Download Poster 1:1 (FB/IG)">
                                                    <img src="{{ $sqUrl }}" class="w-100 d-block" style="aspect-ratio:1/1;object-fit:contain;background:#f8fafc;" alt="Poster 1:1">
                                                    <div class="text-center bg-light py-1 text-slate-700 fw-semibold" style="font-size:0.7rem;">1:1 FB/IG</div>
                                                </a>
                                            </div>
                                        @endif
                                        @if($vtUrl)
                                            <div class="col-5">
                                                <a href="{{ $vtUrl }}" download class="d-block border rounded-3 overflow-hidden text-decoration-none" title="Download Poster 9:16 (TikTok/Story)">
                                                    <img src="{{ $vtUrl }}" class="w-100 d-block" style="aspect-ratio:9/16;object-fit:contain;background:#f8fafc;" alt="Poster 9:16">
                                                    <div class="text-center bg-light py-1 text-slate-700 fw-semibold" style="font-size:0.7rem;">9:16 TikTok</div>
                                                </a>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                                <div class="col-md-8">
                                    <form action="{{ route('kecamatan.umkm.blasting.update', $camp->id) }}" method="POST">
                                        @csrf @method('PUT')
                                        <ul class="nav nav-tabs nav-tabs-sm mb-2 small" role="tablist">
                                            <li class="nav-item"><button class="nav-link active py-1 px-2" data-bs-toggle="tab" data-bs-target="#tab-fb-{{ $camp->id }}" type="button">Facebook</button></li>
                                            <li class="nav-item"><button class="nav-link py-1 px-2" data-bs-toggle="tab" data-bs-target="#tab-ig-{{ $camp->id }}" type="button">Instagram</button></li>
                                            <li class="nav-item"><button class="nav-link py-1 px-2" data-bs-toggle="tab" data-bs-target="#tab-tt-{{ $camp->id }}" type="button">TikTok &amp; Skrip</button></li>
                                        </ul>
                                        <div class="tab-content">
                                            <div class="tab-pane fade show active" id="tab-fb-{{ $camp->id }}">
                                                <textarea name="caption_facebook" rows="4" class="form-control form-control-sm small">{{ $caps['facebook'] ?? '' }}</textarea>
                                            </div>
                                            <div class="tab-pane fade" id="tab-ig-{{ $camp->id }}">
                                                <textarea name="caption_instagram" rows="4" class="form-control form-control-sm small">{{ $caps['instagram'] ?? '' }}</textarea>
                                            </div>
                                            <div class="tab-pane fade" id="tab-tt-{{ $camp->id }}">
                                                <textarea name="caption_tiktok" rows="2" class="form-control form-control-sm small mb-2">{{ $caps['tiktok'] ?? '' }}</textarea>
                                                <textarea name="tiktok_video_script" rows="3" class="form-control form-control-sm small" placeholder="Skrip video 15 detik...">{{ $camp->tiktok_video_script }}</textarea>
                                            </div>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center gap-2 mt-2">
                                            <input type="datetime-local" name="scheduled_at" value="{{ $camp->scheduled_at?->format('Y-m-d\TH:i') }}" class="form-control form-control-sm" style="max-width:210px;">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary rounded-3 px-3">Simpan Caption/Jadwal</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="text-center py-5 text-slate-500">
                            <i class="fas fa-bullhorn fa-2x mb-2 opacity-50"></i>
                            <p class="small mb-2">Belum ada kampanye blasting UMKM.</p>
                            <p class="small text-slate-400">Klik <strong>Auto-Buat Draf (Giliran Adil)</strong> di kanan atas untuk langsung membuat poster 1:1 / 9:16 dan caption siap tayang.</p>
                        </div>
                    @endforelse
                </div>
                @if($campaigns->hasPages())
                    <div class="card-footer bg-white">{{ $campaigns->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

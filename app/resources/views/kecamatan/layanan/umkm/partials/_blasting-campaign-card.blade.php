{{-- Kartu Kampanye Ringkas: maks 3 badge utama + strip status kanal + 3 aksi utama (Civic Editorial Crisp) --}}
@php
    $caps = $camp->captions ?? [];
    $cacheVer = $camp->updated_at?->timestamp ?? time();
    $sqUrl = $camp->poster_square_path ? asset('storage/'.$camp->poster_square_path).'?v='.$cacheVer : null;
    $vtUrl = $camp->poster_vertical_path ? asset('storage/'.$camp->poster_vertical_path).'?v='.$cacheVer : null;
    $hasManualPending = $camp->targets->contains(fn ($t) => $t->status === 'manual_takedown_required');
    $statusBadge = match($camp->status) {
        'published' => ['#dcfce7', '#166534', 'Tayang'],
        'ready_manual' => ['#dbeafe', '#1e40af', 'Siap Posting'],
        'scheduled' => ['#fef3c7', '#92400e', 'Dijadwalkan'],
        'withdrawn' => $hasManualPending ? ['#fef2f2', '#991b1b', 'Perlu Hapus Manual'] : ['#f1f5f9', '#475569', 'Ditarik'],
        'cancelled' => ['#f1f5f9', '#64748b', 'Dibatalkan'],
        default => ['#f1f5f9', '#334155', 'Draf'],
    };
    $displayTitle = (string) $camp->title;
    if (str_contains($displayTitle, ' — ')) {
        [$tL, $tR] = explode(' — ', $displayTitle, 2);
        if (mb_strtolower(trim($tL)) === mb_strtolower(trim($tR))) {
            $displayTitle = trim($tL);
        }
    }
    $formatLabel = $camp->social_video_path ? 'Video 9:16' : (is_array($caps['_carousel_slides'] ?? null) && count($caps['_carousel_slides']) >= 2 ? 'Carousel' : 'Foto');
    $rawAiSrc = (string) ($camp->ai_source ?? '');
    $copyLabel = str_starts_with($rawAiSrc, 'umkm_ai:') ? 'Copy AI' : 'Template';
    $targetsByPlatform = $camp->targets->keyBy('platform');
@endphp

<div class="border rounded-4 p-3 mb-3 bg-white" style="border-color:#e2e8f0;">
    {{-- Header: Judul + Maks 3 Badge + 3 Tombol Aksi Utama --}}
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="fw-bold" style="color:#0f172a;">{{ $displayTitle }}</span>
                <span class="badge" style="background:{{ $statusBadge[0] }};color:{{ $statusBadge[1] }};font-size:0.7rem;">{{ $statusBadge[2] }}</span>
                <span class="badge border" style="background:#eef6f4;color:#0f5c4d;border-color:#cce3dd;font-size:0.7rem;">{{ $formatLabel }}</span>
                <span class="badge bg-light text-secondary border" style="font-size:0.7rem;">{{ $copyLabel }}</span>
            </div>
            <div class="small mt-1 d-flex flex-wrap gap-2" style="color:#64748b;font-variant-numeric:tabular-nums;">
                <span>Desa {{ $camp->umkm?->desa ?? '-' }}</span>
                <span>· <i class="fas fa-eye me-1"></i>{{ $camp->view_clicks_count }}</span>
                <span>· <i class="fab fa-whatsapp me-1 text-success"></i>{{ $camp->wa_clicks_count }}</span>
                @if($camp->scheduled_at && $camp->status === 'scheduled')
                    <span class="fw-semibold" style="color:#92400e;">· {{ $camp->scheduled_at->format('d M H:i') }}</span>
                @endif
            </div>
        </div>

        {{-- 3 Tombol Aksi Utama yang Jelas --}}
        <div class="d-flex flex-wrap gap-1 align-items-center">
            @if(! in_array($camp->status, ['withdrawn', 'cancelled'], true))
                <button type="button" class="btn btn-sm text-white rounded-3 fw-semibold px-3" style="background:#0f5c4d;font-size:0.75rem;"
                        onclick="window.openUnifiedVideoStudio('umkm', {{ $camp->id }})">
                    <i class="fas fa-film me-1"></i>Studio Media &amp; Audio
                </button>

                <div class="btn-group btn-group-sm">
                    <form action="{{ route('kecamatan.umkm.blasting.publish-meta', $camp->id) }}" method="POST" onsubmit="return confirm('Publikasikan ke Facebook & Instagram aktif?')" class="d-inline">
                        @csrf
                        <input type="hidden" name="platform" value="all">
                        <button type="submit" class="btn btn-outline-primary btn-sm rounded-start-3 fw-semibold" style="font-size:0.75rem;">
                            <i class="fas fa-paper-plane me-1"></i>Tayangkan
                        </button>
                    </form>
                    <button type="button" class="btn btn-outline-primary btn-sm dropdown-toggle dropdown-toggle-split rounded-end-3" data-bs-toggle="dropdown" aria-expanded="false"></button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm small">
                        <li>
                            <form action="{{ route('kecamatan.umkm.blasting.publish-meta', $camp->id) }}" method="POST">
                                @csrf <input type="hidden" name="platform" value="facebook">
                                <button type="submit" class="dropdown-item"><i class="fab fa-facebook me-2 text-primary"></i>Facebook Saja</button>
                            </form>
                        </li>
                        <li>
                            <form action="{{ route('kecamatan.umkm.blasting.publish-meta', $camp->id) }}" method="POST">
                                @csrf <input type="hidden" name="platform" value="instagram">
                                <button type="submit" class="dropdown-item"><i class="fab fa-instagram me-2 text-danger"></i>Instagram Saja</button>
                            </form>
                        </li>
                        <li>
                            <form action="{{ route('kecamatan.umkm.blasting.send-tiktok-inbox', $camp->id) }}" method="POST">
                                @csrf
                                <button type="submit" class="dropdown-item"><i class="fab fa-tiktok me-2"></i>Kirim Draf TikTok</button>
                            </form>
                        </li>
                    </ul>
                </div>
            @endif

            <div class="dropdown">
                <button type="button" class="btn btn-light border btn-sm rounded-3 px-2" data-bs-toggle="dropdown" aria-expanded="false" title="Aksi Lainnya">
                    <i class="fas fa-ellipsis-v text-secondary"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm small">
                    @if(! in_array($camp->status, ['withdrawn', 'cancelled'], true))
                        <li>
                            <form action="{{ route('kecamatan.umkm.blasting.regenerate', $camp->id) }}" method="POST">
                                @csrf <button type="submit" class="dropdown-item"><i class="fas fa-sync-alt me-2 text-muted"></i>Regenerasi Caption</button>
                            </form>
                        </li>
                        <li>
                            <form action="{{ route('kecamatan.umkm.blasting.send-wa-pack', $camp->id) }}" method="POST">
                                @csrf <button type="submit" class="dropdown-item"><i class="fab fa-whatsapp me-2 text-success"></i>Kirim Paket WA Admin</button>
                            </form>
                        </li>
                        @if(! empty($promptStudio['enabled']))
                            <li>
                                <button type="button" class="dropdown-item"
                                        data-campaign-id="{{ $camp->id }}" data-umkm-id="{{ $camp->umkm_id }}"
                                        data-product-id="{{ $camp->umkm_product_id }}" data-title="{{ $displayTitle }}"
                                        data-attach-url="{{ route('kecamatan.umkm.blasting.attach-media', $camp->id) }}"
                                        onclick="window.openPromptStudio({ campaignId: Number(this.dataset.campaignId), umkmId: this.dataset.umkmId, productId: this.dataset.productId ? Number(this.dataset.productId) : null, title: this.dataset.title, attachUrl: this.dataset.attachUrl })">
                                    <i class="fas fa-sliders-h me-2 text-muted"></i>Prompt Studio AI
                                </button>
                            </li>
                        @endif
                        @if($camp->umkm && $camp->umkm->status !== \App\Models\Umkm::STATUS_AKTIF)
                            <li>
                                <form action="{{ route('kecamatan.umkm.blasting.activate-umkm', $camp->id) }}" method="POST">
                                    @csrf <button type="submit" class="dropdown-item"><i class="fas fa-check-circle me-2 text-warning"></i>Aktifkan UMKM</button>
                                </form>
                            </li>
                        @endif
                        @if(! in_array($camp->status, ['published'], true))
                            <li>
                                <form action="{{ route('kecamatan.umkm.blasting.mark-published', $camp->id) }}" method="POST">
                                    @csrf <button type="submit" class="dropdown-item"><i class="fas fa-check me-2 text-primary"></i>Tandai Tayang Manual</button>
                                </form>
                            </li>
                        @endif
                    @endif
                    @if(in_array($camp->status, ['published', 'partial', 'scheduled', 'ready_manual'], true))
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <button type="button" class="dropdown-item text-danger js-open-withdraw-modal"
                                    data-withdraw-url="{{ route('kecamatan.umkm.blasting.withdraw', $camp->id) }}"
                                    data-withdraw-title="{{ $displayTitle }}"
                                    data-has-product="{{ $camp->umkm_product_id ? '1' : '0' }}">
                                <i class="fas fa-ban me-2"></i>Tarik Promosi
                            </button>
                        </li>
                    @else
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form action="{{ route('kecamatan.umkm.blasting.destroy', $camp->id) }}" method="POST" onsubmit="return confirm('Hapus draf/riwayat kampanye ini?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="dropdown-item text-danger"><i class="fas fa-trash me-2"></i>Hapus</button>
                            </form>
                        </li>
                    @endif
                </ul>
            </div>
        </div>
    </div>

    {{-- Strip Status Kanal Ringkas --}}
    @if($camp->targets->isNotEmpty())
        <div class="d-flex flex-wrap gap-1 mb-2">
            @foreach(['facebook' => ['FB', 'fab fa-facebook'], 'instagram' => ['IG', 'fab fa-instagram'], 'tiktok' => ['TikTok', 'fab fa-tiktok'], 'whatsapp_group' => ['WA', 'fab fa-whatsapp']] as $pKey => [$pShort, $pIcon])
                @php $t = $targetsByPlatform->get($pKey); @endphp
                @if($t)
                    @php
                        $tStyle = match($t->status) {
                            'published', 'sent' => ['#dcfce7', '#166534', 'Tayang'],
                            'failed' => ['#fef2f2', '#991b1b', 'Gagal'],
                            'inbox_sent', 'ready_manual' => ['#dbeafe', '#1e40af', 'Terkirim'],
                            'deleted_api' => ['#f1f5f9', '#475569', 'Dihapus API'],
                            'deleted_manual' => ['#f1f5f9', '#475569', 'Dihapus Manual'],
                            'manual_takedown_required' => ['#fef2f2', '#b91c1c', 'Perlu Hapus Manual'],
                            default => ['#f8fafc', '#64748b', 'Menunggu'],
                        };
                    @endphp
                    <span class="badge fw-semibold border" style="background:{{ $tStyle[0] }};color:{{ $tStyle[1] }};border-color:rgba(15,23,42,0.08);font-size:0.68rem;">
                        <i class="{{ $pIcon }} me-1"></i>{{ $pShort }}: {{ $tStyle[2] }}
                    </span>
                @endif
            @endforeach
        </div>
    @endif

    {{-- Checklist Takedown (hanya muncul bila ditarik / ada tugas manual) --}}
    @if($camp->status === 'withdrawn' || $hasManualPending)
        <div class="rounded-3 p-2 mb-2 border small" style="background:{{ $hasManualPending ? '#fef2f2' : '#f8fafc' }};border-color:{{ $hasManualPending ? '#fecaca' : '#e2e8f0' }};">
            <div class="fw-semibold mb-1">{{ $hasManualPending ? 'Perlu hapus manual pada kanal berikut:' : 'Penarikan promosi selesai.' }}</div>
            @foreach($camp->targets->where('status', 'manual_takedown_required') as $t)
                <div class="d-flex justify-content-between align-items-center bg-white border rounded-2 px-2 py-1 mb-1">
                    <span class="text-uppercase fw-semibold">{{ $t->platform }}</span>
                    <form action="{{ route('kecamatan.umkm.blasting.takedown.confirm', [$camp->id, $t->id]) }}" method="POST">
                        @csrf <button type="submit" class="btn btn-success btn-sm py-0 px-2" style="font-size:0.7rem;">Tandai Sudah Dihapus</button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Preview Ringkas + Caption Tabs --}}
    @if(! in_array($camp->status, ['withdrawn', 'cancelled'], true))
        <div class="row g-3 pt-1">
            <div class="col-md-3">
                @if($sqUrl || $vtUrl)
                    <button type="button" class="btn p-0 border rounded-3 overflow-hidden w-100 bg-light"
                            data-url="{{ $sqUrl ?: $vtUrl }}" data-title="{{ $displayTitle }}"
                            onclick="window.openPosterLightbox(this.dataset.url, this.dataset.title)">
                        <img src="{{ $sqUrl ?: $vtUrl }}" class="w-100 d-block" style="aspect-ratio:1/1;object-fit:contain;" alt="Preview">
                    </button>
                @else
                    <div class="border rounded-3 d-flex align-items-center justify-content-center text-muted small" style="aspect-ratio:1/1;background:#f8fafc;">Belum ada foto</div>
                @endif
            </div>
            <div class="col-md-9">
                <form action="{{ route('kecamatan.umkm.blasting.update', $camp->id) }}" method="POST">
                    @csrf @method('PUT')
                    <ul class="nav nav-tabs small mb-2">
                        <li class="nav-item"><button class="nav-link active py-1 px-2" data-bs-toggle="tab" data-bs-target="#tab-fb-{{ $camp->id }}" type="button">FB</button></li>
                        <li class="nav-item"><button class="nav-link py-1 px-2" data-bs-toggle="tab" data-bs-target="#tab-ig-{{ $camp->id }}" type="button">IG</button></li>
                        <li class="nav-item"><button class="nav-link py-1 px-2" data-bs-toggle="tab" data-bs-target="#tab-tt-{{ $camp->id }}" type="button">TikTok</button></li>
                        <li class="nav-item"><button class="nav-link py-1 px-2" data-bs-toggle="tab" data-bs-target="#tab-wa-{{ $camp->id }}" type="button">WA</button></li>
                    </ul>
                    <div class="tab-content mb-2">
                        <div class="tab-pane fade show active" id="tab-fb-{{ $camp->id }}"><textarea name="caption_facebook" rows="3" class="form-control form-control-sm">{{ $caps['facebook'] ?? '' }}</textarea></div>
                        <div class="tab-pane fade" id="tab-ig-{{ $camp->id }}"><textarea name="caption_instagram" rows="3" class="form-control form-control-sm">{{ $caps['instagram'] ?? '' }}</textarea></div>
                        <div class="tab-pane fade" id="tab-tt-{{ $camp->id }}"><textarea name="caption_tiktok" rows="2" class="form-control form-control-sm mb-1">{{ $caps['tiktok'] ?? '' }}</textarea><textarea name="tiktok_video_script" rows="1" class="form-control form-control-sm" placeholder="Skrip video...">{{ $camp->tiktok_video_script }}</textarea></div>
                        <div class="tab-pane fade" id="tab-wa-{{ $camp->id }}"><textarea name="caption_whatsapp" rows="3" class="form-control form-control-sm">{{ $caps['whatsapp'] ?? '' }}</textarea></div>
                    </div>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="d-flex align-items-center gap-1">
                            <input type="datetime-local" id="sched-{{ $camp->id }}" name="scheduled_at" value="{{ $camp->scheduled_at?->format('Y-m-d\TH:i') }}" class="form-control form-control-sm" style="max-width:185px;font-size:0.73rem;">
                            <button type="button" class="btn btn-light border btn-sm py-0 px-2" style="font-size:0.68rem;" onclick="window.setQuickSchedule('sched-{{ $camp->id }}', 0, 17, 0)">17:00</button>
                            <button type="button" class="btn btn-light border btn-sm py-0 px-2" style="font-size:0.68rem;" onclick="window.setQuickSchedule('sched-{{ $camp->id }}', 1, 8, 0)">08:00</button>
                        </div>
                        <button type="submit" class="btn btn-outline-secondary btn-sm rounded-3 fw-semibold" style="font-size:0.73rem;">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>

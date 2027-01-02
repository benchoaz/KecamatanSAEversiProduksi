{{-- Left Column: Ringkas Buat Draf + Performa Klik Kanal + Giliran Adil --}}
<div class="card border rounded-4 mb-3 bg-white" style="border-color:#e2e8f0;">
    <div class="card-header bg-white border-bottom py-3 px-4" style="border-color:#e2e8f0;">
        <h6 class="fw-bold mb-0 small" style="color:#0f172a;"><i class="fas fa-plus-circle me-2" style="color:#0f5c4d;"></i>Buat Draf Kampanye</h6>
    </div>
    <div class="card-body p-3">
        <form action="{{ route('kecamatan.umkm.blasting.generate') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <div class="mb-2">
                <label class="form-label small fw-semibold mb-1" style="color:#475569;">Pilih UMKM</label>
                <select name="umkm_id" class="form-select form-select-sm">
                    <option value="">— Otomatis Giliran Adil Berikutnya —</option>
                    @foreach($allUmkms as $u)
                        <option value="{{ $u->id }}">{{ $u->nama_usaha }} (Desa {{ $u->desa }})</option>
                    @endforeach
                </select>
            </div>
            <div class="mb-2">
                <label class="form-label small fw-semibold mb-1" style="color:#475569;">Foto Produk (opsional · maks 5 foto)</label>
                <input type="file" name="custom_photos[]" accept="image/jpeg,image/png,image/webp" multiple class="form-control form-control-sm">
                <div class="text-muted mt-1" style="font-size:0.7rem;">Kosongkan untuk memakai foto asli Etalase. Video 9:16 &amp; audio dapat dirakit setelah draf dibuat lewat <strong>Studio Media &amp; Audio</strong>.</div>
            </div>
            <div class="mb-2">
                <label class="form-label small fw-semibold mb-1" style="color:#475569;">Gaya Copywriting</label>
                <select name="copy_style" class="form-select form-select-sm">
                    @foreach(app(\App\Services\SocialMedia\AttractiveCopyStyleService::class)->styleOptions() as $code => $opt)
                        <option value="{{ $code }}">{{ $opt['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold d-block mb-1" style="color:#475569;">Target Kanal</label>
                <div class="d-flex flex-wrap gap-2 small">
                    <label class="form-check-label"><input type="checkbox" name="platforms[]" value="facebook" class="form-check-input me-1" checked>FB</label>
                    <label class="form-check-label"><input type="checkbox" name="platforms[]" value="instagram" class="form-check-input me-1" checked>IG</label>
                    <label class="form-check-label"><input type="checkbox" name="platforms[]" value="tiktok" class="form-check-input me-1" checked>TikTok</label>
                    <label class="form-check-label"><input type="checkbox" name="platforms[]" value="whatsapp_group" class="form-check-input me-1">WA</label>
                </div>
            </div>
            <button type="submit" class="btn btn-sm w-100 text-white fw-semibold rounded-3 py-2" style="background:#0f5c4d;">
                <i class="fas fa-plus-circle me-1"></i> Buat Draf Kampanye
            </button>
        </form>
    </div>
</div>

<div class="card border rounded-4 mb-3 bg-white" style="border-color:#e2e8f0;">
    <div class="card-header bg-white border-bottom py-2 px-4 d-flex justify-content-between align-items-center" style="border-color:#e2e8f0;">
        <h6 class="fw-bold mb-0 small" style="color:#0f172a;"><i class="fas fa-chart-bar me-2" style="color:#0f5c4d;"></i>Klik per Kanal</h6>
        <span class="text-muted" style="font-size:0.7rem;">UTM</span>
    </div>
    <div class="list-group list-group-flush small">
        @foreach($platformBreakdown ?? [] as $ch)
            <div class="list-group-item d-flex justify-content-between align-items-center py-2 px-4">
                <span class="fw-semibold" style="font-size:0.78rem;color:#334155;">
                    <i class="{{ $ch['icon'] }} me-2" style="color:{{ $ch['color'] }};width:14px;"></i>{{ $ch['label'] }}
                </span>
                <div class="d-flex gap-1" style="font-variant-numeric:tabular-nums;font-size:0.72rem;">
                    <span class="badge bg-light text-dark border">{{ $ch['views'] }}</span>
                    <span class="badge" style="background:{{ $ch['wa'] > 0 ? '#dcfce7' : '#f8fafc' }};color:{{ $ch['wa'] > 0 ? '#166534' : '#64748b' }};border:1px solid #e2e8f0;">
                        <i class="fab fa-whatsapp me-1"></i>{{ $ch['wa'] }}
                    </span>
                </div>
            </div>
        @endforeach
    </div>
</div>

<div class="card border rounded-4 bg-white" style="border-color:#e2e8f0;">
    <div class="card-header bg-white border-bottom py-2 px-4" style="border-color:#e2e8f0;">
        <h6 class="fw-bold mb-0 small" style="color:#0f172a;"><i class="fas fa-list-ol me-2 text-secondary"></i>Giliran Adil Berikutnya</h6>
    </div>
    <div class="list-group list-group-flush small">
        @forelse($candidates->take(5) as $idx => $cand)
            <div class="list-group-item d-flex justify-content-between align-items-center py-2 px-4">
                <div>
                    <div class="fw-semibold" style="color:#0f172a;">{{ $idx + 1 }}. {{ $cand->nama_usaha }}</div>
                    <div class="text-muted" style="font-size:0.72rem;">Desa {{ $cand->desa }}</div>
                </div>
                <span class="badge bg-light text-dark border" style="font-variant-numeric:tabular-nums;">{{ $cand->blast_count }}×</span>
            </div>
        @empty
            <div class="p-3 text-center text-muted small">Semua UMKM sedang dalam cooldown.</div>
        @endforelse
    </div>
</div>

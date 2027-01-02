{{-- Tab 2: Gambar Utama, Galeri Multi-Foto (maks 12), Klip Video HP (maks 2), YouTube, & Studio Video 9:16 --}}
@php
    $isEdit = isset($berita) && $berita->exists;
    $galleryItems = $isEdit && is_array($berita->gallery_images) ? array_values($berita->gallery_images) : [];
    $existingCaps = $isEdit && is_array($berita->social_captions) ? $berita->social_captions : [];
    $videoClips = is_array($existingCaps['_video_clips'] ?? null) ? array_values($existingCaps['_video_clips']) : [];
    $latestRender = $isEdit ? $berita->latestVideoRender : null;
@endphp

<div class="border rounded-3 px-3 py-2 mb-3" style="background:#f8fafc;border-color:#e2e8f0;">
    <div class="row g-2 small" style="color:#334155;">
        @foreach([
            ['01', 'Unggah Thumbnail + Galeri (2–12 foto) / Klip HP'],
            ['02', $isEdit ? 'Klik Simpan jika baru menambah foto' : 'Simpan sebagai Draft dulu di bawah'],
            ['03', 'Klik Buka Studio Video & Audio'],
            ['04', 'Terbitkan atau Jadwalkan di Tab 3'],
        ] as [$num, $label])
            <div class="col-6 col-xl-3 d-flex align-items-center gap-2">
                <span class="badge flex-shrink-0" style="background:#eef6f4;color:#0f5c4d;border:1px solid #cce3dd;font-variant-numeric:tabular-nums;font-size:0.68rem;">{{ $num }}</span>
                <span style="font-size:0.74rem;line-height:1.3;">{{ $label }}</span>
            </div>
        @endforeach
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="border rounded-3 p-3 bg-white h-100" style="border-color:#e2e8f0;">
            <h6 class="fw-bold small mb-2" style="color:#0f172a;">Gambar Utama (Thumbnail)</h6>
            <div id="image-preview" class="rounded-3 border d-flex align-items-center justify-content-center overflow-hidden mb-2"
                 style="aspect-ratio:16/9;background:#f8fafc;border-color:#e2e8f0;cursor:pointer;"
                 onclick="document.getElementById('thumbnail-input').click()">
                @if($isEdit && $berita->thumbnail)
                    <img id="preview-src" src="{{ $berita->thumbnail_url }}" alt="Preview" class="w-100 h-100 object-cover">
                @else
                    <i id="thumb-placeholder" class="fas fa-cloud-upload-alt fa-2x text-secondary opacity-50"></i>
                    <img id="preview-src" src="#" alt="Preview" class="d-none w-100 h-100 object-cover">
                @endif
            </div>
            <input type="file" name="thumbnail" id="thumbnail-input" class="d-none" accept="image/jpeg,image/png,image/jpg,image/webp">
            <button type="button" onclick="document.getElementById('thumbnail-input').click()" class="btn btn-outline-secondary btn-sm w-100 rounded-3">
                {{ $isEdit && $berita->thumbnail ? 'Ubah Gambar Utama' : 'Pilih Gambar Utama' }}
            </button>
            <div class="text-muted mt-2" style="font-size:0.7rem;">Rekomendasi 1280×720px. Dikompres otomatis.</div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="border rounded-3 p-3 bg-white mb-3" style="border-color:#e2e8f0;">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold small mb-0" style="color:#0f172a;">Galeri Multi-Foto (maks 12 foto untuk Carousel &amp; Video Mode A)</h6>
                <span class="badge bg-light text-dark border" style="font-variant-numeric:tabular-nums;">{{ count($galleryItems) }}/12 tersimpan</span>
            </div>
            <input type="hidden" name="gallery_keep_present" value="1">
            @if(! empty($galleryItems))
                <div class="d-flex flex-wrap gap-2 mb-3" id="gallery-existing-wrap">
                    @foreach($galleryItems as $idx => $gPath)
                        <div class="border rounded-2 p-1 bg-white position-relative" style="width:96px;border-color:#e2e8f0;">
                            <input type="hidden" name="gallery_keep[]" value="{{ $gPath }}">
                            <img src="{{ asset('storage/'.ltrim($gPath, '/')) }}" class="w-100 rounded" style="height:68px;object-fit:cover;" alt="Galeri {{ $idx + 1 }}">
                            <div class="d-flex justify-content-between align-items-center mt-1">
                                <span class="text-muted" style="font-size:0.65rem;">#{{ $idx + 1 }}</span>
                                <button type="button" class="btn btn-link text-danger p-0" style="font-size:0.7rem;" onclick="this.closest('.position-relative').remove()">Hapus</button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
            <input type="file" name="gallery_images[]" multiple accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
            <div class="text-muted mt-1" style="font-size:0.71rem;">Pilih sekaligus 2–12 foto kegiatan (portrait atau landscape). Foto landscape otomatis diberi bingkai latar blur di Studio Video.</div>
        </div>

        <div class="border rounded-3 p-3 bg-white" style="border-color:#e2e8f0;">
            <h6 class="fw-bold small mb-2" style="color:#0f172a;">Klip Video HP, YouTube &amp; Video Pendek Medsos</h6>
            <div class="row g-2">
                <div class="col-md-6">
                    <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Klip Video Pendek HP (maks 2 klip, MP4/MOV ≤ 25 MB)</label>
                    <input type="hidden" name="video_clips_keep_present" value="1">
                    @foreach($videoClips as $cIdx => $cPath)
                        <div class="d-flex justify-content-between align-items-center border rounded-2 px-2 py-1 mb-1 small" style="border-color:#e2e8f0;background:#f8fafc;">
                            <input type="hidden" name="video_clips_keep[]" value="{{ $cPath }}">
                            <span class="text-truncate"><i class="fas fa-video me-1 text-secondary"></i>Klip #{{ $cIdx + 1 }}</span>
                            <button type="button" class="btn btn-link text-danger p-0 small" onclick="this.closest('.d-flex').remove()">Hapus</button>
                        </div>
                    @endforeach
                    <input type="file" name="video_clips[]" multiple accept="video/mp4,video/quicktime" class="form-control form-control-sm">
                </div>
                <div class="col-md-6">
                    <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Video Medsos Siap Tayang (opsional, MP4 ≤ 20 MB)</label>
                    <input type="file" name="social_video" accept="video/mp4,video/quicktime" class="form-control form-control-sm">
                    <label class="form-label mb-1 mt-2" style="font-size:0.72rem;color:#475569;">Link YouTube (permanen di Website)</label>
                    <input type="url" name="youtube_url" value="{{ old('youtube_url', $isEdit ? $berita->youtube_url : '') }}" class="form-control form-control-sm" placeholder="https://youtu.be/...">
                </div>
            </div>

            <div class="border-top mt-3 pt-3 d-flex flex-wrap justify-content-between align-items-center gap-2" style="border-color:#e2e8f0;">
                <div>
                    <div class="fw-bold small" style="color:#0f172a;"><i class="fas fa-film me-1" style="color:#0f5c4d;"></i>Studio Video &amp; Audio Dinamis (9:16)</div>
                    <div class="text-muted" style="font-size:0.72rem;">
                        @if($latestRender)
                            Status terakhir: <strong>{{ strtoupper($latestRender->status) }}</strong> ({{ $latestRender->mode }})
                        @elseif($isEdit)
                            Gabungkan thumbnail, galeri foto, &amp; klip HP menjadi video Reels/TikTok ber-soundtrack / VO dinamis.
                        @else
                            Simpan berita sebagai Draft dulu untuk membuka Studio Video &amp; Audio.
                        @endif
                    </div>
                </div>
                @if($isEdit)
                    <button type="button" class="btn btn-sm text-white fw-semibold rounded-3 px-3" style="background:#0f5c4d;"
                            onclick="window.openUnifiedVideoStudio('berita', {{ $berita->id }})">
                        <i class="fas fa-play-circle me-1"></i>Buka Studio Video &amp; Audio
                    </button>
                @endif
            </div>

            {{-- Prompt Ilustrasi Berita (Mode Editorial — Label Wajib "Ilustrasi") --}}
            <details class="border rounded-3 mt-3 px-3 py-2" style="border-color:#e2e8f0;background:#f8fafc;">
                <summary class="small fw-semibold" style="cursor:pointer;color:#0f172a;">
                    <i class="fas fa-pen-nib me-1" style="color:#0f5c4d;"></i>Prompt Ilustrasi Berita (bila belum ada foto lapangan — wajib label "Ilustrasi")
                </summary>
                <div class="pt-2">
                    <div class="row g-2 align-items-end mb-2">
                        <div class="col-md-5">
                            <label class="form-label mb-1" style="font-size:0.71rem;color:#475569;">Engine AI</label>
                            <select id="epEngine" class="form-select form-select-sm">
                                <option value="nano_banana">Gemini (Nano Banana)</option>
                                <option value="chatgpt_image">ChatGPT Image</option>
                                <option value="flux">Flux Documentary</option>
                                <option value="generic">Umum</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label mb-1" style="font-size:0.71rem;color:#475569;">Rasio</label>
                            <select id="epRatio" class="form-select form-select-sm">
                                <option value="9:16">9:16 (Reels/TT)</option>
                                <option value="4:5">4:5 (Feed IG)</option>
                                <option value="1:1">1:1 (FB)</option>
                                <option value="16:9">16:9 (Web)</option>
                            </select>
                        </div>
                        <div class="col-md-4 d-grid">
                            <button type="button" class="btn btn-outline-secondary btn-sm fw-semibold" onclick="generateBeritaEditorialPrompt()">
                                <i class="fas fa-magic me-1"></i>Buat Prompt Ilustrasi
                            </button>
                        </div>
                    </div>
                    <textarea id="epOutput" rows="3" class="form-control form-control-sm d-none mb-1" readonly></textarea>
                    <div id="epEthics" class="small text-muted d-none"></div>
                </div>
            </details>
        </div>
    </div>
</div>
<script>
async function generateBeritaEditorialPrompt() {
    const out = document.getElementById('epOutput');
    const eth = document.getElementById('epEthics');
    const res = await fetch("{{ route('kecamatan.berita.editorial-prompt') }}", {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        body: JSON.stringify({
            judul: document.getElementById('input-judul')?.value || 'Kegiatan Kecamatan',
            ringkasan: document.getElementById('input-ringkasan')?.value || '',
            kategori: document.getElementById('input-kategori')?.value || 'Pemerintahan',
            engine: document.getElementById('epEngine')?.value || 'nano_banana',
            aspect_ratio: document.getElementById('epRatio')?.value || '9:16',
        }),
    });
    const json = await res.json();
    if (json.success && json.data) {
        out.value = json.data.prompt;
        out.classList.remove('d-none');
        eth.textContent = json.data.ethics_notice;
        eth.classList.remove('d-none');
    }
}
</script>

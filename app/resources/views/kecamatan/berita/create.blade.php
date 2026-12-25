@extends('layouts.kecamatan')

@section('title', 'Tulis Berita Baru')

@section('content')
    <div class="container-fluid px-4 py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <a href="{{ route('kecamatan.berita.index') }}"
                class="btn btn-link text-slate-500 text-decoration-none p-0 small fw-bold">
                <i class="fas fa-arrow-left me-1"></i> Kembali ke Daftar
            </a>
            <a href="{{ route('kecamatan.berita.targets.index') }}" class="btn btn-sm btn-outline-primary rounded-3 fw-bold">
                <i class="fas fa-globe me-1"></i> Kelola Target Website
            </a>
        </div>

        <form action="{{ route('kecamatan.berita.store') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <div class="row">
                <div class="col-lg-8">
                    <!-- AI 5W+1H Co-Writer Card -->
                    <div class="card border-0 shadow-premium rounded-4 overflow-hidden mb-4">
                        <div class="card-header bg-white py-3 px-4 border-bottom border-light d-flex justify-content-between align-items-center">
                            <div>
                                <h5 class="mb-0 fw-bold fs-6">
                                    <i class="fas fa-wand-magic-sparkles me-2 text-primary"></i>Asisten Penulisan AI (5W+1H)
                                </h5>
                                <div class="text-[11px] text-slate-400">Anti-halusinasi: AI hanya menyusun dari fakta yang Anda masukkan.</div>
                            </div>
                            <span id="ai-status-badge" class="badge bg-slate-100 text-slate-600 d-none"></span>
                        </div>
                        <div class="card-body p-4">
                            <ul class="nav nav-pills nav-sm gap-2 mb-3" role="tablist">
                                <li class="nav-item">
                                    <button type="button" class="nav-link active py-1 px-3 small fw-bold rounded-pill"
                                        data-bs-toggle="pill" data-bs-target="#tab-5w1h-guided">
                                        Terpandu 5W+1H
                                    </button>
                                </li>
                                <li class="nav-item">
                                    <button type="button" class="nav-link py-1 px-3 small fw-bold rounded-pill"
                                        data-bs-toggle="pill" data-bs-target="#tab-5w1h-raw">
                                        Tempel Catatan Cepat
                                    </button>
                                </li>
                            </ul>

                            <div class="tab-content">
                                <div class="tab-pane fade show active" id="tab-5w1h-guided">
                                    <div class="row g-2">
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold text-slate-700 mb-1">What (Apa kegiatannya) *</label>
                                            <input type="text" name="five_w_one_h[what]" id="ai-what"
                                                class="form-control form-control-sm bg-slate-50"
                                                placeholder="Contoh: Rapat Koordinasi Evaluasi DD Tahap II"
                                                value="{{ old('five_w_one_h.what') }}">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold text-slate-700 mb-1">Who (Siapa hadir/terlibat) *</label>
                                            <input type="text" name="five_w_one_h[who]" id="ai-who"
                                                class="form-control form-control-sm bg-slate-50"
                                                placeholder="Contoh: Camat Besuk, 17 Kepala Desa, Kasi Pemerintahan"
                                                value="{{ old('five_w_one_h.who') }}">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold text-slate-700 mb-1">When (Kapan hari/tanggal/jam) *</label>
                                            <input type="text" name="five_w_one_h[when]" id="ai-when"
                                                class="form-control form-control-sm bg-slate-50"
                                                placeholder="Contoh: Senin, 21 Desember 2026 pukul 09.00 WIB"
                                                value="{{ old('five_w_one_h.when') }}">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold text-slate-700 mb-1">Where (Di mana lokasi spesifik) *</label>
                                            <input type="text" name="five_w_one_h[where]" id="ai-where"
                                                class="form-control form-control-sm bg-slate-50"
                                                placeholder="Contoh: Pendopo Kantor Kecamatan Besuk"
                                                value="{{ old('five_w_one_h.where') }}">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold text-slate-700 mb-1">Why (Tujuan kegiatan)</label>
                                            <input type="text" name="five_w_one_h[why]" id="ai-why"
                                                class="form-control form-control-sm bg-slate-50"
                                                placeholder="Contoh: Memastikan ketepatan waktu pelaporan SPJ desa"
                                                value="{{ old('five_w_one_h.why') }}">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold text-slate-700 mb-1">How (Jalannya acara / hasil)</label>
                                            <input type="text" name="five_w_one_h[how]" id="ai-how"
                                                class="form-control form-control-sm bg-slate-50"
                                                placeholder="Contoh: Pemaparan progres tiap desa dan penandatanganan target"
                                                value="{{ old('five_w_one_h.how') }}">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label small fw-bold text-slate-700 mb-1">Kutipan Langsung Narasumber (Opsional)</label>
                                            <input type="text" name="five_w_one_h[direct_quotes]" id="ai-quotes"
                                                class="form-control form-control-sm bg-slate-50"
                                                placeholder="Isi hanya jika ada kutipan asli narasumber; AI dilarang mengarang kutipan"
                                                value="{{ old('five_w_one_h.direct_quotes') }}">
                                        </div>
                                    </div>
                                </div>

                                <div class="tab-pane fade" id="tab-5w1h-raw">
                                    <label class="form-label small fw-bold text-slate-700 mb-1">Tempel Laporan / Catatan Lapangan Mentah</label>
                                    <textarea id="ai-raw-notes" class="form-control bg-slate-50" rows="4"
                                        placeholder="Tempel laporan dari WA atau catatan singkat kegiatan di sini..."></textarea>
                                </div>
                            </div>

                            <div id="ai-alert-box" class="alert mt-3 mb-0 py-2 px-3 small d-none"></div>

                            <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top border-slate-100">
                                <span class="text-[11px] text-slate-400">Menghasilkan: Judul, Ringkasan, Artikel HTML, & Caption FB/IG/TikTok.</span>
                                <button type="button" id="btn-ai-compose" class="btn btn-primary btn-sm rounded-3 fw-bold px-3"
                                    onclick="runAiCompose()">
                                    <i class="fas fa-sparkles me-1"></i> Susun Berita dengan AI
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Main Editor -->
                    <div class="card border-0 shadow-premium rounded-4 overflow-hidden mb-4">
                        <div class="card-header bg-white py-3 px-4 border-bottom border-light">
                            <h5 class="mb-0 fw-bold fs-6">Konten Berita</h5>
                        </div>
                        <div class="card-body p-4">
                            <div class="mb-4">
                                <label class="form-label small fw-bold text-slate-700">Judul Berita</label>
                                <input type="text" name="judul" id="input-judul"
                                    class="form-control form-control-lg bg-slate-50 border-slate-200 fw-bold @error('judul') is-invalid @enderror"
                                    placeholder="Masukkan judul berita yang informatif..." value="{{ old('judul') }}" required>
                                @error('judul') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <div class="mb-4">
                                <label class="form-label small fw-bold text-slate-700">Ringkasan (Snippet)</label>
                                <textarea name="ringkasan" id="input-ringkasan" class="form-control bg-slate-50 border-slate-200" rows="3"
                                    placeholder="Tulis ringkasan singkat untuk tampilan kartu berita...">{{ old('ringkasan') }}</textarea>
                                <div class="text-[10px] text-slate-400 mt-1 italic">Tampil pada daftar berita di halaman depan.</div>
                            </div>

                            <div class="mb-0">
                                <label class="form-label small fw-bold text-slate-700">Isi Berita Lengkap (HTML)</label>
                                <textarea name="konten" id="editor" class="form-control bg-slate-50 border-slate-200"
                                    style="min-height: 360px;"
                                    placeholder="Tuliskan berita lengkap di sini...">{{ old('konten') }}</textarea>
                                @error('konten') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>

                    <!-- Social Captions Card -->
                    @php
                        $pSocial = appProfile();
                        $regTag = preg_replace('/[^a-zA-Z0-9]/', '', $pSocial?->region_name ?? 'Kecamatan') ?: 'Kecamatan';
                        $presetTags = preg_split('/\s+/', trim((string) ($pSocial?->social_default_hashtags ?? "#Kecamatan{$regTag} #ProbolinggoSAE #Berita{$regTag}"))) ?: [];
                        $presetMentions = preg_split('/\s+/', trim((string) ($pSocial?->social_default_mentions ?? ''))) ?: [];
                    @endphp
                    <div class="card border-0 shadow-premium rounded-4 overflow-hidden mb-4">
                        <div class="card-header bg-white py-3 px-4 border-bottom border-light">
                            <h5 class="mb-0 fw-bold fs-6"><i class="fas fa-share-alt me-2 text-primary"></i>Caption Media Sosial (Otomatis / Edit Manual)</h5>
                        </div>
                        <div class="card-body p-4">
                            <!-- 1-Click Hashtag & Mention Helper -->
                            <div class="p-3 rounded-3 bg-slate-50 border border-slate-200 mb-3">
                                <label class="form-label small fw-bold text-slate-700 mb-1">
                                    <i class="fas fa-hashtag text-teal-600 me-1"></i>Sisipkan Tagar (<code>#</code>) &amp; Mention (<code>@</code>) Cepat
                                </label>
                                <div class="d-flex flex-wrap gap-1 mb-2">
                                    @foreach(array_filter($presetTags) as $t)
                                        <button type="button" onclick="appendSocialToken(@js($t))" class="btn btn-xs btn-outline-secondary rounded-pill py-0 px-2" style="font-size:11px;">+ {{ $t }}</button>
                                    @endforeach
                                    @foreach(array_filter($presetMentions) as $m)
                                        <button type="button" onclick="appendSocialToken(@js($m))" class="btn btn-xs btn-outline-primary rounded-pill py-0 px-2" style="font-size:11px;">+ {{ $m }}</button>
                                    @endforeach
                                </div>
                                <div class="input-group input-group-sm">
                                    <input type="text" id="customSocialTokens" class="form-control bg-white" placeholder="Ketik #tagar atau @akun_mitra (pisah spasi)...">
                                    <button type="button" onclick="applyCustomSocialTokens()" class="btn btn-primary fw-semibold">Tempel ke Caption</button>
                                </div>
                                <div class="form-text text-muted" style="font-size:11px;"><code>#tagar</code> otomatis masuk ke FB, IG &amp; TikTok; <code>@mention</code> otomatis masuk ke IG &amp; TikTok.</div>
                            </div>
                            <script>
                                function appendSocialToken(token) {
                                    token = (token || '').trim();
                                    if (!token) return;
                                    const targets = token.startsWith('@')
                                        ? ['caption-instagram', 'caption-tiktok']
                                        : ['caption-facebook', 'caption-instagram', 'caption-tiktok'];
                                    targets.forEach(id => {
                                        const el = document.getElementById(id);
                                        if (!el) return;
                                        if (el.value.toLowerCase().includes(token.toLowerCase())) return;
                                        const sep = el.value.trim() === '' ? '' : (el.value.endsWith(' ') || el.value.endsWith('\n') ? '' : ' ');
                                        const nextVal = el.value + sep + token;
                                        if (!el.maxLength || el.maxLength < 0 || nextVal.length <= el.maxLength) {
                                            el.value = nextVal;
                                        }
                                    });
                                }
                                function applyCustomSocialTokens() {
                                    const input = document.getElementById('customSocialTokens');
                                    if (!input || !input.value.trim()) return;
                                    input.value.trim().split(/\s+/).forEach(tok => {
                                        if (tok.startsWith('#') || tok.startsWith('@')) {
                                            appendSocialToken(tok);
                                        } else {
                                            appendSocialToken('#' + tok.replace(/[^a-zA-Z0-9_]/g, ''));
                                        }
                                    });
                                    input.value = '';
                                }
                            </script>
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-slate-700">Facebook</label>
                                <textarea name="social_captions[facebook]" id="caption-facebook" class="form-control form-control-sm bg-slate-50" rows="3"
                                    placeholder="Caption untuk halaman Facebook...">{{ old('social_captions.facebook') }}</textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-slate-700">Instagram</label>
                                <textarea name="social_captions[instagram]" id="caption-instagram" class="form-control form-control-sm bg-slate-50" rows="3"
                                    placeholder="Caption untuk Instagram...">{{ old('social_captions.instagram') }}</textarea>
                            </div>
                            <div class="mb-0">
                                <label class="form-label small fw-bold text-slate-700">TikTok (Maks 220 Karakter)</label>
                                <textarea name="social_captions[tiktok]" id="caption-tiktok" class="form-control form-control-sm bg-slate-50" rows="2" maxlength="220"
                                    placeholder="Caption singkat untuk TikTok...">{{ old('social_captions.tiktok') }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <!-- Sidebar Control -->
                    <div class="card border-0 shadow-premium rounded-4 overflow-hidden mb-4">
                        <div class="card-header bg-white py-3 px-4 border-bottom border-light">
                            <h5 class="mb-0 fw-bold fs-6">Publikasi</h5>
                        </div>
                        <div class="card-body p-4">
                            <div class="mb-4">
                                <label class="form-label small fw-bold text-slate-700">Status</label>
                                <select name="status" class="form-select bg-slate-50 border-slate-200" required>
                                    <option value="draft" {{ old('status') == 'draft' ? 'selected' : '' }}>Simpan sebagai Draft</option>
                                    <option value="published" {{ old('status', 'published') == 'published' ? 'selected' : '' }}>Terbitkan Langsung</option>
                                </select>
                            </div>

                            <div class="mb-4">
                                <label class="form-label small fw-bold text-slate-700">Kategori</label>
                                <select name="kategori" id="input-kategori" class="form-select bg-slate-50 border-slate-200" required>
                                    <option value="">Pilih Kategori</option>
                                    @foreach(['Pemerintahan', 'Pembangunan', 'Ekonomi', 'Sosial', 'Kesehatan', 'Pendidikan', 'Umum'] as $cat)
                                        <option value="{{ $cat }}" {{ old('kategori') == $cat ? 'selected' : '' }}>{{ $cat }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="mb-0">
                                <label class="form-label small fw-bold text-slate-700">Waktu Terbit (Opsional)</label>
                                <input type="datetime-local" name="published_at"
                                    class="form-control bg-slate-50 border-slate-200" value="{{ old('published_at') }}">
                                <div class="text-[10px] text-slate-400 mt-1 italic">Kosongkan untuk otomatis saat ini.</div>
                            </div>
                        </div>
                        <div class="card-footer bg-slate-50 border-0 p-3">
                            <button type="submit" class="btn btn-primary w-100 py-2 rounded-3 fw-bold shadow-sm">
                                <i class="fas fa-paper-plane me-2"></i> Simpan & Distribusikan
                            </button>
                        </div>
                    </div>

                    <!-- Video YouTube (Web/Kominfo) & Ephemeral Social Video (Medsos) -->
                    <div class="card border-0 shadow-premium rounded-4 overflow-hidden mb-4">
                        <div class="card-header bg-white py-3 px-4 border-bottom border-light">
                            <h5 class="mb-0 fw-bold fs-6"><i class="fab fa-youtube me-2 text-danger"></i>Video Berita (Opsional)</h5>
                        </div>
                        <div class="card-body p-4">
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-slate-700">Link Video YouTube (Website / Kominfo)</label>
                                <input type="url" name="youtube_url" value="{{ old('youtube_url') }}"
                                    class="form-control form-control-sm bg-slate-50 border-slate-200"
                                    placeholder="https://youtu.be/... atau youtube.com/shorts/...">
                                <div class="text-[11px] text-slate-400 mt-1">Tampil permanen di halaman berita website (0 MB beban server).</div>
                            </div>
                            <div class="mb-0">
                                <label class="form-label small fw-bold text-slate-700">Video Pendek Medsos (MP4 ≤ 20 MB)</label>
                                <input type="file" name="social_video" accept="video/mp4,video/quicktime"
                                    class="form-control form-control-sm bg-slate-50 border-slate-200"
                                    onchange="if(this.files[0] && this.files[0].size > 20*1024*1024){ alert('Ukuran video maksimal 20 MB.'); this.value=''; }">
                                <div class="text-[11px] text-slate-400 mt-1">Khusus push FB Video, IG Reels, &amp; Draf TikTok — <strong>otomatis terhapus</strong> dari server 30 menit setelah terbit.</div>
                            </div>
                        </div>
                    </div>

                    <!-- Omnichannel Distribution Targets -->
                    <div class="card border-0 shadow-premium rounded-4 overflow-hidden mb-4">
                        <div class="card-header bg-white py-3 px-4 border-bottom border-light d-flex justify-content-between align-items-center">
                            <h5 class="mb-0 fw-bold fs-6">Target Distribusi</h5>
                            <a href="{{ route('kecamatan.berita.targets.index') }}" class="small text-decoration-none">Atur</a>
                        </div>
                        <div class="card-body p-4">
                            <div class="small fw-bold text-slate-600 mb-2">Website Tujuan</div>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" checked disabled>
                                <label class="form-check-label small fw-bold text-slate-700">
                                    KecamatanSAE (Website Internal)
                                </label>
                            </div>
                            @forelse($websiteTargets ?? [] as $wt)
                                <div class="mb-2 pb-2 border-bottom border-slate-100">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="website_target_ids[]"
                                            value="{{ $wt->id }}" id="wt-{{ $wt->id }}"
                                            {{ $wt->is_default_selected ? 'checked' : '' }}>
                                        <label class="form-check-label small fw-bold text-slate-700" for="wt-{{ $wt->id }}">
                                            {{ $wt->name }}
                                        </label>
                                    </div>
                                    <div class="text-[11px] text-slate-400 ps-4">{{ $wt->base_url }}</div>
                                    @if(!empty($wt->cached_categories))
                                        <div class="ps-4 mt-1">
                                            <select name="target_categories[{{ $wt->id }}]" class="form-select form-select-sm bg-slate-50">
                                                <option value="">Kategori otomatis</option>
                                                @foreach($wt->cached_categories as $cat)
                                                    <option value="{{ $cat['id'] }}"
                                                        {{ ($wt->default_config['default_category_id'] ?? '') === $cat['id'] ? 'selected' : '' }}>
                                                        {{ $cat['name'] }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @endif
                                </div>
                            @empty
                                <div class="small text-slate-400 mb-3">
                                    Belum ada website eksternal. <a href="{{ route('kecamatan.berita.targets.index') }}">Tambah target</a>.
                                </div>
                            @endforelse

                            <div class="small fw-bold text-slate-600 mt-3 mb-2">Media Sosial Aktif</div>
                            @forelse($socialAccounts ?? [] as $sa)
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="checkbox" name="social_account_ids[]"
                                        value="{{ $sa->id }}" id="sa-{{ $sa->id }}">
                                    <label class="form-check-label small text-slate-700" for="sa-{{ $sa->id }}">
                                        <span class="badge bg-light text-dark border me-1">{{ strtoupper($sa->platform) }}</span>
                                        {{ $sa->account_name }}
                                    </label>
                                </div>
                            @empty
                                <div class="small text-slate-400">Belum ada akun media sosial aktif.</div>
                            @endforelse
                        </div>
                    </div>

                    <!-- Thumbnail -->
                    <div class="card border-0 shadow-premium rounded-4 overflow-hidden">
                        <div class="card-header bg-white py-3 px-4 border-bottom border-light">
                            <h5 class="mb-0 fw-bold fs-6">Gambar Utama</h5>
                        </div>
                        <div class="card-body p-4 text-center">
                            <div class="mb-3">
                                <div id="image-preview"
                                    class="image-preview-container bg-slate-100 rounded-4 border-2 border-dashed border-slate-200 d-flex align-items-center justify-content-center overflow-hidden"
                                    style="aspect-ratio: 16/9; cursor: pointer;">
                                    <i class="fas fa-cloud-upload-alt fa-2x text-slate-300"></i>
                                    <img id="preview-src" src="#" alt="Preview" class="d-none w-100 h-100 object-cover">
                                </div>
                            </div>
                            <input type="file" name="thumbnail" id="thumbnail-input" class="d-none"
                                accept="image/jpeg,image/png,image/jpg,image/webp">
                            <button type="button" onclick="document.getElementById('thumbnail-input').click()"
                                class="btn btn-outline-primary btn-sm rounded-pill px-4">
                                Pilih Gambar
                            </button>
                            @error('thumbnail') <div class="text-danger small mt-2">{{ $message }}</div> @enderror
                            <div class="text-[10px] text-slate-400 mt-2">Rekomendasi: 1280x720px (Max 2MB).</div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    @push('scripts')
        <script>
            document.getElementById('thumbnail-input').onchange = evt => {
                const [file] = evt.target.files
                if (file) {
                    const preview = document.getElementById('preview-src');
                    const placeholder = document.querySelector('.image-preview-container i');
                    preview.src = URL.createObjectURL(file);
                    preview.classList.remove('d-none');
                    placeholder.classList.add('d-none');
                }
            };

            async function runAiCompose() {
                const btn = document.getElementById('btn-ai-compose');
                const alertBox = document.getElementById('ai-alert-box');
                const badge = document.getElementById('ai-status-badge');

                const payload = {
                    raw_notes: document.getElementById('ai-raw-notes')?.value || '',
                    what: document.getElementById('ai-what')?.value || '',
                    who: document.getElementById('ai-who')?.value || '',
                    when: document.getElementById('ai-when')?.value || '',
                    where: document.getElementById('ai-where')?.value || '',
                    why: document.getElementById('ai-why')?.value || '',
                    how: document.getElementById('ai-how')?.value || '',
                    direct_quotes: document.getElementById('ai-quotes')?.value || '',
                    kategori: document.getElementById('input-kategori')?.value || '',
                };

                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Menyusun...';
                alertBox.className = 'alert mt-3 mb-0 py-2 px-3 small d-none';

                try {
                    const res = await fetch("{{ route('kecamatan.berita.ai-compose') }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        },
                        body: JSON.stringify(payload),
                    });

                    const json = await res.json();
                    if (!res.ok || !json.success) {
                        throw new Error(json.message || 'Gagal memproses AI.');
                    }

                    const d = json.data;
                    document.getElementById('input-judul').value = d.judul || '';
                    document.getElementById('input-ringkasan').value = d.ringkasan || '';
                    document.getElementById('editor').value = d.konten_html || '';
                    if (d.kategori_saran) {
                        document.getElementById('input-kategori').value = d.kategori_saran;
                    }

                    if (d.five_w_one_h) {
                        if (d.five_w_one_h.what) document.getElementById('ai-what').value = d.five_w_one_h.what;
                        if (d.five_w_one_h.who) document.getElementById('ai-who').value = d.five_w_one_h.who;
                        if (d.five_w_one_h.when) document.getElementById('ai-when').value = d.five_w_one_h.when;
                        if (d.five_w_one_h.where) document.getElementById('ai-where').value = d.five_w_one_h.where;
                        if (d.five_w_one_h.why) document.getElementById('ai-why').value = d.five_w_one_h.why;
                        if (d.five_w_one_h.how) document.getElementById('ai-how').value = d.five_w_one_h.how;
                    }

                    if (d.social_captions) {
                        document.getElementById('caption-facebook').value = d.social_captions.facebook || '';
                        document.getElementById('caption-instagram').value = d.social_captions.instagram || '';
                        document.getElementById('caption-tiktok').value = d.social_captions.tiktok || '';
                    }

                    badge.textContent = 'Model: ' + (d.model_used || 'Gemini');
                    badge.classList.remove('d-none');

                    if (d.missing_fields && d.missing_fields.length > 0) {
                        alertBox.className = 'alert alert-warning mt-3 mb-0 py-2 px-3 small';
                        alertBox.innerHTML = '<strong>Perhatian 5W+1H belum lengkap:</strong> unsur <code>' +
                            d.missing_fields.join(', ') +
                            '</code> tidak ditemukan di input. Lengkapi agar berita lebih faktual.';
                    } else {
                        alertBox.className = 'alert alert-success mt-3 mb-0 py-2 px-3 small';
                        alertBox.textContent = 'Draf berita 5W+1H dan caption medsos berhasil disusun. Silakan periksa kembali sebelum menerbitkan.';
                    }
                } catch (err) {
                    alertBox.className = 'alert alert-danger mt-3 mb-0 py-2 px-3 small';
                    alertBox.textContent = err.message;
                } finally {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-sparkles me-1"></i> Susun Berita dengan AI';
                }
            }
        </script>
    @endpush
@endsection

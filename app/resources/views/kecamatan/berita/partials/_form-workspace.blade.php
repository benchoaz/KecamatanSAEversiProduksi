{{-- 4-Tab Workspace Bersama untuk Create & Edit Berita (Civic Editorial Crisp) --}}
@php
    $isEdit = isset($berita) && $berita->exists;
    $existingCaptions = $isEdit && is_array($berita->social_captions) ? $berita->social_captions : [];
    $fiveW = $isEdit && is_array($berita->five_w_one_h) ? $berita->five_w_one_h : [];
    $curStatus = old('status', $isEdit ? $berita->status : 'published');
    $editSocialOnly = old('social_only', (($existingCaptions['_publish_mode'] ?? '') === 'social_only') ? '1' : '');
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <a href="{{ route('kecamatan.berita.index') }}" class="btn btn-link text-decoration-none p-0 small fw-semibold" style="color:#475569;">
        <i class="fas fa-arrow-left me-1"></i> Kembali ke Daftar Berita
    </a>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm rounded-3 fw-semibold" onclick="window.openAudioLibraryModal && window.openAudioLibraryModal()">
            <i class="fas fa-music me-1"></i> Pustaka Musik &amp; Suara
        </button>
        @if($isEdit)
            <button type="button" class="btn btn-sm text-white rounded-3 fw-semibold" style="background:#0f5c4d;" onclick="window.openUnifiedVideoStudio('berita', {{ $berita->id }})">
                <i class="fas fa-film me-1"></i> Studio Video 9:16
            </button>
        @endif
    </div>
</div>

@if($errors->any())
    <div class="alert alert-danger border-0 rounded-3 small mb-3">
        <ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

<form action="{{ $isEdit ? route('kecamatan.berita.update', $berita->id) : route('kecamatan.berita.store') }}" method="POST" enctype="multipart/form-data">
    @csrf
    @if($isEdit) @method('PUT') @endif

    <ul class="nav nav-tabs mb-3" role="tablist" style="border-color:#e2e8f0;">
        <li class="nav-item"><button class="nav-link active small fw-semibold" data-bs-toggle="tab" data-bs-target="#bwTabWrite" type="button">1. Tulis &amp; Fakta 5W+1H</button></li>
        <li class="nav-item"><button class="nav-link small fw-semibold" data-bs-toggle="tab" data-bs-target="#bwTabMedia" type="button">2. Media &amp; Studio Video</button></li>
        <li class="nav-item"><button class="nav-link small fw-semibold" data-bs-toggle="tab" data-bs-target="#bwTabDist" type="button">3. Caption &amp; Distribusi</button></li>
        @if($isEdit)
            <li class="nav-item"><button class="nav-link small fw-semibold" data-bs-toggle="tab" data-bs-target="#bwTabLog" type="button">4. Status &amp; Log</button></li>
        @endif
    </ul>

    <div class="tab-content mb-4">
        {{-- Tab 1: Tulis & 5W+1H --}}
        <div class="tab-pane fade show active" id="bwTabWrite">
            <div class="border rounded-3 bg-white mb-3 overflow-hidden" style="border-color:#e2e8f0;">
                <button class="btn w-100 text-start px-3 py-2 d-flex justify-content-between align-items-center fw-semibold small" type="button" data-bs-toggle="collapse" data-bs-target="#bwAiPanel" style="background:#f8fafc;color:#0f172a;">
                    <span><i class="fas fa-wand-magic-sparkles me-2" style="color:#0f5c4d;"></i>Asisten Penulisan AI (5W+1H Anti-Halusinasi)</span>
                    <span class="text-muted small">Klik buka/tutup</span>
                </button>
                <div class="collapse {{ $isEdit ? '' : 'show' }} border-top p-3" id="bwAiPanel" style="border-color:#e2e8f0;">
                    <div class="row g-2 mb-2">
                        @foreach(['what' => 'What (Apa)', 'who' => 'Who (Siapa)', 'when' => 'When (Kapan)', 'where' => 'Where (Di mana)', 'why' => 'Why (Tujuan)', 'how' => 'How (Hasil)'] as $fk => $fl)
                            <div class="col-md-6">
                                <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">{{ $fl }}</label>
                                <input type="text" name="five_w_one_h[{{ $fk }}]" id="ai-{{ $fk }}" class="form-control form-control-sm" value="{{ old('five_w_one_h.'.$fk, $fiveW[$fk] ?? '') }}">
                            </div>
                        @endforeach
                        <div class="col-12">
                            <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Atau Tempel Catatan Mentah / WA</label>
                            <textarea id="ai-raw-notes" rows="2" class="form-control form-control-sm" placeholder="Tempel laporan singkat lapangan di sini..."></textarea>
                        </div>
                    </div>
                    <div id="ai-alert-box" class="alert py-2 px-3 small d-none mb-2"></div>
                    <div class="text-end">
                        <button type="button" id="btn-ai-compose" class="btn btn-sm text-white fw-semibold rounded-3 px-3" style="background:#0f5c4d;" onclick="runAiCompose()">
                            <i class="fas fa-sparkles me-1"></i>Susun Draf dengan AI
                        </button>
                    </div>
                </div>
            </div>

            <div class="border rounded-3 bg-white p-3" style="border-color:#e2e8f0;">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold" style="color:#0f172a;">Judul Berita *</label>
                        <input type="text" name="judul" id="input-judul" class="form-control fw-semibold" required value="{{ old('judul', $isEdit ? $berita->judul : '') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" style="color:#0f172a;">Kategori *</label>
                        <select name="kategori" id="input-kategori" class="form-select" required>
                            @foreach(['Pemerintahan', 'Pembangunan', 'Ekonomi', 'Sosial', 'Kesehatan', 'Pendidikan', 'Umum'] as $cat)
                                <option value="{{ $cat }}" {{ old('kategori', $isEdit ? $berita->kategori : 'Pemerintahan') === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold" style="color:#0f172a;">Ringkasan (Snippet)</label>
                        <textarea name="ringkasan" id="input-ringkasan" rows="2" class="form-control">{{ old('ringkasan', $isEdit ? $berita->ringkasan : '') }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold" style="color:#0f172a;">Isi Berita Lengkap *</label>
                        <textarea name="konten" id="editor" rows="10" class="form-control" required>{{ old('konten', $isEdit ? $berita->konten : '') }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        {{-- Tab 2: Media & Studio Video --}}
        <div class="tab-pane fade" id="bwTabMedia">
            @include('kecamatan.berita.partials._media-gallery-tab')
        </div>

        {{-- Tab 3: Caption & Distribusi --}}
        <div class="tab-pane fade" id="bwTabDist">
            <div class="row g-3">
                <div class="col-lg-8">
                    @include('kecamatan.berita.partials.social_captions_card', ['existingCaptions' => $existingCaptions])
                </div>
                <div class="col-lg-4">
                    <div class="border rounded-3 bg-white p-3" style="border-color:#e2e8f0;">
                        <div class="form-check p-2 px-3 rounded-2 border mb-3" style="background:#f8fafc;border-color:#e2e8f0;">
                            <input class="form-check-input ms-0 me-2" type="checkbox" name="social_only" value="1" id="toggle-social-only" {{ $editSocialOnly ? 'checked' : '' }} onchange="toggleSocialOnlyMode(this.checked)">
                            <label class="form-check-label small fw-semibold" for="toggle-social-only">Khusus Media Sosial (tanpa Website)</label>
                        </div>

                        <div class="small fw-bold mb-2" style="color:#0f172a;">Website Tujuan</div>
                        @forelse($websiteTargets ?? [] as $wt)
                            <div class="form-check mb-1">
                                <input class="form-check-input" type="checkbox" name="website_target_ids[]" value="{{ $wt->id }}" id="wt-{{ $wt->id }}" {{ ! $isEdit && $wt->is_default_selected ? 'checked' : '' }}>
                                <label class="form-check-label small" for="wt-{{ $wt->id }}">{{ $wt->name }}</label>
                            </div>
                        @empty
                            <div class="small text-muted mb-2">Belum ada target website eksternal.</div>
                        @endforelse

                        <div class="small fw-bold mt-3 mb-2" style="color:#0f172a;">Akun Media Sosial</div>
                        @forelse($socialAccounts ?? [] as $sa)
                            @php $health = $accountHealthMap[$sa->id] ?? ['label' => 'Aktif', 'class' => 'bg-success-subtle text-success']; @endphp
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div class="form-check mb-0">
                                    <input class="form-check-input" type="checkbox" name="social_account_ids[]" value="{{ $sa->id }}" id="sa-{{ $sa->id }}">
                                    <label class="form-check-label small" for="sa-{{ $sa->id }}">{{ strtoupper($sa->platform) }} — {{ $sa->account_name }}</label>
                                </div>
                                <span class="badge {{ $health['class'] }}" style="font-size:0.65rem;">{{ $health['label'] }}</span>
                            </div>
                        @empty
                            <div class="small text-muted">Belum ada akun media sosial aktif.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        @if($isEdit)
            <div class="tab-pane fade" id="bwTabLog">
                @include('kecamatan.berita.partials._distribution-takedown-tab')
            </div>
        @endif
    </div>

    {{-- Sticky Publish Bar --}}
    <div class="position-sticky bottom-0 bg-white border rounded-3 px-3 py-2 d-flex flex-wrap justify-content-between align-items-center gap-2 shadow-sm" style="border-color:#e2e8f0;z-index:20;">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <select name="status" id="bwStatusSelect" class="form-select form-select-sm fw-semibold" style="width:auto;" onchange="document.getElementById('bwScheduleWrap').classList.toggle('d-none', this.value !== 'scheduled')">
                <option value="draft" {{ $curStatus === 'draft' ? 'selected' : '' }}>Simpan Draft</option>
                <option value="scheduled" {{ $curStatus === 'scheduled' ? 'selected' : '' }}>Jadwalkan Tayang</option>
                <option value="published" {{ $curStatus === 'published' ? 'selected' : '' }}>Terbitkan Langsung</option>
            </select>
            <div id="bwScheduleWrap" class="d-flex align-items-center gap-1 {{ $curStatus === 'scheduled' ? '' : 'd-none' }}">
                <input type="datetime-local" id="bwScheduledAt" name="scheduled_at" class="form-control form-control-sm" style="width:auto;"
                       value="{{ old('scheduled_at', $isEdit && $berita->scheduled_at ? $berita->scheduled_at->format('Y-m-d\TH:i') : '') }}">
                <button type="button" class="btn btn-light border btn-sm py-0 px-2" style="font-size:0.7rem;" onclick="bwQuickSched(0,17,0)">17:00</button>
                <button type="button" class="btn btn-light border btn-sm py-0 px-2" style="font-size:0.7rem;" onclick="bwQuickSched(1,8,0)">Besok 08:00</button>
            </div>
        </div>
        <button type="submit" class="btn btn-sm text-white fw-semibold rounded-3 px-4 py-2" style="background:#0f5c4d;">
            <i class="fas fa-save me-1"></i> {{ $isEdit ? 'Simpan Perubahan' : 'Simpan & Distribusikan' }}
        </button>
    </div>
</form>

<script>
document.getElementById('thumbnail-input')?.addEventListener('change', (evt) => {
    const [file] = evt.target.files;
    if (!file) return;
    const p = document.getElementById('preview-src');
    p.src = URL.createObjectURL(file);
    p.classList.remove('d-none');
    document.getElementById('thumb-placeholder')?.classList.add('d-none');
});
function toggleSocialOnlyMode(isSocialOnly) {
    document.querySelectorAll('input[name="website_target_ids[]"]').forEach(cb => {
        cb.disabled = isSocialOnly;
        if (isSocialOnly) cb.checked = false;
    });
}
function bwQuickSched(addDays, h, m) {
    const d = new Date(); d.setDate(d.getDate() + addDays); d.setHours(h, m, 0, 0);
    const pad = (n) => String(n).padStart(2, '0');
    document.getElementById('bwScheduledAt').value = `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}
async function runAiCompose() {
    const btn = document.getElementById('btn-ai-compose');
    const box = document.getElementById('ai-alert-box');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Menyusun...';
    box.className = 'alert py-2 px-3 small d-none mb-2';
    try {
        const res = await fetch("{{ route('kecamatan.berita.ai-compose') }}", {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            body: JSON.stringify({
                raw_notes: document.getElementById('ai-raw-notes')?.value || '',
                what: document.getElementById('ai-what')?.value || '',
                who: document.getElementById('ai-who')?.value || '',
                when: document.getElementById('ai-when')?.value || '',
                where: document.getElementById('ai-where')?.value || '',
                why: document.getElementById('ai-why')?.value || '',
                how: document.getElementById('ai-how')?.value || '',
                kategori: document.getElementById('input-kategori')?.value || '',
            }),
        });
        const json = await res.json();
        if (!res.ok || !json.success) throw new Error(json.message || 'Gagal menyusun AI.');
        const d = json.data;
        document.getElementById('input-judul').value = d.judul || '';
        document.getElementById('input-ringkasan').value = d.ringkasan || '';
        document.getElementById('editor').value = d.konten_html || '';
        if (d.kategori_saran) document.getElementById('input-kategori').value = d.kategori_saran;
        if (d.social_captions && typeof window.fillSocialCaptionsCard === 'function') window.fillSocialCaptionsCard(d.social_captions);
        box.className = 'alert alert-success py-2 px-3 small mb-2';
        box.textContent = 'Draf berita 5W+1H & caption medsos berhasil disusun.';
    } catch (err) {
        box.className = 'alert alert-danger py-2 px-3 small mb-2';
        box.textContent = err.message;
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-sparkles me-1"></i>Susun Draf dengan AI';
    }
}
</script>

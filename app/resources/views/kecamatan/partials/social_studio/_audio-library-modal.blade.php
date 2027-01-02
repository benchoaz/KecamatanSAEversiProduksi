{{-- Modal Pustaka Musik (Soundtrack BGM) & Profil Suara (Voice Over AI) Dinamis --}}
<div class="modal fade" id="audioLibraryModal" tabindex="-1" aria-labelledby="almTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content rounded-4 border shadow-sm" style="border-color:#e2e8f0;">
            <div class="modal-header py-3 px-4 border-bottom" style="background:#f8fafc;border-color:#e2e8f0;">
                <div>
                    <h6 class="modal-title fw-bold mb-0" style="color:#0f172a;" id="almTitle">
                        <i class="fas fa-sliders-h me-2" style="color:#0f5c4d;"></i>Pustaka Musik &amp; Profil Suara Dinamis
                    </h6>
                    <div class="small" style="color:#475569;">Unggah soundtrack bebas royalti &amp; atur karakter suara AI untuk Berita dan UMKM tanpa ubah kode</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body p-4">
                <div class="border rounded-3 px-3 py-2 mb-3 small" style="background:#f8fafc;border-color:#e2e8f0;border-left:3px solid #0f5c4d;color:#334155;">
                    Alur singkat: Unggah lagu bebas hak cipta di tab <strong>Soundtrack</strong> atau atur gaya baca di tab <strong>Profil Suara</strong> &rarr; seluruh pilihan otomatis tersedia di Studio Video Berita &amp; UMKM.
                </div>

                <div id="almAlert" class="alert d-none py-2 px-3 small rounded-3 mb-3"></div>

                <ul class="nav nav-pills gap-2 mb-3" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active small fw-semibold py-1 px-3" data-bs-toggle="pill" data-bs-target="#almTracksPane" type="button">
                            <i class="fas fa-music me-1"></i>Soundtrack (BGM)
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link small fw-semibold py-1 px-3" data-bs-toggle="pill" data-bs-target="#almVoicesPane" type="button">
                            <i class="fas fa-microphone-alt me-1"></i>Profil Suara (Voice Over AI)
                        </button>
                    </li>
                </ul>

                <div class="tab-content">
                    {{-- Tab 1: Soundtrack BGM --}}
                    <div class="tab-pane fade show active" id="almTracksPane">
                        <form id="almTrackForm" class="border rounded-3 p-3 mb-3" style="background:#f8fafc;border-color:#e2e8f0;">
                            <div class="fw-bold small mb-2" style="color:#0f172a;">Tambah Soundtrack Baru</div>
                            <div class="row g-2">
                                <div class="col-md-4">
                                    <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Judul Trek *</label>
                                    <input type="text" name="title" required maxlength="120" class="form-control form-control-sm" placeholder="Contoh: Upbeat Liputan Pagi">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">File Audio (MP3/WAV/M4A/OGG ≤ 10 MB) *</label>
                                    <input type="file" name="audio_file" required accept="audio/*,.mp3,.wav,.m4a,.ogg" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Mood</label>
                                    <select name="mood_category" id="almMoodSelect" class="form-select form-select-sm"></select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Cakupan</label>
                                    <select name="domain_scope" class="form-select form-select-sm">
                                        <option value="all">Semua</option>
                                        <option value="berita">Berita</option>
                                        <option value="umkm">UMKM</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Sumber Lisensi *</label>
                                    <input type="text" name="license_source" required maxlength="120" class="form-control form-control-sm" placeholder="CC0 / YT Audio Library">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">BPM (opsional)</label>
                                    <input type="number" name="bpm" min="50" max="220" class="form-control form-control-sm" placeholder="120">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Vol. Default (dB)</label>
                                    <input type="number" name="default_volume_db" min="-28" max="-6" step="0.5" value="-14" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-5 d-flex flex-wrap align-items-end gap-3 pb-1">
                                    <label class="form-check-label small"><input type="checkbox" name="is_default_mode_a" value="1" class="form-check-input me-1">Default Mode A</label>
                                    <label class="form-check-label small"><input type="checkbox" name="is_default_mode_b" value="1" class="form-check-input me-1">Default Mode B</label>
                                </div>
                                <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2 pt-1">
                                    <label class="form-check-label small" style="color:#475569;">
                                        <input type="checkbox" name="license_confirmed" value="1" required class="form-check-input me-1">
                                        Saya menyatakan audio ini bebas hak cipta / berlisensi aman untuk media sosial resmi.
                                    </label>
                                    <button type="submit" class="btn btn-sm text-white fw-semibold rounded-3 px-3" style="background:#0f5c4d;">
                                        <i class="fas fa-upload me-1"></i>Simpan Soundtrack
                                    </button>
                                </div>
                            </div>
                        </form>

                        <div class="table-responsive border rounded-3" style="border-color:#e2e8f0;">
                            <table class="table table-sm align-middle mb-0">
                                <thead style="background:#f8fafc;">
                                    <tr class="small" style="color:#475569;">
                                        <th class="px-3 py-2">Soundtrack &amp; Lisensi</th>
                                        <th class="px-2 py-2">Mood / Scope</th>
                                        <th class="px-2 py-2">Pratinjau</th>
                                        <th class="px-2 py-2">Default</th>
                                        <th class="px-3 py-2 text-end">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="almTracksBody" class="small">
                                    <tr><td colspan="5" class="text-center py-4 text-muted">Memuat pustaka...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- Tab 2: Profil Suara AI --}}
                    <div class="tab-pane fade" id="almVoicesPane">
                        <form id="almVoiceForm" class="border rounded-3 p-3 mb-3" style="background:#f8fafc;border-color:#e2e8f0;">
                            <div class="fw-bold small mb-2" style="color:#0f172a;">Tambah Profil Suara Baru (Gemini TTS)</div>
                            <div class="row g-2">
                                <div class="col-md-4">
                                    <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Nama Persona *</label>
                                    <input type="text" name="name" required maxlength="100" class="form-control form-control-sm" placeholder="Contoh: Host Berita Enerjik">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Voice Gemini TTS *</label>
                                    <select name="voice_name" id="almVoiceCatalog" class="form-select form-select-sm"></select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Cakupan</label>
                                    <select name="domain_scope" class="form-select form-select-sm">
                                        <option value="all">Semua</option>
                                        <option value="berita">Berita</option>
                                        <option value="umkm">UMKM</option>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Kecepatan</label>
                                    <input type="number" name="speaking_rate" min="0.85" max="1.20" step="0.05" value="1.00" class="form-control form-control-sm">
                                </div>
                                <div class="col-12">
                                    <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Arahan Gaya Baca (Bahasa Indonesia) *</label>
                                    <textarea name="style_instruction" rows="2" required maxlength="600" class="form-control form-control-sm" placeholder="Bacakan dengan nada lugas, ramah, dan artikulasi jelas dalam Bahasa Indonesia alami:"></textarea>
                                </div>
                                <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                    <div class="d-flex gap-3">
                                        <label class="form-check-label small"><input type="checkbox" name="is_default_berita" value="1" class="form-check-input me-1">Default Berita</label>
                                        <label class="form-check-label small"><input type="checkbox" name="is_default_umkm" value="1" class="form-check-input me-1">Default UMKM</label>
                                    </div>
                                    <button type="submit" class="btn btn-sm text-white fw-semibold rounded-3 px-3" style="background:#0f5c4d;">
                                        <i class="fas fa-plus me-1"></i>Simpan Profil Suara
                                    </button>
                                </div>
                            </div>
                        </form>

                        <div class="table-responsive border rounded-3" style="border-color:#e2e8f0;">
                            <table class="table table-sm align-middle mb-0">
                                <thead style="background:#f8fafc;">
                                    <tr class="small" style="color:#475569;">
                                        <th class="px-3 py-2">Persona &amp; Voice</th>
                                        <th class="px-2 py-2">Cakupan &amp; Gaya</th>
                                        <th class="px-2 py-2">Sampel</th>
                                        <th class="px-3 py-2 text-end">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="almVoicesBody" class="small">
                                    <tr><td colspan="4" class="text-center py-4 text-muted">Memuat profil suara...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="{{ asset('js/social-audio-library.js') }}?v=20270102.2" defer></script>

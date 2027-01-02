{{-- Unified Short-Video & Dynamic Audio Studio Modal (Berita & UMKM) --}}
<div class="modal fade" id="unifiedVideoStudioModal" tabindex="-1" aria-labelledby="uvsTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content rounded-4 border shadow-sm" style="border-color:#e2e8f0;">
            <div class="modal-header py-3 px-4 border-bottom" style="background:#f8fafc;border-color:#e2e8f0;">
                <div>
                    <h6 class="modal-title fw-bold mb-0" style="color:#0f172a;" id="uvsTitle">
                        <i class="fas fa-film me-2" style="color:#0f5c4d;"></i>Studio Video &amp; Audio Dinamis (9:16)
                    </h6>
                    <div class="small" style="color:#475569;" id="uvsSubtitle">Rakit video Reels/TikTok/WA Status dari foto &amp; klip HP dalam 3 langkah</div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-3 fw-semibold" style="font-size:0.75rem;"
                            onclick="window.openAudioLibraryModal && window.openAudioLibraryModal()">
                        <i class="fas fa-music me-1"></i>Kelola Pustaka Musik &amp; Suara
                    </button>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
            </div>

            <div class="modal-body p-4" style="background:#ffffff;">
                <div class="row g-2 mb-3" aria-label="Urutan kerja studio video">
                    @foreach([
                        ['01', 'Bahan & Mode', 'Pilih A/B/C, atur urutan foto/klip'],
                        ['02', 'Teks Layar', 'Klik Auto-Isi 1-Klik, sunting seperlunya'],
                        ['03', 'Musik & Suara', 'Pilih BGM & opsional VO (AI/Mic/Upload)'],
                        ['04', 'Render & Kirim', 'Klik Render, cek Safe-Zone, kirim WA'],
                    ] as [$sNum, $sTitle, $sDesc])
                        <div class="col-6 col-lg-3">
                            <div class="h-100 border rounded-2 px-2 py-2" style="background:#f8fafc;border-color:#e2e8f0;">
                                <div class="d-flex align-items-center gap-1 mb-0">
                                    <span class="badge" style="background:#eef6f4;color:#0f5c4d;border:1px solid #cce3dd;font-variant-numeric:tabular-nums;font-size:0.66rem;">{{ $sNum }}</span>
                                    <span class="fw-bold" style="color:#0f172a;font-size:0.73rem;">{{ $sTitle }}</span>
                                </div>
                                <div style="color:#475569;font-size:0.68rem;line-height:1.3;">{{ $sDesc }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div id="uvsAlert" class="alert d-none py-2 px-3 small rounded-3 mb-3"></div>

                <div class="row g-4">
                    {{-- Kolom Kiri: Sticky Preview 9:16 & Kirim WA Pimpinan --}}
                    <div class="col-lg-4">
                        <div class="border rounded-3 p-3 h-100 d-flex flex-column" style="background:#f8fafc;border-color:#e2e8f0;">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="fw-bold small" style="color:#0f172a;">Pratinjau 9:16</span>
                                <span id="uvsStatusBadge" class="badge bg-secondary-subtle text-secondary">Siap</span>
                            </div>

                            <div class="position-relative mx-auto rounded-3 overflow-hidden border bg-dark d-flex align-items-center justify-content-center"
                                 style="width:100%;max-width:240px;aspect-ratio:9/16;min-height:360px;border-color:#cbd5e1;">
                                <video id="uvsVideoPreview" controls playsinline class="w-100 h-100 d-none" style="object-fit:cover;"></video>
                                <div id="uvsVideoEmpty" class="text-center text-white-50 p-3 small">
                                    <i class="fas fa-photo-video fa-2x mb-2 opacity-50"></i>
                                    <div class="text-start mx-auto" style="max-width:190px;font-size:0.72rem;line-height:1.5;">
                                        <div>1. Pilih mode &amp; cek urutan bahan</div>
                                        <div>2. Klik <strong>Auto-Isi 1-Klik</strong></div>
                                        <div>3. Pilih musik/VO lalu klik <strong>Render Video 9:16</strong></div>
                                    </div>
                                </div>
                                <div id="uvsSafeGuide" class="position-absolute top-0 start-0 w-100 h-100 pe-none d-none" style="border:2px dashed rgba(255,255,255,0.45);">
                                    <div style="position:absolute;top:0;left:0;right:0;height:14%;background:rgba(217,119,6,0.18);border-bottom:1px dashed rgba(255,255,255,0.5);"></div>
                                    <div style="position:absolute;bottom:0;left:0;right:0;height:25%;background:rgba(217,119,6,0.18);border-top:1px dashed rgba(255,255,255,0.5);"></div>
                                    <div style="position:absolute;top:14%;bottom:25%;right:0;width:15%;background:rgba(217,119,6,0.14);border-left:1px dashed rgba(255,255,255,0.4);"></div>
                                    <div style="position:absolute;top:15%;left:8px;right:18%;font-size:0.62rem;color:#fff;text-shadow:0 1px 2px #000;">Area Aman Teks</div>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between align-items-center mt-2">
                                <div class="form-check form-switch small mb-0">
                                    <input class="form-check-input" type="checkbox" id="uvsToggleGuide" checked>
                                    <label class="form-check-label small" style="color:#475569;" for="uvsToggleGuide">Safe-Zone</label>
                                </div>
                                <span id="uvsMetaInfo" class="small" style="color:#475569;font-variant-numeric:tabular-nums;font-size:0.72rem;">-</span>
                            </div>

                            <div class="d-grid gap-2 mt-3">
                                <a id="uvsDownloadFinal" href="#" download class="btn btn-outline-secondary btn-sm rounded-3 fw-semibold d-none">
                                    <i class="fas fa-download me-1"></i>Unduh MP4 Final
                                </a>
                                <div class="border-top pt-2 mt-1" style="border-color:#e2e8f0;">
                                    <label class="form-label mb-1 fw-semibold" style="font-size:0.72rem;color:#475569;">Kirim Preview ke WA Pimpinan / Admin</label>
                                    <div class="input-group input-group-sm">
                                        <input type="text" id="uvsWaPhone" class="form-control" placeholder="0812xxxx">
                                        <button type="button" id="uvsBtnSendWa" class="btn btn-outline-success fw-semibold" disabled>
                                            <i class="fab fa-whatsapp me-1"></i>Kirim
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Kolom Kanan: 3 Langkah Linear Operator --}}
                    <div class="col-lg-8 d-flex flex-column gap-3">
                        {{-- Langkah 1: Mode & Susun Bahan --}}
                        <div class="border rounded-3 p-3" style="border-color:#e2e8f0;">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <span class="fw-bold small" style="color:#0f172a;">1. Pilih Mode Output &amp; Urutkan Bahan (maks 12 foto + 2 klip)</span>
                                <span id="uvsMediaCount" class="badge bg-light border text-dark" style="font-variant-numeric:tabular-nums;">0 media</span>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-md-4">
                                    <label class="border rounded-3 p-2 d-block h-100 uvs-mode-card" style="cursor:pointer;border-color:#0f5c4d;background:#eef6f4;">
                                        <input type="radio" name="uvsMode" value="montage_beat" class="form-check-input me-1" checked>
                                        <strong class="small" style="color:#0f172a;">Mode A — Montage Beat</strong>
                                        <div class="text-muted mt-1" style="font-size:0.7rem;">Intro cepat, 3-strip teaser, foto/klip + musik, closing resmi.</div>
                                    </label>
                                </div>
                                <div class="col-md-4">
                                    <label class="border rounded-3 p-2 d-block h-100 uvs-mode-card" style="cursor:pointer;border-color:#e2e8f0;background:#fff;">
                                        <input type="radio" name="uvsMode" value="editorial_vo" class="form-check-input me-1">
                                        <strong class="small" style="color:#0f172a;">Mode B — Narasi + VO</strong>
                                        <div class="text-muted mt-1" style="font-size:0.7rem;">VO jadi patokan durasi + subtitle .ass + BGM auto-ducking.</div>
                                    </label>
                                </div>
                                <div class="col-md-4">
                                    <label class="border rounded-3 p-2 d-block h-100 uvs-mode-card" style="cursor:pointer;border-color:#e2e8f0;background:#fff;">
                                        <input type="radio" name="uvsMode" value="raw_overlay" class="form-check-input me-1">
                                        <strong class="small" style="color:#0f172a;">Mode C — Raw Video</strong>
                                        <div class="text-muted mt-1" style="font-size:0.7rem;">1 klip video mentah HP/AI + teks safe-zone + audio.</div>
                                    </label>
                                </div>
                            </div>
                            <div id="uvsMediaTray" class="d-flex flex-wrap gap-2"></div>
                            <div class="mt-2" style="color:#475569;font-size:0.71rem;">
                                Tips: Gunakan panah <code>&lt;</code> <code>&gt;</code> untuk mengatur urutan tampil. Foto mendatar (landscape) otomatis diberi bingkai latar blur agar tidak terpotong.
                            </div>
                        </div>

                        {{-- Langkah 2: Auto-Storyboard & Edit Teks --}}
                        <div class="border rounded-3 p-3" style="border-color:#e2e8f0;">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <span class="fw-bold small" style="color:#0f172a;">2. Storyboard &amp; Teks Layar</span>
                                <button type="button" id="uvsBtnAutoStory" class="btn btn-outline-secondary btn-sm rounded-3 py-0 px-2 fw-semibold" style="font-size:0.74rem;">
                                    <i class="fas fa-magic me-1"></i>Auto-Isi 1-Klik
                                </button>
                            </div>
                            <div id="uvsStoryModeA">
                                <div class="row g-2 mb-2">
                                    <div class="col-md-4">
                                        <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Tanggal Intro</label>
                                        <input type="text" id="uvsIntroDate" maxlength="32" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Label Kegiatan</label>
                                        <input type="text" id="uvsIntroTitle" maxlength="28" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Badge Closing</label>
                                        <input type="text" id="uvsCloseBadge" maxlength="30" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Judul Closing (Baris 1)</label>
                                        <input type="text" id="uvsCloseLine1" maxlength="32" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Atribusi / Pimpinan (Opsional)</label>
                                        <input type="text" id="uvsCloseLeader" maxlength="50" class="form-control form-control-sm">
                                    </div>
                                </div>
                                <div id="uvsSlideTexts" class="d-flex flex-column gap-1" style="max-height:150px;overflow-y:auto;"></div>
                            </div>
                            <div id="uvsStoryModeB" class="d-none">
                                <label class="form-label mb-1 small" style="color:#475569;">Naskah Voice Over &amp; Subtitle (otomatis dipecah maks 2 baris × 42 char)</label>
                                <textarea id="uvsVoScript" rows="3" maxlength="600" class="form-control form-control-sm"></textarea>
                            </div>
                        </div>

                        {{-- Langkah 3: Soundtrack & Voice Over Dinamis --}}
                        <div class="border rounded-3 p-3" style="border-color:#e2e8f0;">
                            <div class="fw-bold small mb-2" style="color:#0f172a;">3. Soundtrack (BGM) &amp; Voice Over (VO) Dinamis</div>
                            <div class="row g-2 mb-2 align-items-end">
                                <div class="col-md-6">
                                    <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Pilih Soundtrack dari Pustaka</label>
                                    <div class="input-group input-group-sm">
                                        <select id="uvsBgmSelect" class="form-select">
                                            <option value="">Tanpa Musik</option>
                                        </select>
                                        <button type="button" id="uvsBtnBgmPlay" class="btn btn-outline-secondary" title="Putar pratinjau">
                                            <i class="fas fa-play"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label mb-1" style="font-size:0.72rem;color:#475569;">Atau Unggah Lagu Khusus (One-Off)</label>
                                    <input type="file" id="uvsOneOffBgm" accept="audio/*,.mp3,.wav,.m4a,.ogg" class="form-control form-control-sm">
                                </div>
                            </div>
                            <audio id="uvsBgmPlayer" class="w-100 d-none mb-2" controls style="height:32px;"></audio>

                            <div class="row g-2 mb-3">
                                <div class="col-6 col-md-3">
                                    <label class="form-label mb-1" style="font-size:0.71rem;color:#475569;">Mulai (dtk ke-)</label>
                                    <input type="number" id="uvsBgmOffset" min="0" max="180" step="0.5" value="0" class="form-control form-control-sm">
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label mb-1" style="font-size:0.71rem;color:#475569;">Volume BGM</label>
                                    <select id="uvsBgmVol" class="form-select form-select-sm">
                                        <option value="-20">Pelan (-20 dB)</option>
                                        <option value="-14" selected>Sedang (-14 dB)</option>
                                        <option value="-10">Kuat (-10 dB)</option>
                                    </select>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label mb-1" style="font-size:0.71rem;color:#475569;">Audio Klip HP</label>
                                    <select id="uvsClipAudio" class="form-select form-select-sm">
                                        <option value="mute" selected>Bisukan</option>
                                        <option value="ambient">Ambient 15%</option>
                                        <option value="full">Asli 100%</option>
                                    </select>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label mb-1" style="font-size:0.71rem;color:#475569;">Fade-Out (dtk)</label>
                                    <input type="number" id="uvsFadeOut" min="0" max="3" step="0.5" value="1.5" class="form-control form-control-sm">
                                </div>
                            </div>

                            <div class="border-top pt-2" style="border-color:#e2e8f0;">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <span class="small fw-semibold" style="color:#0f172a;">Sumber Voice Over</span>
                                    <div class="btn-group btn-group-sm" role="group">
                                        <input type="radio" class="btn-check" name="uvsVoSource" id="uvsVoNone" value="none" checked>
                                        <label class="btn btn-outline-secondary" for="uvsVoNone" style="font-size:0.72rem;">Tanpa VO</label>
                                        <input type="radio" class="btn-check" name="uvsVoSource" id="uvsVoTts" value="gemini_tts">
                                        <label class="btn btn-outline-secondary" for="uvsVoTts" style="font-size:0.72rem;">AI Suara</label>
                                        <input type="radio" class="btn-check" name="uvsVoSource" id="uvsVoMic" value="mic_record">
                                        <label class="btn btn-outline-secondary" for="uvsVoMic" style="font-size:0.72rem;">Rekam Mic</label>
                                        <input type="radio" class="btn-check" name="uvsVoSource" id="uvsVoUpload" value="upload">
                                        <label class="btn btn-outline-secondary" for="uvsVoUpload" style="font-size:0.72rem;">Unggah Audio</label>
                                    </div>
                                </div>

                                <div id="uvsVoPanelTts" class="d-none">
                                    <div class="row g-2 align-items-center">
                                        <div class="col-md-5">
                                            <select id="uvsVoiceProfile" class="form-select form-select-sm"></select>
                                        </div>
                                        <div class="col-md-3">
                                            <input type="number" id="uvsVoiceSpeed" min="0.85" max="1.20" step="0.05" value="1.00" class="form-control form-control-sm" title="Kecepatan bicara">
                                        </div>
                                        <div class="col-md-4 d-grid">
                                            <button type="button" id="uvsBtnGenVo" class="btn btn-outline-primary btn-sm fw-semibold">
                                                <i class="fas fa-volume-up me-1"></i>Buat Suara AI
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div id="uvsVoPanelMic" class="d-none">
                                    <button type="button" id="uvsBtnRecStart" class="btn btn-danger btn-sm fw-semibold"><i class="fas fa-microphone me-1"></i>Mulai Rekam</button>
                                    <button type="button" id="uvsBtnRecStop" class="btn btn-dark btn-sm fw-semibold d-none"><i class="fas fa-stop me-1"></i>Selesai Rekam</button>
                                    <span id="uvsRecTimer" class="small fw-semibold text-danger ms-2 d-none">00:00</span>
                                </div>
                                <div id="uvsVoPanelUpload" class="d-none">
                                    <input type="file" id="uvsVoFile" accept="audio/*,.mp3,.wav,.m4a,.ogg,.webm,.opus" class="form-control form-control-sm">
                                </div>
                                <audio id="uvsVoPlayer" class="w-100 d-none mt-2" controls style="height:32px;"></audio>
                                <div class="mt-1" style="color:#475569;font-size:0.7rem;">
                                    Jika AI Suara belum aktif, gunakan <strong>Rekam Mic</strong> atau <strong>Unggah Audio</strong> langsung.
                                </div>
                                <div class="form-check form-switch mt-2 mb-0">
                                    <input class="form-check-input" type="checkbox" id="uvsDucking" checked>
                                    <label class="form-check-label small" style="color:#475569;" for="uvsDucking">Auto-ducking (kecilkan musik otomatis saat VO berbicara)</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer py-2 px-4 border-top justify-content-between" style="background:#f8fafc;border-color:#e2e8f0;">
                <span class="small" style="color:#475569;"><i class="fas fa-shield-alt me-1" style="color:#0f5c4d;"></i>Render di worker terisolasi (720×1280, -16 LUFS, +faststart).</span>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-3" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" id="uvsBtnRender" class="btn btn-sm text-white fw-semibold rounded-3 px-4" style="background:#0f5c4d;">
                        <i class="fas fa-play-circle me-1"></i>Render Video 9:16
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="{{ asset('js/social-video-studio.js') }}?v=20270102.3" defer></script>

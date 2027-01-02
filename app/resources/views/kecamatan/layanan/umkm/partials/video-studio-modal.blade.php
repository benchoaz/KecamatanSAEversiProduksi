{{-- Studio Video: Voice Over & Text Overlay Modal (Tahap 1 & Tahap 2) --}}
<div class="modal fade" id="videoStudioModal" tabindex="-1" aria-labelledby="videoStudioTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header py-3 px-4 border-bottom" style="background:#f8fafc;">
                <div>
                    <h6 class="modal-title fw-bold text-slate-900 mb-0" id="videoStudioTitle">
                        <i class="fas fa-microphone-alt me-2" style="color:#0f5c4d;"></i>Studio Video — Voice Over &amp; Text Overlay
                    </h6>
                    <div class="text-slate-500 small" id="vsSubtitle">Tambahkan teks Safe-Zone TikTok/Reels &amp; suara narator ke video promosi</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body p-4">
                <div id="vsAlert" class="alert d-none py-2 px-3 small rounded-3 mb-3"></div>

                <div class="row g-4">
                    {{-- Kolom Kiri: Video Mentah & Pratinjau 9:16 Safe-Zone --}}
                    <div class="col-lg-5">
                        <div class="border rounded-4 p-3 bg-light h-100 d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="fw-bold small text-slate-800">1. Video Mentah (9:16, maks 20 MB / 20 dtk)</span>
                                <span id="vsStatusBadge" class="badge bg-secondary-subtle text-secondary">Siap</span>
                            </div>

                            <input type="file" id="vsRawVideoInput" accept="video/mp4,video/quicktime" class="form-control form-control-sm rounded-3 mb-2">

                            <div class="position-relative mx-auto rounded-4 overflow-hidden border bg-dark flex-grow-1 d-flex align-items-center justify-content-center" style="width:100%;max-width:250px;aspect-ratio:9/16;min-height:360px;">
                                <video id="vsVideoPreview" controls playsinline class="w-100 h-100 d-none" style="object-fit:cover;"></video>
                                <div id="vsVideoEmpty" class="text-center text-white-50 p-3 small">
                                    <i class="fas fa-film fa-2x mb-2 opacity-50"></i>
                                    <div>Unggah video MP4 hasil AI di atas untuk melihat pratinjau.</div>
                                </div>
                                {{-- Safe Zone Overlay Guide --}}
                                <div id="vsSafeGuide" class="position-absolute top-0 start-0 w-100 h-100 pe-none d-none" style="border:2px dashed rgba(255,255,255,0.45);">
                                    <div style="position:absolute;top:0;left:0;right:0;height:15%;background:rgba(220,38,38,0.18);border-bottom:1px dashed rgba(255,255,255,0.5);"></div>
                                    <div style="position:absolute;bottom:0;left:0;right:0;height:25%;background:rgba(220,38,38,0.18);border-top:1px dashed rgba(255,255,255,0.5);"></div>
                                    <div style="position:absolute;top:15%;bottom:25%;right:0;width:15%;background:rgba(220,38,38,0.15);border-left:1px dashed rgba(255,255,255,0.4);"></div>
                                    <div style="position:absolute;top:16%;left:8px;right:18%;font-size:0.63rem;color:#fff;text-shadow:0 1px 2px #000;">Area Aman Teks TikTok &amp; Reels</div>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between align-items-center mt-2">
                                <div class="form-check form-switch small mb-0">
                                    <input class="form-check-input" type="checkbox" id="vsToggleGuide" checked>
                                    <label class="form-check-label text-slate-600" for="vsToggleGuide">Garis Safe-Zone</label>
                                </div>
                                <a id="vsDownloadFinal" href="#" download class="btn btn-outline-secondary btn-sm py-0 px-2 rounded-2 d-none" style="font-size:0.72rem;">
                                    <i class="fas fa-download me-1"></i>Unduh MP4 Final
                                </a>
                            </div>
                        </div>
                    </div>

                    {{-- Kolom Kanan: 3 Slot Teks Overlay & Voice Over --}}
                    <div class="col-lg-7">
                        {{-- Bagian 2: Teks Overlay --}}
                        <div class="border rounded-4 p-3 mb-3 bg-white">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <span class="fw-bold small text-slate-800">2. Teks Overlay Aman TikTok/Reels (3 Slot Berwaktu)</span>
                                <select id="vsTextStyle" class="form-select form-select-sm rounded-3" style="max-width:220px;font-size:0.75rem;">
                                    @foreach(config('umkm_prompt.video_studio.text_styles', []) as $tsKey => $tsLabel)
                                        <option value="{{ $tsKey }}">{{ $tsLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="row g-2">
                                <div class="col-12">
                                    <label class="form-label mb-1 small fw-semibold text-slate-600">Hook 0–3 detik <span class="text-slate-400 fw-normal">(maks 48 karakter)</span></label>
                                    <input type="text" id="vsHookText" maxlength="48" class="form-control form-control-sm rounded-3" placeholder="Keripik Renyah Asli {{ appProfile()->sampleDesaNames(1)[0] ?? 'Desa Lokal' }}!">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label mb-1 small fw-semibold text-slate-600">Info Harga &amp; Desa <span class="text-slate-400 fw-normal">(tengah)</span></label>
                                    <input type="text" id="vsInfoText" maxlength="54" class="form-control form-control-sm rounded-3" placeholder="Rp 15.000 · Desa {{ appProfile()->sampleDesaNames(1)[0] ?? 'Sukamaju' }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label mb-1 small fw-semibold text-slate-600">CTA Penutup <span class="text-slate-400 fw-normal">(3 detik terakhir)</span></label>
                                    <input type="text" id="vsCtaText" maxlength="54" class="form-control form-control-sm rounded-3" placeholder="Pesan WA — Klik Link di Bio / Komentar">
                                </div>
                            </div>
                        </div>

                        {{-- Bagian 3: Voice Over --}}
                        <div class="border rounded-4 p-3 bg-white">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <span class="fw-bold small text-slate-800">3. Voice Over (Narasi Bahasa Indonesia)</span>
                                <div class="btn-group btn-group-sm" role="group">
                                    <input type="radio" class="btn-check" name="vsVoSource" id="vsSrcGemini" value="gemini_tts" checked>
                                    <label class="btn btn-outline-secondary" for="vsSrcGemini" style="font-size:0.73rem;">AI Gemini</label>

                                    <input type="radio" class="btn-check" name="vsVoSource" id="vsSrcMic" value="mic_record">
                                    <label class="btn btn-outline-secondary" for="vsSrcMic" style="font-size:0.73rem;">Rekam Mic</label>

                                    <input type="radio" class="btn-check" name="vsVoSource" id="vsSrcUpload" value="upload">
                                    <label class="btn btn-outline-secondary" for="vsSrcUpload" style="font-size:0.73rem;">Unggah Audio</label>

                                    <input type="radio" class="btn-check" name="vsVoSource" id="vsSrcNone" value="none">
                                    <label class="btn btn-outline-secondary" for="vsSrcNone" style="font-size:0.73rem;">Tanpa VO</label>
                                </div>
                            </div>

                            {{-- Panel AI Gemini TTS --}}
                            <div id="vsPanelGemini">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label mb-0 small text-slate-600">Naskah Narasi (5 dtk ≈ 12 kata · 10 dtk ≈ 25 kata · 15 dtk ≈ 38 kata)</label>
                                    <span id="vsWordCount" class="badge bg-light text-slate-700 border">0 kata</span>
                                </div>
                                <textarea id="vsVoScript" rows="3" maxlength="450" class="form-control form-control-sm rounded-3 mb-2"></textarea>
                                <div class="d-flex flex-wrap gap-2 align-items-center">
                                    <select id="vsVoStyle" class="form-select form-select-sm rounded-3" style="max-width:230px;font-size:0.75rem;">
                                        @foreach(config('umkm_prompt.video_studio.tts_voices', []) as $vKey => $vCfg)
                                            <option value="{{ $vKey }}">{{ $vCfg['label'] ?? $vKey }}</option>
                                        @endforeach
                                    </select>
                                    <button type="button" id="vsBtnGenerateVo" class="btn btn-outline-primary btn-sm rounded-3 fw-semibold" style="font-size:0.76rem;">
                                        <i class="fas fa-volume-up me-1"></i>Buat &amp; Dengar Suara AI
                                    </button>
                                </div>
                            </div>

                            {{-- Panel Rekam Mikrofon Browser --}}
                            <div id="vsPanelMic" class="d-none">
                                <div class="small text-slate-600 mb-2">Rekam suara asli operator / logat lokal langsung dari mikrofon browser (gratis, tanpa kuota AI).</div>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <button type="button" id="vsBtnRecStart" class="btn btn-danger btn-sm rounded-3 fw-semibold" style="font-size:0.76rem;">
                                        <i class="fas fa-microphone me-1"></i>Mulai Rekam
                                    </button>
                                    <button type="button" id="vsBtnRecStop" class="btn btn-dark btn-sm rounded-3 fw-semibold d-none" style="font-size:0.76rem;">
                                        <i class="fas fa-stop me-1"></i>Selesai Rekam
                                    </button>
                                    <span id="vsRecTimer" class="small fw-semibold text-danger d-none">00:00</span>
                                </div>
                            </div>

                            {{-- Panel Unggah Audio --}}
                            <div id="vsPanelUpload" class="d-none">
                                <div class="small text-slate-600 mb-2">Unggah file rekaman suara (MP3, WAV, M4A, WebM — maks 5 MB).</div>
                                <input type="file" id="vsVoFileInput" accept="audio/*,.mp3,.wav,.m4a,.webm,.ogg" class="form-control form-control-sm rounded-3">
                            </div>

                            {{-- Panel Tanpa VO --}}
                            <div id="vsPanelNone" class="d-none">
                                <div class="small text-slate-500">Video hanya akan ditempel 3 lapis teks overlay tanpa tambahan narasi suara.</div>
                            </div>

                            {{-- Audio Preview Player --}}
                            <div id="vsAudioWrap" class="mt-3 pt-2 border-top d-none">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="small fw-semibold text-slate-700"><i class="fas fa-headphones me-1 text-success"></i>Pratinjau Audio Voice Over</span>
                                    <a id="vsDownloadVo" href="#" download class="small text-decoration-none">Unduh Audio</a>
                                </div>
                                <audio id="vsAudioPreview" controls class="w-100" style="height:36px;"></audio>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer py-2 px-4 border-top justify-content-between" style="background:#f8fafc;">
                <div class="small text-slate-500">
                    <i class="fas fa-shield-alt me-1 text-success"></i>Render berjalan di worker terisolasi (720×1280) agar Bot WA &amp; Web tetap cepat.
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-3" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" id="vsBtnRender" class="btn btn-sm text-white fw-semibold rounded-3 px-3" style="background:#0f5c4d;">
                        <i class="fas fa-magic me-1"></i>Gabungkan VO &amp; Teks ke Video
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('videoStudioModal');
    if (!modalEl) return;

    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
    const alertEl = document.getElementById('vsAlert');
    const subEl = document.getElementById('vsSubtitle');
    const badgeEl = document.getElementById('vsStatusBadge');
    const rawInput = document.getElementById('vsRawVideoInput');
    const videoEl = document.getElementById('vsVideoPreview');
    const emptyEl = document.getElementById('vsVideoEmpty');
    const safeGuide = document.getElementById('vsSafeGuide');
    const toggleGuide = document.getElementById('vsToggleGuide');
    const dlFinal = document.getElementById('vsDownloadFinal');
    const textStyleEl = document.getElementById('vsTextStyle');
    const hookEl = document.getElementById('vsHookText');
    const infoEl = document.getElementById('vsInfoText');
    const ctaEl = document.getElementById('vsCtaText');
    const scriptEl = document.getElementById('vsVoScript');
    const wordCountEl = document.getElementById('vsWordCount');
    const voStyleEl = document.getElementById('vsVoStyle');
    const voFileInput = document.getElementById('vsVoFileInput');
    const audioWrap = document.getElementById('vsAudioWrap');
    const audioEl = document.getElementById('vsAudioPreview');
    const dlVo = document.getElementById('vsDownloadVo');
    const btnGenVo = document.getElementById('vsBtnGenerateVo');
    const btnRender = document.getElementById('vsBtnRender');
    const btnRecStart = document.getElementById('vsBtnRecStart');
    const btnRecStop = document.getElementById('vsBtnRecStop');
    const recTimerEl = document.getElementById('vsRecTimer');

    let currentCfg = null;
    let pollTimer = null;
    let mediaRecorder = null;
    let recChunks = [];
    let recBlob = null;
    let recInterval = null;
    let recSeconds = 0;

    function showAlert(type, msg) {
        alertEl.className = 'alert alert-' + type + ' py-2 px-3 small rounded-3 mb-3';
        alertEl.textContent = msg;
        alertEl.classList.remove('d-none');
    }
    function clearAlert() {
        alertEl.classList.add('d-none');
    }
    function updateWordCount() {
        const words = (scriptEl.value || '').trim().split(/\s+/).filter(Boolean).length;
        wordCountEl.textContent = words + ' kata';
    }
    function setBadge(status) {
        const map = {
            idle: ['Siap', 'bg-secondary-subtle text-secondary'],
            queued: ['Mengantre...', 'bg-warning-subtle text-warning-emphasis'],
            processing: ['Merender...', 'bg-primary-subtle text-primary'],
            ready: ['Video Final Siap ✓', 'bg-success-subtle text-success'],
            failed: ['Gagal Render', 'bg-danger-subtle text-danger'],
        };
        const [label, cls] = map[status] || map.idle;
        badgeEl.textContent = label;
        badgeEl.className = 'badge ' + cls;
    }
    function showVideo(url, isFinal) {
        if (url) {
            videoEl.src = url;
            videoEl.classList.remove('d-none');
            emptyEl.classList.add('d-none');
            safeGuide.classList.toggle('d-none', !toggleGuide.checked);
            if (isFinal) {
                dlFinal.href = url;
                dlFinal.classList.remove('d-none');
            } else {
                dlFinal.classList.add('d-none');
            }
        } else {
            videoEl.removeAttribute('src');
            videoEl.classList.add('d-none');
            emptyEl.classList.remove('d-none');
            safeGuide.classList.add('d-none');
            dlFinal.classList.add('d-none');
        }
    }
    function showAudio(url) {
        if (url) {
            audioEl.src = url;
            dlVo.href = url;
            audioWrap.classList.remove('d-none');
        } else {
            audioWrap.classList.add('d-none');
        }
    }
    function getSelectedVoSource() {
        return document.querySelector('input[name="vsVoSource"]:checked')?.value || 'gemini_tts';
    }
    function syncVoPanels() {
        const src = getSelectedVoSource();
        document.getElementById('vsPanelGemini').classList.toggle('d-none', src !== 'gemini_tts');
        document.getElementById('vsPanelMic').classList.toggle('d-none', src !== 'mic_record');
        document.getElementById('vsPanelUpload').classList.toggle('d-none', src !== 'upload');
        document.getElementById('vsPanelNone').classList.toggle('d-none', src !== 'none');
    }
    document.querySelectorAll('input[name="vsVoSource"]').forEach(r => r.addEventListener('change', syncVoPanels));
    scriptEl.addEventListener('input', updateWordCount);
    toggleGuide.addEventListener('change', function () {
        if (!videoEl.classList.contains('d-none')) {
            safeGuide.classList.toggle('d-none', !toggleGuide.checked);
        }
    });

    rawInput.addEventListener('change', function () {
        const f = rawInput.files[0];
        if (!f) return;
        if (f.size > 20 * 1024 * 1024) {
            showAlert('danger', 'Ukuran video maksimal 20 MB.');
            rawInput.value = '';
            return;
        }
        clearAlert();
        showVideo(URL.createObjectURL(f), false);
    });

    // Browser Mic Recording
    btnRecStart.addEventListener('click', async function () {
        clearAlert();
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            showAlert('warning', 'Browser ini tidak mendukung perekaman mikrofon. Gunakan tab AI Gemini atau Unggah Audio.');
            return;
        }
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            recChunks = [];
            recBlob = null;
            mediaRecorder = new MediaRecorder(stream);
            mediaRecorder.ondataavailable = e => { if (e.data.size > 0) recChunks.push(e.data); };
            mediaRecorder.onstop = () => {
                stream.getTracks().forEach(t => t.stop());
                recBlob = new Blob(recChunks, { type: 'audio/webm' });
                showAudio(URL.createObjectURL(recBlob));
                showAlert('success', 'Rekaman suara siap! Putar pratinjau di bawah lalu klik Gabungkan VO & Teks.');
            };
            mediaRecorder.start();
            recSeconds = 0;
            recTimerEl.textContent = '00:00';
            recTimerEl.classList.remove('d-none');
            btnRecStart.classList.add('d-none');
            btnRecStop.classList.remove('d-none');
            recInterval = setInterval(() => {
                recSeconds++;
                const mm = String(Math.floor(recSeconds / 60)).padStart(2, '0');
                const ss = String(recSeconds % 60).padStart(2, '0');
                recTimerEl.textContent = mm + ':' + ss;
                if (recSeconds >= 20) btnRecStop.click();
            }, 1000);
        } catch (err) {
            showAlert('danger', 'Izin mikrofon ditolak atau tidak tersedia.');
        }
    });
    btnRecStop.addEventListener('click', function () {
        if (mediaRecorder && mediaRecorder.state !== 'inactive') {
            mediaRecorder.stop();
        }
        clearInterval(recInterval);
        btnRecStop.classList.add('d-none');
        btnRecStart.classList.remove('d-none');
        recTimerEl.classList.add('d-none');
    });

    // Generate Gemini TTS Preview
    btnGenVo.addEventListener('click', async function () {
        if (!currentCfg) return;
        clearAlert();
        btnGenVo.disabled = true;
        btnGenVo.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Membuat suara...';
        try {
            const fd = new FormData();
            fd.append('_token', csrf);
            fd.append('vo_source', 'gemini_tts');
            fd.append('vo_script', scriptEl.value);
            fd.append('vo_style', voStyleEl.value);
            const res = await fetch(currentCfg.vo_url, { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            if (!res.ok || !data.success) {
                showAlert('warning', data.message || 'Gagal membuat suara AI.');
            } else {
                showAudio(data.audio_url);
                showAlert('success', 'Suara Voice Over AI siap diputar' + (data.duration_est ? ' (~' + data.duration_est + ' detik).' : '.'));
            }
        } catch (e) {
            showAlert('danger', 'Koneksi gagal saat membuat suara AI.');
        } finally {
            btnGenVo.disabled = false;
            btnGenVo.innerHTML = '<i class="fas fa-volume-up me-1"></i>Buat & Dengar Suara AI';
        }
    });

    // Dispatch FFmpeg Render
    btnRender.addEventListener('click', async function () {
        if (!currentCfg) return;
        clearAlert();
        btnRender.disabled = true;
        btnRender.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Mengirim ke antrean...';
        try {
            const fd = new FormData();
            fd.append('_token', csrf);
            if (rawInput.files[0]) fd.append('raw_video', rawInput.files[0]);
            const voSrc = getSelectedVoSource();
            fd.append('vo_source', voSrc);
            fd.append('vo_script', scriptEl.value);
            fd.append('vo_style', voStyleEl.value);
            if (voSrc === 'mic_record' && recBlob) {
                fd.append('vo_audio', recBlob, 'mic_recording.webm');
            } else if (voSrc === 'upload' && voFileInput.files[0]) {
                fd.append('vo_audio', voFileInput.files[0]);
            }
            fd.append('text_style', textStyleEl.value);
            fd.append('hook_text', hookEl.value);
            fd.append('info_text', infoEl.value);
            fd.append('cta_text', ctaEl.value);

            const res = await fetch(currentCfg.render_url, { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            if (!res.ok || !data.success) {
                showAlert('danger', data.message || 'Gagal memulai render video.');
                btnRender.disabled = false;
                btnRender.innerHTML = '<i class="fas fa-magic me-1"></i>Gabungkan VO & Teks ke Video';
                return;
            }
            setBadge('queued');
            showAlert('info', data.message || 'Render video sedang diproses di background...');
            startPolling();
        } catch (e) {
            showAlert('danger', 'Koneksi gagal saat mengirim permintaan render.');
            btnRender.disabled = false;
            btnRender.innerHTML = '<i class="fas fa-magic me-1"></i>Gabungkan VO & Teks ke Video';
        }
    });

    function startPolling() {
        clearInterval(pollTimer);
        pollTimer = setInterval(async () => {
            if (!currentCfg) return;
            try {
                const res = await fetch(currentCfg.status_url, { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                setBadge(data.status);
                if (data.status === 'ready') {
                    clearInterval(pollTimer);
                    showVideo(data.video_url, true);
                    if (data.vo_audio_url) showAudio(data.vo_audio_url);
                    showAlert('success', 'Video final ber-Voice Over & Teks selesai dirender! Anda bisa langsung menutup modal dan klik Posting FB & IG atau TikTok.');
                    btnRender.disabled = false;
                    btnRender.innerHTML = '<i class="fas fa-magic me-1"></i>Render Ulang Video';
                } else if (data.status === 'failed') {
                    clearInterval(pollTimer);
                    showAlert('danger', data.error || 'Render video gagal.');
                    btnRender.disabled = false;
                    btnRender.innerHTML = '<i class="fas fa-magic me-1"></i>Coba Render Ulang';
                }
            } catch (e) {}
        }, 3000);
    }

    modalEl.addEventListener('hidden.bs.modal', function () {
        clearInterval(pollTimer);
    });

    document.querySelectorAll('.js-open-video-studio').forEach(function (btn) {
        btn.addEventListener('click', function () {
            clearInterval(pollTimer);
            clearAlert();
            rawInput.value = '';
            voFileInput.value = '';
            recBlob = null;
            try {
                currentCfg = JSON.parse(btn.getAttribute('data-studio') || '{}');
            } catch (e) {
                currentCfg = {};
            }
            subEl.textContent = currentCfg.title || 'Studio Video UMKM';
            hookEl.value = currentCfg.hook_text || '';
            infoEl.value = currentCfg.info_text || '';
            ctaEl.value = currentCfg.cta_text || '';
            scriptEl.value = currentCfg.vo_script || '';
            textStyleEl.value = currentCfg.text_style || 'besuk_emerald';
            voStyleEl.value = currentCfg.vo_style || 'ceria_kuliner';

            const srcRadio = document.querySelector('input[name="vsVoSource"][value="' + (currentCfg.vo_source || 'gemini_tts') + '"]');
            if (srcRadio) srcRadio.checked = true;
            syncVoPanels();
            updateWordCount();

            setBadge(currentCfg.render_status || 'idle');
            showVideo(currentCfg.video_url || currentCfg.raw_video_url || null, currentCfg.render_status === 'ready');
            showAudio(currentCfg.vo_audio_url || null);

            btnRender.disabled = false;
            btnRender.innerHTML = '<i class="fas fa-magic me-1"></i>Gabungkan VO & Teks ke Video';
            if (currentCfg.render_status === 'queued' || currentCfg.render_status === 'processing') {
                btnRender.disabled = true;
                startPolling();
            }

            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });
    });
});
</script>

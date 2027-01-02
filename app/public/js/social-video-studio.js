(function () {
    'use strict';

    const BASE = '/kecamatan/social-studio/video';
    let state = { type: null, id: null, media: [], tracks: [], voices: [], voPath: null, voDur: 0, bgmOneOffPath: null, renderId: null, pollTimer: null, mediaRec: null, recChunks: [], recTimer: null, recSec: 0 };

    const $ = (id) => document.getElementById(id);
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const escHtml = (val) => String(val ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
    const safeUrl = (u) => {
        const s = String(u ?? '').trim();
        return (/^(https?:\/\/|\/)/i.test(s) && !/^\/\//.test(s)) ? escHtml(s) : '';
    };

    function alertBox(type, msg) {
        const el = $('uvsAlert');
        if (!el) return;
        if (!msg) { el.classList.add('d-none'); return; }
        el.className = `alert alert-${type} py-2 px-3 small rounded-3 mb-3`;
        el.textContent = msg;
    }

    function setBadge(status) {
        const map = {
            idle: ['Siap', 'bg-secondary-subtle text-secondary'],
            queued: ['Mengantre...', 'bg-warning-subtle text-warning-emphasis'],
            rendering: ['Merender...', 'bg-primary-subtle text-primary'],
            ready: ['Video Siap', 'bg-success-subtle text-success'],
            failed: ['Gagal', 'bg-danger-subtle text-danger'],
        };
        const [label, cls] = map[status] || map.idle;
        const b = $('uvsStatusBadge');
        if (b) { b.textContent = label; b.className = 'badge ' + cls; }
    }

    function selectedMode() {
        return document.querySelector('input[name="uvsMode"]:checked')?.value || 'montage_beat';
    }

    function syncModeUi() {
        const mode = selectedMode();
        document.querySelectorAll('.uvs-mode-card').forEach((card) => {
            const active = card.querySelector('input')?.checked;
            card.style.borderColor = active ? '#0f5c4d' : '#e2e8f0';
            card.style.background = active ? '#eef6f4' : '#ffffff';
        });
        $('uvsStoryModeA')?.classList.toggle('d-none', mode !== 'montage_beat');
        $('uvsStoryModeB')?.classList.toggle('d-none', mode === 'montage_beat');
    }

    function syncVoUi() {
        const src = document.querySelector('input[name="uvsVoSource"]:checked')?.value || 'none';
        $('uvsVoPanelTts')?.classList.toggle('d-none', src !== 'gemini_tts');
        $('uvsVoPanelMic')?.classList.toggle('d-none', src !== 'mic_record');
        $('uvsVoPanelUpload')?.classList.toggle('d-none', src !== 'upload');
    }

    function renderMediaTray() {
        const tray = $('uvsMediaTray');
        const cnt = $('uvsMediaCount');
        if (!tray) return;
        if (cnt) cnt.textContent = `${state.media.length} media`;
        if (state.media.length === 0) {
            const emptyMsg = state.type === 'berita'
                ? 'Belum ada foto/klip tersimpan. Tutup modal ini, unggah foto di Tab 2 (Media) lalu klik Simpan Perubahan, kemudian buka Studio lagi.'
                : 'Belum ada foto/klip pada kampanye ini. Unggah foto produk saat membuat draf atau tambahkan foto di Etalase UMKM terlebih dahulu.';
            tray.innerHTML = `<div class="small text-muted">${escHtml(emptyMsg)}</div>`;
            return;
        }
        tray.innerHTML = state.media.map((m, idx) => `
            <div class="border rounded-2 p-1 bg-white position-relative" style="width:90px;border-color:#e2e8f0;">
                ${m.kind === 'video'
                    ? `<div class="rounded bg-dark text-white d-flex align-items-center justify-content-center" style="height:64px;font-size:0.7rem;"><i class="fas fa-video me-1"></i>Klip</div>`
                    : `<img src="${safeUrl(m.url)}" class="w-100 rounded" style="height:64px;object-fit:cover;">`}
                <div class="text-truncate mt-1" style="font-size:0.65rem;color:#475569;">${Number(idx) + 1}. ${m.orientation === 'landscape' ? 'Landsc.' : 'Portrait'}</div>
                <div class="d-flex justify-content-between mt-1">
                    <button type="button" class="btn btn-light btn-sm py-0 px-1 border" style="font-size:0.62rem;" onclick="window._uvsMove(${Number(idx)}, -1)"><i class="fas fa-chevron-left"></i></button>
                    <button type="button" class="btn btn-light btn-sm py-0 px-1 border text-danger" style="font-size:0.62rem;" onclick="window._uvsRemove(${Number(idx)})"><i class="fas fa-times"></i></button>
                    <button type="button" class="btn btn-light btn-sm py-0 px-1 border" style="font-size:0.62rem;" onclick="window._uvsMove(${Number(idx)}, 1)"><i class="fas fa-chevron-right"></i></button>
                </div>
            </div>`).join('');
    }

    window._uvsMove = (idx, dir) => {
        const to = idx + dir;
        if (to < 0 || to >= state.media.length) return;
        const [item] = state.media.splice(idx, 1);
        state.media.splice(to, 0, item);
        renderMediaTray();
    };
    window._uvsRemove = (idx) => {
        state.media.splice(idx, 1);
        renderMediaTray();
    };

    function fillStoryboard(sb) {
        if (!sb) return;
        if (sb.intro) {
            $('uvsIntroDate').value = sb.intro.date_label || '';
            $('uvsIntroTitle').value = sb.intro.title_label || '';
        }
        if (sb.closing) {
            $('uvsCloseBadge').value = sb.closing.badge || '';
            $('uvsCloseLine1').value = (sb.closing.title_lines && sb.closing.title_lines[0]) || '';
            $('uvsCloseLeader').value = sb.closing.leader_label || '';
        }
        if (sb.vo_script) $('uvsVoScript').value = sb.vo_script;
        const wrap = $('uvsSlideTexts');
        if (wrap && Array.isArray(sb.slides)) {
            wrap.innerHTML = sb.slides.map((s, i) => `
                <div class="row g-1 align-items-center">
                    <div class="col-3"><input type="text" data-slide-pill="${Number(i)}" class="form-control form-control-sm" value="${escHtml(s.pill_text)}" placeholder="Pill ${Number(i) + 1}"></div>
                    <div class="col-5"><input type="text" data-slide-title="${Number(i)}" class="form-control form-control-sm" value="${escHtml(s.title)}" placeholder="Judul ${Number(i) + 1}"></div>
                    <div class="col-4"><input type="text" data-slide-sub="${Number(i)}" class="form-control form-control-sm" value="${escHtml(s.subtitle)}" placeholder="Subjudul"></div>
                </div>`).join('');
        }
    }

    function applyRenderPreview(render) {
        if (!render) {
            setBadge('idle');
            $('uvsVideoPreview')?.classList.add('d-none');
            $('uvsVideoEmpty')?.classList.remove('d-none');
            $('uvsDownloadFinal')?.classList.add('d-none');
            $('uvsBtnSendWa').disabled = true;
            $('uvsMetaInfo').textContent = '-';
            return;
        }
        state.renderId = render.id;
        setBadge(render.status);
        if (render.status === 'ready' && render.video_url) {
            const v = $('uvsVideoPreview');
            v.src = render.video_url;
            v.classList.remove('d-none');
            $('uvsVideoEmpty').classList.add('d-none');
            $('uvsSafeGuide').classList.toggle('d-none', !$('uvsToggleGuide').checked);
            const dl = $('uvsDownloadFinal');
            dl.href = render.video_url;
            dl.classList.remove('d-none');
            $('uvsBtnSendWa').disabled = false;
            const mb = render.size_bytes ? (render.size_bytes / 1048576).toFixed(1) + ' MB' : '';
            const dur = render.duration_sec ? Number(render.duration_sec).toFixed(1) + ' dtk' : '';
            $('uvsMetaInfo').textContent = [dur, mb, render.faststart_verified ? 'faststart' : ''].filter(Boolean).join(' · ');
        } else if (render.status === 'failed') {
            alertBox('danger', render.error_message || 'Render video gagal.');
        }
    }

    function startPolling() {
        clearInterval(state.pollTimer);
        state.pollTimer = setInterval(async () => {
            if (!state.renderId) return;
            try {
                const res = await fetch(`${BASE}/renders/${state.renderId}/status`, { headers: { Accept: 'application/json' } });
                const data = await res.json();
                if (!data.render) return;
                applyRenderPreview(data.render);
                if (data.render.status === 'ready' || data.render.status === 'failed') {
                    clearInterval(state.pollTimer);
                    $('uvsBtnRender').disabled = false;
                    $('uvsBtnRender').innerHTML = '<i class="fas fa-play-circle me-1"></i>Render Ulang Video';
                    if (data.render.status === 'ready') alertBox('success', 'Video 9:16 siap ditayangkan atau dikirim ke WhatsApp Pimpinan.');
                }
            } catch (_) {}
        }, 3000);
    }

    window.openUnifiedVideoStudio = async function (type, id) {
        const modalEl = $('unifiedVideoStudioModal');
        if (!modalEl) return;
        clearInterval(state.pollTimer);
        alertBox('', '');
        state.type = type;
        state.id = id;
        state.voPath = null;
        state.bgmOneOffPath = null;
        bootstrap.Modal.getOrCreateInstance(modalEl).show();

        try {
            const res = await fetch(`${BASE}/${type}/${id}/bootstrap`, { headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (!res.ok || !data.success) throw new Error(data.message || 'Gagal memuat Studio.');

            $('uvsSubtitle').textContent = data.entity.title || 'Studio Video';
            if (data.entity.admin_wa) $('uvsWaPhone').value = data.entity.admin_wa;
            state.media = data.media || [];
            state.tracks = data.tracks || [];
            state.voices = data.voices || [];

            renderMediaTray();
            fillStoryboard(data.storyboard);

            const bgmSel = $('uvsBgmSelect');
            bgmSel.innerHTML = '<option value="">Tanpa Musik</option>' + state.tracks.map((t) =>
                `<option value="${Number(t.id) || ''}" data-url="${safeUrl(t.file_url)}">${escHtml(t.title)} (${escHtml(t.mood_category)})</option>`
            ).join('');
            if (data.recommended_track_id) bgmSel.value = String(data.recommended_track_id);

            const vSel = $('uvsVoiceProfile');
            vSel.innerHTML = state.voices.map((v) =>
                `<option value="${Number(v.id) || ''}" data-rate="${Number(v.speaking_rate) || 1.0}">${escHtml(v.name)} (${escHtml(v.voice_name)})</option>`
            ).join('');
            if (data.default_voice_id) vSel.value = String(data.default_voice_id);

            applyRenderPreview(data.latest_render);
            if (data.latest_render && ['queued', 'rendering'].includes(data.latest_render.status)) {
                $('uvsBtnRender').disabled = true;
                startPolling();
            } else {
                $('uvsBtnRender').disabled = false;
                $('uvsBtnRender').innerHTML = '<i class="fas fa-play-circle me-1"></i>Render Video 9:16';
            }
            syncModeUi();
            syncVoUi();
        } catch (err) {
            alertBox('danger', err.message);
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        if (!$('unifiedVideoStudioModal')) return;
        document.querySelectorAll('input[name="uvsMode"]').forEach((el) => el.addEventListener('change', syncModeUi));
        document.querySelectorAll('input[name="uvsVoSource"]').forEach((el) => el.addEventListener('change', syncVoUi));
        $('uvsToggleGuide')?.addEventListener('change', () => {
            if (!$('uvsVideoPreview').classList.contains('d-none')) {
                $('uvsSafeGuide').classList.toggle('d-none', !$('uvsToggleGuide').checked);
            }
        });
        $('uvsBtnBgmPlay')?.addEventListener('click', () => {
            const opt = $('uvsBgmSelect').selectedOptions[0];
            const url = opt?.dataset?.url;
            const player = $('uvsBgmPlayer');
            if (!url) return;
            player.src = url;
            player.classList.remove('d-none');
            player.play().catch(() => {});
        });
        $('uvsOneOffBgm')?.addEventListener('change', async (e) => {
            const file = e.target.files[0];
            if (!file || !state.type) return;
            const fd = new FormData();
            fd.append('_token', csrf());
            fd.append('bgm_file', file);
            const res = await fetch(`${BASE}/${state.type}/${state.id}/bgm-oneoff`, { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (!res.ok || !data.success) { alertBox('danger', data.message || 'Gagal unggah lagu.'); return; }
            state.bgmOneOffPath = data.path;
            $('uvsBgmSelect').value = '';
            const player = $('uvsBgmPlayer');
            player.src = data.url;
            player.classList.remove('d-none');
            alertBox('success', 'Soundtrack khusus siap dipakai untuk video ini.');
        });
        $('uvsBtnAutoStory')?.addEventListener('click', async () => {
            if (!state.type) return;
            alertBox('info', 'Menyusun storyboard...');
            const res = await fetch(`${BASE}/${state.type}/${state.id}/storyboard`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({ mode: selectedMode(), slides: state.media, allow_ai: true }),
            });
            const data = await res.json();
            if (data.success) { fillStoryboard(data.storyboard); alertBox('success', `Storyboard diperbarui (${data.storyboard.source}).`); }
        });
        $('uvsBtnGenVo')?.addEventListener('click', async () => {
            alertBox('info', 'Membuat suara AI...');
            const res = await fetch(`${BASE}/${state.type}/${state.id}/vo-preview`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({
                    voice_source: 'gemini_tts',
                    voice_profile_id: $('uvsVoiceProfile').value,
                    vo_script: $('uvsVoScript').value,
                }),
            });
            const data = await res.json();
            if (!res.ok || !data.success) { alertBox('warning', data.message || 'Gagal membuat suara AI.'); return; }
            state.voPath = data.path;
            state.voDur = data.duration_est || 0;
            const p = $('uvsVoPlayer');
            p.src = data.url;
            p.classList.remove('d-none');
            alertBox('success', `Suara AI siap (~${state.voDur} dtk).`);
        });
        $('uvsVoFile')?.addEventListener('change', async (e) => {
            const file = e.target.files[0];
            if (!file) return;
            const fd = new FormData();
            fd.append('_token', csrf());
            fd.append('voice_source', 'upload');
            fd.append('vo_audio', file);
            const res = await fetch(`${BASE}/${state.type}/${state.id}/vo-preview`, { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (!res.ok || !data.success) { alertBox('danger', data.message || 'Gagal unggah VO.'); return; }
            state.voPath = data.path;
            const p = $('uvsVoPlayer'); p.src = data.url; p.classList.remove('d-none');
            alertBox('success', 'Audio Voice Over siap digunakan.');
        });
        $('uvsBtnRecStart')?.addEventListener('click', async () => {
            if (!navigator.mediaDevices?.getUserMedia) { alertBox('warning', 'Browser tidak mendukung rekam mic.'); return; }
            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            state.recChunks = [];
            state.mediaRec = new MediaRecorder(stream);
            state.mediaRec.ondataavailable = (ev) => { if (ev.data.size > 0) state.recChunks.push(ev.data); };
            state.mediaRec.onstop = async () => {
                stream.getTracks().forEach((t) => t.stop());
                const blob = new Blob(state.recChunks, { type: 'audio/webm' });
                const fd = new FormData();
                fd.append('_token', csrf());
                fd.append('voice_source', 'mic_record');
                fd.append('vo_audio', blob, 'mic_vo.webm');
                const res = await fetch(`${BASE}/${state.type}/${state.id}/vo-preview`, { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
                const data = await res.json();
                if (data.success) {
                    state.voPath = data.path;
                    const p = $('uvsVoPlayer'); p.src = data.url; p.classList.remove('d-none');
                    alertBox('success', 'Rekaman mic tersimpan & siap dipakai.');
                }
            };
            state.mediaRec.start();
            state.recSec = 0;
            $('uvsRecTimer').classList.remove('d-none');
            $('uvsBtnRecStart').classList.add('d-none');
            $('uvsBtnRecStop').classList.remove('d-none');
            state.recTimer = setInterval(() => {
                state.recSec++;
                $('uvsRecTimer').textContent = `00:${String(state.recSec).padStart(2, '0')}`;
                if (state.recSec >= 30) $('uvsBtnRecStop').click();
            }, 1000);
        });
        $('uvsBtnRecStop')?.addEventListener('click', () => {
            if (state.mediaRec && state.mediaRec.state !== 'inactive') state.mediaRec.stop();
            clearInterval(state.recTimer);
            $('uvsBtnRecStop').classList.add('d-none');
            $('uvsBtnRecStart').classList.remove('d-none');
            $('uvsRecTimer').classList.add('d-none');
        });
        $('uvsBtnRender')?.addEventListener('click', async () => {
            if (state.media.length === 0) { alertBox('warning', 'Tidak ada media yang dipilih.'); return; }
            const btn = $('uvsBtnRender');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Mengantre...';
            const slides = state.media.map((m, i) => ({
                ...m,
                pill_text: document.querySelector(`[data-slide-pill="${i}"]`)?.value || '',
                title: document.querySelector(`[data-slide-title="${i}"]`)?.value || '',
                subtitle: document.querySelector(`[data-slide-sub="${i}"]`)?.value || '',
            }));
            const voSrc = document.querySelector('input[name="uvsVoSource"]:checked')?.value || 'none';
            const payload = {
                mode: selectedMode(),
                slides,
                intro: { date_label: $('uvsIntroDate').value, title_label: $('uvsIntroTitle').value },
                closing: { badge: $('uvsCloseBadge').value, title_lines: [$('uvsCloseLine1').value], leader_label: $('uvsCloseLeader').value },
                vo_script: $('uvsVoScript').value,
                audio: {
                    bgm_track_id: $('uvsBgmSelect').value ? Number($('uvsBgmSelect').value) : null,
                    bgm_path: !$('uvsBgmSelect').value ? state.bgmOneOffPath : null,
                    bgm_start_offset_sec: Number($('uvsBgmOffset').value || 0),
                    bgm_volume_db: Number($('uvsBgmVol').value || -14),
                    clip_audio_mode: $('uvsClipAudio').value,
                    fade_out_sec: Number($('uvsFadeOut').value || 1.5),
                    voice_source: voSrc,
                    voice_profile_id: $('uvsVoiceProfile').value ? Number($('uvsVoiceProfile').value) : null,
                    voice_speed: Number($('uvsVoiceSpeed').value || 1.0),
                    voice_path: voSrc !== 'none' ? state.voPath : null,
                    voice_duration_sec: state.voDur,
                    ducking: $('uvsDucking').checked,
                },
            };
            try {
                const res = await fetch(`${BASE}/${state.type}/${state.id}/render`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify(payload),
                });
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error(data.message || 'Gagal memulai render.');
                state.renderId = data.render.id;
                setBadge('queued');
                alertBox('info', 'Render berjalan di worker terisolasi...');
                startPolling();
            } catch (err) {
                alertBox('danger', err.message);
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-play-circle me-1"></i>Render Video 9:16';
            }
        });
        $('uvsBtnSendWa')?.addEventListener('click', async () => {
            if (!state.renderId) return;
            const phone = $('uvsWaPhone').value.trim();
            if (!phone) { alertBox('warning', 'Isi nomor WhatsApp tujuan.'); return; }
            const res = await fetch(`${BASE}/renders/${state.renderId}/send-wa-preview`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({ phone }),
            });
            const data = await res.json();
            alertBox(data.success ? 'success' : 'danger', data.message || 'Status kirim WA tidak diketahui.');
        });
        $('unifiedVideoStudioModal').addEventListener('hidden.bs.modal', () => clearInterval(state.pollTimer));
    });
})();

(function () {
    'use strict';

    const BASE = '/kecamatan/social-studio/audio-library';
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
        const el = $('almAlert');
        if (!el) return;
        if (!msg) { el.classList.add('d-none'); return; }
        el.className = `alert alert-${type} py-2 px-3 small rounded-3 mb-3`;
        el.textContent = msg;
    }

    async function loadLibrary() {
        const res = await fetch(BASE, { headers: { Accept: 'application/json' } });
        const data = await res.json();
        if (!data.success) return;

        const moodSel = $('almMoodSelect');
        if (moodSel && moodSel.options.length === 0) {
            moodSel.innerHTML = Object.entries(data.catalog.mood_categories || {})
                .map(([k, v]) => `<option value="${escHtml(k)}">${escHtml(v)}</option>`).join('');
        }
        const voiceCat = $('almVoiceCatalog');
        if (voiceCat && voiceCat.options.length === 0) {
            voiceCat.innerHTML = Object.entries(data.catalog.gemini_tts_voices || {})
                .map(([k, v]) => `<option value="${escHtml(k)}">${escHtml(v?.label)}</option>`).join('');
        }

        const tBody = $('almTracksBody');
        if (!data.tracks.length) {
            tBody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">Belum ada soundtrack. Unggah file MP3/WAV bebas royalti di atas.</td></tr>';
        } else {
            tBody.innerHTML = data.tracks.map((t) => {
                const trackId = Number(t.id) || 0;
                const trackUrl = safeUrl(t.file_url);
                return `
                <tr>
                    <td class="px-3 py-2">
                        <div class="fw-semibold">${escHtml(t.title)}</div>
                        <div class="text-muted" style="font-size:0.7rem;">${escHtml(t.license_source)}${t.duration_sec ? ` · ${Number(t.duration_sec).toFixed(0)} dtk` : ''}</div>
                    </td>
                    <td class="px-2 py-2"><span class="badge bg-light text-dark border">${escHtml(t.mood_category)}</span> <span class="badge bg-secondary-subtle text-secondary">${escHtml(t.domain_scope)}</span></td>
                    <td class="px-2 py-2">${trackUrl ? `<audio controls src="${trackUrl}" style="height:28px;max-width:190px;"></audio>` : '-'}</td>
                    <td class="px-2 py-2">
                        ${t.is_default_mode_a ? '<span class="badge bg-success-subtle text-success me-1">Mode A</span>' : ''}
                        ${t.is_default_mode_b ? '<span class="badge bg-primary-subtle text-primary">Mode B</span>' : ''}
                    </td>
                    <td class="px-3 py-2 text-end">
                        <button class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="window._almToggleTrack(${trackId})">${t.is_active ? 'Nonaktif' : 'Aktifkan'}</button>
                        <button class="btn btn-sm btn-outline-danger py-0 px-2 ms-1" onclick="window._almDelTrack(${trackId})"><i class="fas fa-trash"></i></button>
                    </td>
                </tr>`;
            }).join('');
        }

        const vBody = $('almVoicesBody');
        if (!data.voices.length) {
            vBody.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-muted">Belum ada profil suara.</td></tr>';
        } else {
            vBody.innerHTML = data.voices.map((v) => {
                const voiceId = Number(v.id) || 0;
                const sampleUrl = safeUrl(v.sample_preview_url);
                return `
                <tr>
                    <td class="px-3 py-2">
                        <div class="fw-semibold">${escHtml(v.name)}</div>
                        <div class="text-muted" style="font-size:0.7rem;">Voice: <code>${escHtml(v.voice_name)}</code> · ${Number(v.speaking_rate).toFixed(2)}x</div>
                    </td>
                    <td class="px-2 py-2">
                        <span class="badge bg-light text-dark border me-1">${escHtml(v.domain_scope)}</span>
                        ${v.is_default_berita ? '<span class="badge bg-success-subtle text-success me-1">Def. Berita</span>' : ''}
                        ${v.is_default_umkm ? '<span class="badge bg-primary-subtle text-primary">Def. UMKM</span>' : ''}
                        <div class="text-muted mt-1" style="font-size:0.69rem;max-width:300px;">${escHtml(v.style_instruction)}</div>
                    </td>
                    <td class="px-2 py-2">
                        ${sampleUrl ? `<audio controls src="${sampleUrl}" style="height:28px;max-width:170px;"></audio>` : '<span class="text-muted" style="font-size:0.7rem;">Belum ada sampel</span>'}
                    </td>
                    <td class="px-3 py-2 text-end">
                        <button class="btn btn-sm btn-outline-primary py-0 px-2" onclick="window._almPreviewVoice(${voiceId})"><i class="fas fa-play me-1"></i>Uji Suara</button>
                        <button class="btn btn-sm btn-outline-danger py-0 px-2 ms-1" onclick="window._almDelVoice(${voiceId})"><i class="fas fa-trash"></i></button>
                    </td>
                </tr>`;
            }).join('');
        }
    }

    window.openAudioLibraryModal = function () {
        const el = $('audioLibraryModal');
        if (!el) return;
        alertBox('', '');
        bootstrap.Modal.getOrCreateInstance(el).show();
        loadLibrary();
    };

    window._almToggleTrack = async (id) => {
        await fetch(`${BASE}/tracks/${id}/toggle`, { method: 'PATCH', headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } });
        loadLibrary();
    };
    window._almDelTrack = async (id) => {
        if (!confirm('Arsipkan soundtrack ini dari pilihan baru? (Riwayat render lama tetap aman.)')) return;
        await fetch(`${BASE}/tracks/${id}`, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } });
        loadLibrary();
    };
    window._almDelVoice = async (id) => {
        if (!confirm('Hapus profil suara ini?')) return;
        await fetch(`${BASE}/voices/${id}`, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } });
        loadLibrary();
    };
    window._almPreviewVoice = async (id) => {
        alertBox('info', 'Menyiapkan sampel suara 3 detik...');
        const res = await fetch(`${BASE}/voices/${id}/preview`, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } });
        const data = await res.json();
        if (!res.ok || !data.success) { alertBox('warning', data.message || 'Gagal memuat sampel suara.'); return; }
        alertBox('success', data.cached ? 'Memuat sampel suara dari cache.' : 'Sampel suara baru berhasil dibuat.');
        loadLibrary();
    };

    document.addEventListener('DOMContentLoaded', () => {
        $('almTrackForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('_token', csrf());
            const res = await fetch(`${BASE}/tracks`, { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (!res.ok || !data.success) { alertBox('danger', data.message || 'Gagal mengunggah soundtrack.'); return; }
            alertBox('success', data.message || 'Soundtrack tersimpan.');
            e.target.reset();
            loadLibrary();
        });
        $('almVoiceForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            const payload = Object.fromEntries(fd.entries());
            payload.is_default_berita = !!e.target.querySelector('[name="is_default_berita"]').checked;
            payload.is_default_umkm = !!e.target.querySelector('[name="is_default_umkm"]').checked;
            const res = await fetch(`${BASE}/voices`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (!res.ok || !data.success) { alertBox('danger', data.message || 'Gagal menyimpan profil suara.'); return; }
            alertBox('success', data.message || 'Profil suara tersimpan.');
            e.target.reset();
            loadLibrary();
        });
    });
})();

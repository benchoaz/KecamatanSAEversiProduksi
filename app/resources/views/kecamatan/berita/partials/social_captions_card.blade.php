@php
    $pSocial = appProfile();
    $regTag = app(\App\Services\SocialMedia\SocialHashtagEngine::class)->regionToken($pSocial);
    $presetTags = array_values(array_filter(preg_split('/[\s,]+/', trim((string) ($pSocial?->social_default_hashtags ?? "#Kecamatan{$regTag} #KabupatenProbolinggo"))) ?: []));
    $presetMentions = array_values(array_filter(preg_split('/[\s,]+/', trim((string) ($pSocial?->social_default_mentions ?? ''))) ?: []));

    $existingCaptions = is_array($existingCaptions ?? null) ? $existingCaptions : [];
    $fbVal = old('social_captions.facebook', (string) ($existingCaptions['facebook'] ?? ''));
    $igVal = old('social_captions.instagram', (string) ($existingCaptions['instagram'] ?? ''));
    $ttVal = old('social_captions.tiktok', (string) ($existingCaptions['tiktok'] ?? ''));
    $ttTitleVal = old('social_captions.tiktok_title', (string) ($existingCaptions['tiktok_title'] ?? ''));
    $copyStyleVal = old('copy_style', (string) ($existingCaptions['copy_style'] ?? 'atraktif'));
    $coverHookVal = old('social_captions.video_cover_hook', (string) ($existingCaptions['video_cover_hook'] ?? ''));
    $copyStyleOptions = app(\App\Services\SocialMedia\AttractiveCopyStyleService::class)->styleOptions();

    $fbFirstCommentRaw = old('social_captions.fb_first_comment', $existingCaptions['fb_first_comment'] ?? true);
    $fbFirstCommentChecked = filter_var($fbFirstCommentRaw, FILTER_VALIDATE_BOOLEAN);
@endphp

<div class="card border border-slate-200 shadow-sm rounded-3 overflow-hidden mb-4 bg-white" id="social-captions-card">
    <div class="card-header bg-white py-3 px-4 border-bottom border-slate-200 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="mb-0 fw-bold fs-6 text-slate-900">
                <i class="fas fa-share-nodes me-2" style="color: #1d4ed8;"></i>Caption &amp; Tagar Media Sosial
            </h5>
            <div class="text-slate-500" style="font-size: 12px;">
                Disesuaikan otomatis per platform (FB 3–4 tagar, IG 5–7 tagar, TikTok 4–5 tagar) dan disaring dari tagar sampah.
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <select name="copy_style" id="select-copy-style" class="form-select form-select-sm bg-slate-50 border-slate-200" style="width: auto;">
                @foreach($copyStyleOptions as $code => $opt)
                    <option value="{{ $code }}" {{ $copyStyleVal === $code ? 'selected' : '' }}>Gaya: {{ $opt['label'] }}</option>
                @endforeach
            </select>
            <button type="button" id="btn-generate-social-copy" onclick="generateSocialCopyFromArticle()"
                class="btn btn-sm fw-semibold text-white rounded-2 px-3"
                style="background-color: #1d4ed8; border-color: #1d4ed8;">
                <i class="fas fa-wand-magic-sparkles me-1"></i> Susun Caption &amp; Tagar Otomatis
            </button>
        </div>
    </div>

    <div class="card-body p-4">
        <div id="social-copy-alert" class="alert py-2 px-3 small mb-3 d-none" role="alert"></div>

        <!-- Optional Custom Hashtags & Presets -->
        <div class="p-3 rounded-2 bg-slate-50 border border-slate-200 mb-3">
            <label for="custom-social-hashtags" class="form-label small fw-semibold text-slate-700 mb-1">
                <i class="fas fa-hashtag me-1 text-slate-500"></i>Tagar / Mention Tambahan (Opsional)
            </label>
            <div class="input-group input-group-sm mb-2">
                <input type="text" id="custom-social-hashtags" class="form-control bg-white border-slate-200"
                    placeholder="Contoh: #KiosPupuk #KetahananPangan @akun_mitra (kosongkan agar dipilih otomatis)">
                <button type="button" onclick="applyCustomSocialTokens()" class="btn btn-outline-secondary fw-semibold">
                    Sisipkan
                </button>
            </div>
            @if(!empty($presetTags) || !empty($presetMentions))
                <div class="d-flex flex-wrap gap-1 align-items-center">
                    <span class="text-slate-500 me-1" style="font-size: 11px;">Preset:</span>
                    @foreach($presetTags as $t)
                        <button type="button" onclick="appendSocialToken(@js($t))"
                            class="btn btn-sm btn-white border border-slate-200 text-slate-700 rounded-1 py-0 px-2"
                            style="font-size: 11px; background-color: #ffffff;">
                            + {{ $t }}
                        </button>
                    @endforeach
                    @foreach($presetMentions as $m)
                        <button type="button" onclick="appendSocialToken(@js($m))"
                            class="btn btn-sm border border-slate-200 rounded-1 py-0 px-2"
                            style="font-size: 11px; background-color: #eff6ff; color: #1d4ed8;">
                            + {{ $m }}
                        </button>
                    @endforeach
                </div>
            @endif
        </div>

        <!-- Platform Tabs -->
        <ul class="nav nav-tabs border-bottom border-slate-200 mb-3" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active small fw-semibold text-slate-700 px-3 py-2" id="tab-social-fb-btn"
                    data-bs-toggle="tab" data-bs-target="#tab-social-fb" type="button" role="tab">
                    <i class="fab fa-facebook me-1" style="color: #1d4ed8;"></i>Facebook
                    <span class="ms-1 text-slate-500" id="badge-tag-fb" style="font-size: 11px; font-variant-numeric: tabular-nums;">0/4</span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link small fw-semibold text-slate-700 px-3 py-2" id="tab-social-ig-btn"
                    data-bs-toggle="tab" data-bs-target="#tab-social-ig" type="button" role="tab">
                    <i class="fab fa-instagram me-1 text-slate-600"></i>Instagram
                    <span class="ms-1 text-slate-500" id="badge-tag-ig" style="font-size: 11px; font-variant-numeric: tabular-nums;">0/7</span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link small fw-semibold text-slate-700 px-3 py-2" id="tab-social-tt-btn"
                    data-bs-toggle="tab" data-bs-target="#tab-social-tt" type="button" role="tab">
                    <i class="fab fa-tiktok me-1 text-slate-800"></i>TikTok
                    <span class="ms-1 text-slate-500" id="badge-tag-tt" style="font-size: 11px; font-variant-numeric: tabular-nums;">0/5</span>
                </button>
            </li>
        </ul>

        <div class="tab-content">
            <!-- Facebook -->
            <div class="tab-pane fade show active" id="tab-social-fb" role="tabpanel">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label for="caption-facebook" class="form-label small fw-semibold text-slate-700 mb-0">
                        Caption Facebook Page
                    </label>
                    <div class="d-flex align-items-center gap-2">
                        <span class="text-slate-500" id="counter-fb" style="font-size: 11px; font-variant-numeric: tabular-nums;">0 karakter • 0 tagar (target 3–4)</span>
                        <button type="button" onclick="copyCaptionField('caption-facebook', this)"
                            class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size: 11px;">
                            <i class="far fa-copy me-1"></i>Salin
                        </button>
                    </div>
                </div>
                <textarea name="social_captions[facebook]" id="caption-facebook" rows="4"
                    class="form-control form-control-sm bg-slate-50 border-slate-200 mb-2"
                    placeholder="2 paragraf informatif tanpa link mentah di badan + 3–4 tagar lokal..."
                    oninput="updateSocialCounters()">{{ $fbVal }}</textarea>
                <div class="form-check">
                    <input type="hidden" name="social_captions[fb_first_comment]" value="0">
                    <input class="form-check-input" type="checkbox" name="social_captions[fb_first_comment]"
                        id="fb-first-comment-toggle" value="1" {{ $fbFirstCommentChecked ? 'checked' : '' }}>
                    <label class="form-check-label small text-slate-700" for="fb-first-comment-toggle">
                        Kirim link berita di <strong>Komentar Pertama Facebook</strong> (menjaga jangkauan organik postingan)
                    </label>
                </div>
            </div>

            <!-- Instagram -->
            <div class="tab-pane fade" id="tab-social-ig" role="tabpanel">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label for="caption-instagram" class="form-label small fw-semibold text-slate-700 mb-0">
                        Caption Instagram
                    </label>
                    <div class="d-flex align-items-center gap-2">
                        <span class="text-slate-500" id="counter-ig" style="font-size: 11px; font-variant-numeric: tabular-nums;">0 karakter • 0 tagar (target 5–7)</span>
                        <button type="button" onclick="copyCaptionField('caption-instagram', this)"
                            class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size: 11px;">
                            <i class="far fa-copy me-1"></i>Salin
                        </button>
                    </div>
                </div>
                <textarea name="social_captions[instagram]" id="caption-instagram" rows="5"
                    class="form-control form-control-sm bg-slate-50 border-slate-200 mb-2"
                    placeholder="Baris pertama hook kuat <= 125 karakter, poin ringkas, CTA simpan/bagikan, 5–7 tagar..."
                    oninput="updateSocialCounters()">{{ $igVal }}</textarea>
                <div id="ig-hook-indicator" class="small text-slate-500" style="font-size: 11px; font-variant-numeric: tabular-nums;">
                    Panjang baris pertama (hook): 0/125 karakter
                </div>
            </div>

            <!-- TikTok -->
            <div class="tab-pane fade" id="tab-social-tt" role="tabpanel">
                <div class="mb-3">
                    <label for="caption-video-cover-hook" class="form-label small fw-semibold text-slate-700 mb-1">
                        Teks Sampul 3 Detik Pertama (Khusus Video, Maks 48 Karakter)
                    </label>
                    <input type="text" name="social_captions[video_cover_hook]" id="caption-video-cover-hook" maxlength="48"
                        class="form-control form-control-sm bg-slate-50 border-slate-200"
                        placeholder="Otomatis terisi saat menyusun caption mode video..."
                        value="{{ $coverHookVal }}">
                </div>
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label for="caption-tiktok-title" class="form-label small fw-semibold text-slate-700 mb-0">
                            Judul TikTok (Maks 90 Karakter)
                        </label>
                        <span class="text-slate-500" id="counter-tt-title" style="font-size: 11px; font-variant-numeric: tabular-nums;">0/90</span>
                    </div>
                    <input type="text" name="social_captions[tiktok_title]" id="caption-tiktok-title" maxlength="90"
                        class="form-control form-control-sm bg-slate-50 border-slate-200"
                        placeholder="Judul singkat untuk kolom judul draf TikTok..."
                        value="{{ $ttTitleVal }}" oninput="updateSocialCounters()">
                </div>
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label for="caption-tiktok" class="form-label small fw-semibold text-slate-700 mb-0">
                            Deskripsi &amp; Tagar TikTok (Maks 400 Karakter)
                        </label>
                        <div class="d-flex align-items-center gap-2">
                            <span class="text-slate-500" id="counter-tt" style="font-size: 11px; font-variant-numeric: tabular-nums;">0/400 • 0 tagar (target 4–5)</span>
                            <button type="button" onclick="copyCaptionField('caption-tiktok', this)"
                                class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size: 11px;">
                                <i class="far fa-copy me-1"></i>Salin
                            </button>
                        </div>
                    </div>
                    <textarea name="social_captions[tiktok]" id="caption-tiktok" rows="3" maxlength="400"
                        class="form-control form-control-sm bg-slate-50 border-slate-200"
                        placeholder="Caption ringkas bermuatan kata kunci lokal + 4–5 tagar..."
                        oninput="updateSocialCounters()">{{ $ttVal }}</textarea>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function countHashtagsInText(text) {
        if (!text) return 0;
        const matches = text.match(/#[a-zA-Z0-9_]+/g);
        if (!matches) return 0;
        const uniq = new Set(matches.map(m => m.toLowerCase()));
        return uniq.size;
    }

    function updateSocialCounters() {
        const fbEl = document.getElementById('caption-facebook');
        const igEl = document.getElementById('caption-instagram');
        const ttEl = document.getElementById('caption-tiktok');
        const ttTitleEl = document.getElementById('caption-tiktok-title');

        if (fbEl) {
            const tags = countHashtagsInText(fbEl.value);
            const c = document.getElementById('counter-fb');
            const b = document.getElementById('badge-tag-fb');
            if (c) c.textContent = `${fbEl.value.length} karakter • ${tags} tagar (target 3–4)`;
            if (b) {
                b.textContent = `${tags}/4`;
                b.style.color = tags > 4 ? '#b91c1c' : '#64748b';
            }
        }

        if (igEl) {
            const tags = countHashtagsInText(igEl.value);
            const firstLine = (igEl.value.split(/\r?\n/)[0] || '').trim();
            const c = document.getElementById('counter-ig');
            const b = document.getElementById('badge-tag-ig');
            const h = document.getElementById('ig-hook-indicator');
            if (c) c.textContent = `${igEl.value.length} karakter • ${tags} tagar (target 5–7)`;
            if (b) {
                b.textContent = `${tags}/7`;
                b.style.color = tags > 7 ? '#b91c1c' : '#64748b';
            }
            if (h) {
                h.textContent = `Panjang baris pertama (hook): ${firstLine.length}/125 karakter` + (firstLine.length > 125 ? ' — pertimbangkan dipersingkat agar tidak terpotong di feed.' : '');
                h.style.color = firstLine.length > 125 ? '#b45309' : '#64748b';
            }
        }

        if (ttEl) {
            const tags = countHashtagsInText(ttEl.value);
            const c = document.getElementById('counter-tt');
            const b = document.getElementById('badge-tag-tt');
            if (c) c.textContent = `${ttEl.value.length}/400 • ${tags} tagar (target 4–5)`;
            if (b) {
                b.textContent = `${tags}/5`;
                b.style.color = tags > 5 ? '#b91c1c' : '#64748b';
            }
        }

        if (ttTitleEl) {
            const ct = document.getElementById('counter-tt-title');
            if (ct) {
                ct.textContent = `${ttTitleEl.value.length}/90`;
                ct.style.color = ttTitleEl.value.length > 90 ? '#b91c1c' : '#64748b';
            }
        }
    }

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
        updateSocialCounters();
    }

    function applyCustomSocialTokens() {
        const input = document.getElementById('custom-social-hashtags');
        if (!input || !input.value.trim()) return;
        input.value.trim().split(/[\s,]+/).forEach(tok => {
            if (!tok) return;
            if (tok.startsWith('#') || tok.startsWith('@')) {
                appendSocialToken(tok);
            } else {
                appendSocialToken('#' + tok.replace(/[^a-zA-Z0-9_]/g, ''));
            }
        });
        updateSocialCounters();
    }

    function copyCaptionField(fieldId, btn) {
        const el = document.getElementById(fieldId);
        if (!el || !el.value) return;
        navigator.clipboard?.writeText(el.value).then(() => {
            if (!btn) return;
            const orig = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-check me-1"></i>Disalin';
            setTimeout(() => { btn.innerHTML = orig; }, 1400);
        });
    }

    window.fillSocialCaptionsCard = function (data) {
        if (!data || typeof data !== 'object') return;
        const fbEl = document.getElementById('caption-facebook');
        const igEl = document.getElementById('caption-instagram');
        const ttEl = document.getElementById('caption-tiktok');
        const ttTitleEl = document.getElementById('caption-tiktok-title');
        const coverHookEl = document.getElementById('caption-video-cover-hook');
        const styleEl = document.getElementById('select-copy-style');
        const fbToggle = document.getElementById('fb-first-comment-toggle');

        if (fbEl && typeof data.facebook === 'string') fbEl.value = data.facebook;
        if (igEl && typeof data.instagram === 'string') igEl.value = data.instagram;
        if (ttEl && typeof data.tiktok === 'string') ttEl.value = data.tiktok;
        if (ttTitleEl && typeof data.tiktok_title === 'string') ttTitleEl.value = data.tiktok_title;
        if (coverHookEl && typeof data.video_cover_hook === 'string') coverHookEl.value = data.video_cover_hook;
        if (styleEl && typeof data.copy_style === 'string') styleEl.value = data.copy_style;
        if (fbToggle && typeof data.fb_first_comment === 'boolean') fbToggle.checked = data.fb_first_comment;

        updateSocialCounters();
    };

    async function generateSocialCopyFromArticle() {
        const btn = document.getElementById('btn-generate-social-copy');
        const alertBox = document.getElementById('social-copy-alert');
        const judul = document.getElementById('input-judul')?.value?.trim() || '';
        const ringkasan = document.getElementById('input-ringkasan')?.value?.trim() || '';
        const konten = document.getElementById('editor')?.value || '';
        const kategori = document.getElementById('input-kategori')?.value || 'Pemerintahan';
        const customHashtags = document.getElementById('custom-social-hashtags')?.value?.trim() || '';
        const fbFirstComment = !!document.getElementById('fb-first-comment-toggle')?.checked;
        const copyStyle = document.getElementById('select-copy-style')?.value || 'atraktif';
        const hasVideoFile = !!(document.querySelector('input[name="social_video"]')?.files?.length);
        const mediaType = hasVideoFile ? 'video' : 'single_photo';
        const socialOnly = !!document.getElementById('toggle-social-only')?.checked;

        if (!judul) {
            alertBox.className = 'alert alert-warning py-2 px-3 small mb-3';
            alertBox.textContent = 'Isi Judul Berita terlebih dahulu sebelum menyusun caption otomatis.';
            return;
        }

        const origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Menyusun...';
        alertBox.className = 'alert py-2 px-3 small mb-3 d-none';

        try {
            const res = await fetch("{{ route('kecamatan.berita.generate-social-copy') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                },
                body: JSON.stringify({
                    judul,
                    ringkasan,
                    konten,
                    kategori,
                    custom_hashtags: customHashtags,
                    fb_first_comment: fbFirstComment,
                    copy_style: copyStyle,
                    media_type: mediaType,
                    social_only: socialOnly,
                }),
            });

            const json = await res.json();
            if (!res.ok || !json.success) {
                throw new Error(json.message || 'Gagal menyusun caption media sosial.');
            }

            window.fillSocialCaptionsCard(json.data);
            const srcLabel = json.data.source === 'ai' ? 'AI kontekstual + guardrail' : 'template cerdas lokal';
            alertBox.className = 'alert alert-success py-2 px-3 small mb-3';
            alertBox.textContent = `Caption & tagar FB, IG, dan TikTok berhasil disusun (${srcLabel}).`;
        } catch (err) {
            alertBox.className = 'alert alert-danger py-2 px-3 small mb-3';
            alertBox.textContent = err.message;
        } finally {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    }

    document.addEventListener('DOMContentLoaded', updateSocialCounters);
</script>

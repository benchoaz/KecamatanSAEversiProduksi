{{-- Collapsible Setup-Once Settings Drawer (Social Accounts + Isolated AI, Zero-Hardcode) --}}
<div class="collapse mb-4" id="blastingSettingsPanel">
    <div class="card border rounded-4 bg-white" style="border-color:#e2e8f0;">
        <div class="card-header bg-white border-bottom py-2 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2" style="border-color:#e2e8f0;">
            <ul class="nav nav-pills gap-1" role="tablist">
                <li class="nav-item">
                    <button class="nav-link active py-1 px-3 small fw-semibold" data-bs-toggle="tab" data-bs-target="#settings-social-tab" type="button">
                        <i class="fas fa-share-alt me-1"></i> Akun Media Sosial (FB / IG / TikTok)
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link py-1 px-3 small fw-semibold" data-bs-toggle="tab" data-bs-target="#settings-ai-tab" type="button">
                        <i class="fas fa-key me-1"></i> AI Copywriter, Tagar &amp; Rotasi
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link py-1 px-3 small fw-semibold" type="button" onclick="window.openAudioLibraryModal && window.openAudioLibraryModal()">
                        <i class="fas fa-music me-1"></i> Pustaka Musik &amp; Suara
                    </button>
                </li>
            </ul>
        </div>

        <div class="tab-content">
            <div class="tab-pane fade show active" id="settings-social-tab">
                <form action="{{ route('kecamatan.umkm.blasting.accounts.update') }}" method="POST">
                    @csrf @method('PUT')
                    <div class="card-body p-3">
                        <div id="socialTestAlert" class="d-none alert small rounded-3 py-2 px-3 mb-3"></div>
                        <div class="row g-3 align-items-stretch">
                            @foreach($socialRows as $row)
                                @php
                                    $acc = $row['acc'];
                                    $hasToken = ! empty($acc?->access_token);
                                    $isActive = (bool) ($acc?->is_active ?? false);
                                    $h = $row['health'];
                                    $accUrl = $acc?->profileUrl();
                                @endphp
                                <div class="col-lg-4 d-flex">
                                    <div class="border rounded-3 p-3 w-100 d-flex flex-column bg-white" style="border-color:#e2e8f0;">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <div>
                                                <div class="fw-bold small" style="color:#0f172a;">
                                                    <i class="{{ $row['icon'] }} me-1" style="color:{{ $row['color'] }};"></i>{{ $row['label'] }}
                                                </div>
                                                @if($accUrl)
                                                    <a href="{{ $accUrl }}" target="_blank" rel="noopener noreferrer" class="text-decoration-none" style="font-size:0.73rem;color:#0f5c4d;">
                                                        {{ $row['handle'] }} <i class="fas fa-external-link-alt ms-1" style="font-size:0.62rem;"></i>
                                                    </a>
                                                @else
                                                    <span class="text-muted" style="font-size:0.72rem;">{{ $row['handle'] }}</span>
                                                @endif
                                            </div>
                                            <span class="badge" data-card-badge="{{ $row['key'] }}" data-has-warn="{{ ! empty($h['warn']) ? '1' : '0' }}"
                                                  style="background:{{ $h['bg'] }};color:{{ $h['color'] }};font-size:0.69rem;">{{ $h['label'] }}</span>
                                        </div>

                                        <div class="mb-2">
                                            <label class="form-label mb-1 fw-semibold" style="font-size:0.72rem;color:#475569;">{{ $row['id_label'] }}</label>
                                            <input type="text" name="accounts[{{ $row['key'] }}][external_account_id]" value="{{ $acc?->external_account_id }}" placeholder="{{ $row['id_placeholder'] }}" class="form-control form-control-sm">
                                        </div>

                                        <div class="mb-2">
                                            <label class="form-label mb-1 fw-semibold" style="font-size:0.72rem;color:#475569;">Access Token (Terenkripsi)</label>
                                            <input type="password" name="accounts[{{ $row['key'] }}][access_token]" autocomplete="new-password"
                                                   placeholder="{{ $hasToken ? '•••••••• (tersimpan, isi untuk ganti)' : $row['token_placeholder'] }}" class="form-control form-control-sm">
                                        </div>

                                        @if($row['key'] === 'tiktok')
                                            @php
                                                $ttMeta = is_array($acc?->meta) ? $acc->meta : [];
                                                $hasTtSecret = ! empty($ttMeta['client_secret_enc']);
                                            @endphp
                                            <div class="mb-2">
                                                <label class="form-label mb-1 fw-semibold" style="font-size:0.72rem;color:#475569;">Mode Posting TikTok</label>
                                                <select name="accounts[tiktok][audit_status]" class="form-select form-select-sm">
                                                    <option value="manual_pack" {{ ($acc?->audit_status ?? 'manual_pack') === 'manual_pack' ? 'selected' : '' }}>Paket 1-Klik WA Admin</option>
                                                    <option value="inbox_draft" {{ ($acc?->audit_status ?? '') === 'inbox_draft' ? 'selected' : '' }}>Upload ke Draf TikTok (Inbox)</option>
                                                    <option value="approved" {{ ($acc?->audit_status ?? '') === 'approved' ? 'selected' : '' }}>Direct Post (Approved)</option>
                                                </select>
                                            </div>
                                            <details class="border rounded-3 px-2 py-1 mb-2" style="border-color:#e2e8f0;background:#f8fafc;">
                                                <summary class="fw-semibold" style="font-size:0.72rem;cursor:pointer;color:#475569;">Pengaturan OAuth TikTok</summary>
                                                <div class="pt-2">
                                                    <input type="text" name="accounts[tiktok][client_key]" value="{{ $ttMeta['client_key'] ?? '' }}" placeholder="TikTok Client Key" class="form-control form-control-sm mb-2">
                                                    <input type="password" name="accounts[tiktok][client_secret]" autocomplete="new-password" placeholder="{{ $hasTtSecret ? 'Client Secret tersimpan' : 'TikTok Client Secret' }}" class="form-control form-control-sm mb-2">
                                                    <div class="d-grid mb-1">
                                                        <a href="{{ route('kecamatan.umkm.blasting.tiktok.connect') }}" class="btn btn-sm btn-outline-dark rounded-3 fw-semibold" style="font-size:0.72rem;">
                                                            <i class="fab fa-tiktok me-1"></i> Hubungkan via OAuth
                                                        </a>
                                                    </div>
                                                </div>
                                            </details>
                                        @else
                                            <input type="hidden" name="accounts[{{ $row['key'] }}][audit_status]" value="{{ $acc?->audit_status ?? 'ready' }}">
                                        @endif

                                        <div class="text-muted mt-auto pb-1" data-card-meta="{{ $row['key'] }}" style="font-size:0.7rem;">
                                            @if($h['warn'])
                                                <span class="text-danger fw-semibold"><i class="fas fa-exclamation-circle me-1"></i>{{ $h['warn'] }}</span>
                                            @elseif($acc?->updated_at)
                                                Diperbarui: {{ $acc->updated_at->format('d M Y H:i') }}
                                            @endif
                                        </div>

                                        <div class="d-flex justify-content-between align-items-center pt-2 border-top" style="border-color:#e2e8f0;">
                                            <div class="form-check form-switch mb-0">
                                                <input class="form-check-input" type="checkbox" role="switch" id="switch_{{ $row['key'] }}" name="accounts[{{ $row['key'] }}][is_active]" value="1" {{ $isActive ? 'checked' : '' }}>
                                                <label class="form-check-label" for="switch_{{ $row['key'] }}" style="font-size:0.74rem;">Auto-Post</label>
                                            </div>
                                            <button type="button" class="btn btn-outline-secondary btn-sm rounded-3 py-0 px-2 btn-test-social" style="font-size:0.73rem;"
                                                    data-platform="{{ $row['key'] }}" data-url="{{ route('kecamatan.umkm.blasting.accounts.test', $row['key']) }}">
                                                <i class="fas fa-plug me-1"></i> Uji
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="card-footer bg-white border-top py-2 px-4 d-flex justify-content-between align-items-center" style="border-color:#e2e8f0;">
                        <span class="text-muted" style="font-size:0.74rem;">Token disimpan terenkripsi. Auto-post membutuhkan URL Publik HTTPS.</span>
                        <button type="submit" class="btn btn-sm text-white fw-semibold rounded-3 px-3" style="background:#0f5c4d;">
                            <i class="fas fa-save me-1"></i> Simpan Konfigurasi Akun
                        </button>
                    </div>
                </form>
            </div>

            <div class="tab-pane fade" id="settings-ai-tab">
                <form action="{{ route('kecamatan.umkm.blasting.settings.update') }}" method="POST">
                    @csrf @method('PUT')
                    <div class="card-body p-4">
                        <div class="p-2 rounded-3 small mb-3 border" style="background:#f8fafc;border-color:#e2e8f0;color:#475569;font-size:0.76rem;">
                            <i class="fas fa-shield-alt me-1" style="color:#0f5c4d;"></i>
                            API key ini <strong>terisolasi</strong> dari AI Bot Layanan Warga dan AI Pemeriksa Dokumen.
                        </div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <div class="form-check form-switch mb-2">
                                    <input type="checkbox" class="form-check-input" id="is_umkm_ai_active" name="is_umkm_ai_active" value="1" {{ $profile?->is_umkm_ai_active ? 'checked' : '' }}>
                                    <label class="form-check-label small fw-semibold" for="is_umkm_ai_active">Aktifkan AI Khusus Promosi</label>
                                </div>
                                <select name="umkm_ai_provider" class="form-select form-select-sm mb-2">
                                    <option value="gemini" {{ ($profile?->umkm_ai_provider ?? 'gemini') === 'gemini' ? 'selected' : '' }}>Google Gemini (2.5 Flash)</option>
                                    <option value="openai" {{ ($profile?->umkm_ai_provider ?? '') === 'openai' ? 'selected' : '' }}>OpenAI (GPT-4o mini)</option>
                                    <option value="deepseek" {{ ($profile?->umkm_ai_provider ?? '') === 'deepseek' ? 'selected' : '' }}>DeepSeek Chat</option>
                                </select>
                                <input type="password" name="umkm_ai_key" class="form-control form-control-sm" placeholder="{{ ! empty($profile?->umkm_ai_key) ? '•••••••• (tersimpan)' : 'Masukkan API key terpisah...' }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Cooldown Rotasi Adil (Hari)</label>
                                <input type="number" min="1" max="60" name="umkm_blast_cooldown_days" value="{{ $profile?->umkm_blast_cooldown_days ?? 7 }}" class="form-control form-control-sm mb-2">
                                <label class="form-label small fw-semibold">WA Admin Humas</label>
                                <input type="text" name="umkm_blast_admin_wa" value="{{ $profile?->umkm_blast_admin_wa }}" class="form-control form-control-sm" placeholder="0812xxxx">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Tagar Wajib Wilayah</label>
                                <input type="text" name="social_default_hashtags" value="{{ $profile?->social_default_hashtags }}" class="form-control form-control-sm mb-2" placeholder="#UMKM{{ preg_replace('/[^a-zA-Z0-9]/', '', $profile?->region_name ?? 'Lokal') }}">
                                <label class="form-label small fw-semibold">Tagar Musiman (Opsional)</label>
                                <input type="text" name="seasonal_hashtags" value="{{ $seasonalHashtags ?? '' }}" class="form-control form-control-sm mb-2">
                                <div class="form-check form-switch">
                                    <input type="checkbox" class="form-check-input" id="fb_first_comment_enabled" name="fb_first_comment_enabled" value="1" {{ ($fbFirstCommentEnabled ?? true) ? 'checked' : '' }}>
                                    <label class="form-check-label small" for="fb_first_comment_enabled">Link FB di Komentar Pertama</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer bg-white border-top py-2 px-4 text-end" style="border-color:#e2e8f0;">
                        <button type="submit" class="btn btn-sm text-white fw-semibold rounded-3 px-3" style="background:#0f5c4d;">
                            <i class="fas fa-save me-1"></i> Simpan Pengaturan AI &amp; Rotasi
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

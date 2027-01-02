{{-- Compact 1-Line Connection, AI & Audio Status Bar --}}
<div class="bg-white border rounded-4 px-3 py-2 mb-3" style="border-color:{{ $hasTokenWarning ? '#fde68a' : '#e2e8f0' }};">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex flex-wrap align-items-center gap-2 small">
            <span class="fw-semibold me-1" style="font-size:0.76rem;color:#475569;"><i class="fas fa-plug me-1 opacity-75"></i>Koneksi:</span>

            <span class="badge rounded-pill fw-semibold py-1 px-2" data-top-badge="facebook"
                  style="background:{{ $fbHealth['bg'] }};color:{{ $fbHealth['color'] }};font-size:0.72rem;"
                  title="{{ $fbHealth['warn'] ?? 'Facebook Page' }}">
                <i class="fab fa-facebook me-1"></i><span data-top-badge-text="facebook">FB: {{ $fbHealth['label'] }}</span>
            </span>

            <span class="badge rounded-pill fw-semibold py-1 px-2" data-top-badge="instagram"
                  style="background:{{ $igHealth['bg'] }};color:{{ $igHealth['color'] }};font-size:0.72rem;"
                  title="{{ $igHealth['warn'] ?? 'Instagram Profesional' }}">
                <i class="fab fa-instagram me-1"></i><span data-top-badge-text="instagram">IG: {{ $igHealth['label'] }}</span>
            </span>

            <span class="badge rounded-pill fw-semibold py-1 px-2" data-top-badge="tiktok"
                  style="background:{{ $ttHealth['bg'] }};color:{{ $ttHealth['color'] }};font-size:0.72rem;"
                  title="{{ $ttHealth['warn'] ?? 'TikTok '.$ttModeLabel }}">
                <i class="fab fa-tiktok me-1"></i><span data-top-badge-text="tiktok">TikTok: {{ $ttModeLabel }}</span>
            </span>

            <span class="badge rounded-pill fw-semibold py-1 px-2"
                  style="background:{{ $aiActive ? '#dcfce7' : '#f1f5f9' }};color:{{ $aiActive ? '#166534' : '#475569' }};font-size:0.72rem;">
                <i class="fas fa-key me-1"></i>AI: {{ $aiActive ? strtoupper((string) ($profile?->umkm_ai_provider ?: 'gemini')).' Aktif' : 'Template Lokal' }}
            </span>

            <span id="topTokenWarningBadge" class="badge rounded-pill fw-semibold py-1 px-2 {{ $hasTokenWarning ? '' : 'd-none' }}"
                  style="background:#fef2f2;color:#991b1b;font-size:0.71rem;">
                <i class="fas fa-exclamation-triangle me-1"></i>Periksa token
            </span>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-outline-secondary btn-sm rounded-3 py-1 px-3 fw-semibold" type="button"
                    data-bs-toggle="collapse" data-bs-target="#umkmOperatorGuide" aria-expanded="false" style="font-size:0.75rem;">
                <i class="fas fa-book-open me-1"></i> Panduan
            </button>
            <button class="btn btn-outline-secondary btn-sm rounded-3 py-1 px-3 fw-semibold" type="button" style="font-size:0.75rem;"
                    onclick="window.openAudioLibraryModal && window.openAudioLibraryModal()">
                <i class="fas fa-music me-1"></i> Pustaka Musik &amp; Suara
            </button>
            <button class="btn btn-outline-secondary btn-sm rounded-3 py-1 px-3 fw-semibold" type="button"
                    data-bs-toggle="collapse" data-bs-target="#blastingSettingsPanel" aria-expanded="false" style="font-size:0.75rem;">
                <i class="fas fa-cog me-1"></i> Kelola Akun &amp; AI
            </button>
        </div>
    </div>
</div>

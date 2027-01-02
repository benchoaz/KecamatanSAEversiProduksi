@extends('layouts.kecamatan')

@section('title', 'Media Sosial Product Blasting UMKM')

@section('content')
@php
    $regionLabel = $profile?->region_name ?? 'Kecamatan';
    $desaCount = \App\Models\Desa::count();
    $fbAcc = $socialAccounts->get('facebook');
    $igAcc = $socialAccounts->get('instagram');
    $ttAcc = $socialAccounts->get('tiktok');

    $tokenHealth = function ($acc) {
        if (! $acc || empty($acc->access_token)) {
            return ['state' => 'missing', 'label' => 'Belum Konek', 'bg' => '#f1f5f9', 'color' => '#475569', 'warn' => null];
        }
        $exp = $acc->token_expires_at ?? null;
        $isTikTok = ($acc->platform ?? '') === 'tiktok';
        $hasRefresh = $isTikTok && ! empty($acc->refresh_token);
        if ($exp && $exp->isPast()) {
            return ['state' => 'expired', 'label' => 'Kedaluwarsa', 'bg' => '#fef2f2', 'color' => '#991b1b', 'warn' => $hasRefresh ? 'Perlu refresh' : 'Kedaluwarsa '.$exp->diffForHumans()];
        }
        if (! $hasRefresh && $exp && (int) now()->diffInDays($exp, false) <= 7) {
            return ['state' => 'expiring', 'label' => 'Segera Habis', 'bg' => '#fffbeb', 'color' => '#92400e', 'warn' => 'Berakhir '.$exp->format('d M Y')];
        }

        return $acc->is_active
            ? ['state' => 'active', 'label' => 'Aktif', 'bg' => '#dcfce7', 'color' => '#166534', 'warn' => null]
            : ['state' => 'ready', 'label' => 'Siap', 'bg' => '#e0f2fe', 'color' => '#075985', 'warn' => null];
    };

    $fbHealth = $tokenHealth($fbAcc);
    $igHealth = $tokenHealth($igAcc);
    $ttModeLabel = match($ttAcc?->audit_status ?? 'manual_pack') {
        'approved' => 'Direct Post',
        'inbox_draft' => 'Draf Inbox',
        default => 'Mode WA',
    };
    $ttHealth = ($ttAcc?->audit_status ?? 'manual_pack') === 'manual_pack'
        ? ['state' => 'manual', 'label' => 'Mode WA', 'bg' => '#f1f5f9', 'color' => '#334155', 'warn' => null]
        : $tokenHealth($ttAcc);
    $aiActive = (bool) ($profile?->is_umkm_ai_active && ! empty($profile?->umkm_ai_key));
    $hasTokenWarning = ! empty($fbHealth['warn']) || ! empty($igHealth['warn']) || ! empty($ttHealth['warn']);

    $socialRows = [
        ['key' => 'facebook', 'label' => 'Facebook Page', 'icon' => 'fab fa-facebook', 'color' => '#1877f2', 'acc' => $fbAcc, 'health' => $fbHealth, 'handle' => $fbAcc?->account_name ?: ($fbAcc?->external_account_id ? 'ID: '.$fbAcc->external_account_id : 'Belum dikonfigurasi'), 'id_label' => 'Page ID Facebook', 'id_placeholder' => 'Masukkan Page ID', 'token_placeholder' => 'Meta System User Token'],
        ['key' => 'instagram', 'label' => 'Instagram Profesional', 'icon' => 'fab fa-instagram', 'color' => '#c13584', 'acc' => $igAcc, 'health' => $igHealth, 'handle' => $igAcc?->account_name ?: 'Belum dikonfigurasi', 'id_label' => 'IG Business Account ID', 'id_placeholder' => 'Masukkan IG Business ID', 'token_placeholder' => 'Meta System User Token'],
        ['key' => 'tiktok', 'label' => 'TikTok Resmi', 'icon' => 'fab fa-tiktok', 'color' => '#0f172a', 'acc' => $ttAcc, 'health' => $ttHealth, 'handle' => $ttAcc?->account_name ?: 'Belum dikonfigurasi', 'id_label' => 'Username TikTok', 'id_placeholder' => 'username_tiktok', 'token_placeholder' => 'Token OAuth TikTok'],
    ];
@endphp

<div class="container-fluid px-4 py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
        <div>
            <h1 class="fw-bold fs-4 mb-1" style="color:#0f172a;">Media Sosial Product Blasting UMKM</h1>
            <p class="small mb-0" style="color:#475569;">Promosi bergiliran {{ $desaCount }} desa di {{ $regionLabel }} ke Facebook, Instagram, TikTok, &amp; WhatsApp.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('kecamatan.umkm.index') }}" class="btn btn-outline-secondary btn-sm rounded-3 px-3">
                <i class="fas fa-store me-1"></i> Etalase
            </a>
            @if(! empty($promptStudio['enabled']))
                <button type="button" class="btn btn-outline-secondary btn-sm rounded-3 px-3 fw-semibold" onclick="window.openPromptStudio()">
                    <i class="fas fa-sliders-h me-1"></i> Prompt Studio
                </button>
            @endif
            <form action="{{ route('kecamatan.umkm.blasting.compilation') }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-outline-secondary btn-sm fw-semibold rounded-3 px-3">
                    <i class="fas fa-layer-group me-1"></i> Kompilasi 3 Desa
                </button>
            </form>
            <form action="{{ route('kecamatan.umkm.blasting.generate') }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-sm text-white fw-semibold rounded-3 px-3" style="background:#0f5c4d;">
                    <i class="fas fa-magic me-1"></i> Auto-Buat Draf
                </button>
            </form>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger border-0 rounded-3 small mb-3">
            <ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="row g-3 mb-3">
        @foreach([
            ['label' => 'Antrean Giliran Adil', 'value' => $stats['ready_queue'], 'accent' => '#0f5c4d'],
            ['label' => 'Tayang Bulan Ini', 'value' => $stats['published_month'], 'accent' => '#1d4ed8'],
            ['label' => 'Total Klik Produk', 'value' => $stats['total_views'], 'accent' => '#0f766e'],
            ['label' => 'Klik Beli via WA', 'value' => $stats['total_wa_clicks'], 'accent' => '#b45309'],
        ] as $kpi)
            <div class="col-6 col-lg-3">
                <div class="bg-white border rounded-3 p-3" style="border-color:#e2e8f0;border-left:3px solid {{ $kpi['accent'] }};">
                    <div class="small fw-semibold" style="color:#475569;">{{ $kpi['label'] }}</div>
                    <div class="fs-3 fw-bold mt-1" style="color:#0f172a;font-variant-numeric:tabular-nums;">{{ $kpi['value'] }}</div>
                </div>
            </div>
        @endforeach
    </div>

    @include('kecamatan.layanan.umkm.partials._blasting-status-bar')
    @include('kecamatan.partials.social_studio._operator-guide-panel', ['guideId' => 'umkmOperatorGuide', 'guideContext' => 'umkm'])
    @include('kecamatan.layanan.umkm.partials._blasting-settings-drawer')

    <div class="row g-4">
        <div class="col-lg-4">
            @include('kecamatan.layanan.umkm.partials._blasting-create-card')
        </div>
        <div class="col-lg-8">
            <div class="card border rounded-4 bg-white" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4" style="border-color:#e2e8f0;">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <h6 class="fw-bold mb-0" style="color:#0f172a;">Daftar Kampanye</h6>
                        <span class="small text-muted">1. Buat Draf → 2. Studio Media &amp; Audio → 3. Tayangkan</span>
                    </div>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="d-flex flex-wrap gap-1">
                            @foreach(['all' => 'Semua', 'draft' => 'Draf', 'scheduled' => 'Dijadwalkan', 'published' => 'Tayang', 'takedown_pending' => 'Perlu Takedown', 'withdrawn' => 'Ditarik'] as $sKey => $sLabel)
                                @php $isCur = ($filterStatus ?? 'all') === $sKey; $cnt = $statusCounts[$sKey] ?? 0; @endphp
                                <a href="{{ route('kecamatan.umkm.blasting.index', array_filter(['status' => $sKey === 'all' ? null : $sKey, 'q' => $filterSearch ?: null])) }}"
                                   class="btn btn-sm rounded-pill py-0 px-3 fw-semibold text-decoration-none"
                                   style="font-size:0.73rem;font-variant-numeric:tabular-nums;background:{{ $isCur ? '#0f5c4d' : '#f8fafc' }};color:{{ $isCur ? '#fff' : '#475569' }};border:1px solid {{ $isCur ? '#0f5c4d' : '#e2e8f0' }};">
                                    {{ $sLabel }} {{ $cnt }}
                                </a>
                            @endforeach
                        </div>
                        <form action="{{ route('kecamatan.umkm.blasting.index') }}" method="GET" class="d-flex gap-1">
                            <input type="search" name="q" value="{{ $filterSearch ?? '' }}" class="form-control form-control-sm" placeholder="Cari UMKM / desa..." style="max-width:180px;">
                            <button type="submit" class="btn btn-outline-secondary btn-sm"><i class="fas fa-search"></i></button>
                        </form>
                    </div>
                </div>
                <div class="card-body p-3">
                    @forelse($campaigns as $camp)
                        @include('kecamatan.layanan.umkm.partials._blasting-campaign-card')
                    @empty
                        <div class="text-center py-5 text-muted small">Belum ada kampanye yang cocok dengan filter saat ini.</div>
                    @endforelse
                </div>
                @if($campaigns->hasPages())
                    <div class="card-footer bg-white border-top" style="border-color:#e2e8f0;">{{ $campaigns->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
window.openPosterLightbox = function (url, title) {
    const m = document.getElementById('posterLightboxModal');
    if (!m) return;
    document.getElementById('posterLightboxTitle').textContent = title || 'Pratinjau Poster';
    document.getElementById('posterLightboxImg').src = url;
    document.getElementById('posterLightboxDownload').href = url;
    bootstrap.Modal.getOrCreateInstance(m).show();
};
window.setQuickSchedule = function (inputId, addDays, h, m) {
    const el = document.getElementById(inputId); if (!el) return;
    const d = new Date(); d.setDate(d.getDate() + addDays); d.setHours(h, m, 0, 0);
    const pad = (n) => String(n).padStart(2, '0');
    el.value = `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
};
document.querySelectorAll('.btn-test-social').forEach(btn => {
    btn.addEventListener('click', async () => {
        const box = document.getElementById('socialTestAlert');
        const p = btn.dataset.platform;
        const payload = {
            external_account_id: document.querySelector(`[name="accounts[${p}][external_account_id]"]`)?.value || '',
            access_token: document.querySelector(`[name="accounts[${p}][access_token]"]`)?.value || '',
            audit_status: document.querySelector(`[name="accounts[${p}][audit_status]"]`)?.value || '',
        };
        btn.disabled = true;
        try {
            const resp = await fetch(btn.dataset.url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    Accept: 'application/json',
                },
                body: JSON.stringify(payload),
            });
            const data = await resp.json();
            box.className = 'alert small rounded-3 py-2 px-3 mb-3 ' + (data.success ? 'alert-success' : 'alert-warning');
            box.textContent = '[' + p.toUpperCase() + '] ' + (data.message || 'Selesai.');
        } catch (err) {
            box.className = 'alert alert-danger small rounded-3 py-2 px-3 mb-3';
            box.textContent = '[' + p.toUpperCase() + '] Gagal menghubungi server.';
        } finally { btn.disabled = false; }
    });
});
</script>
@endpush
@endsection

@section('modal')
<div class="modal fade" id="posterLightboxModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header py-2 px-3"><h6 class="modal-title fw-bold small" id="posterLightboxTitle">Pratinjau</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body p-3 text-center" style="background:#f8fafc;"><img id="posterLightboxImg" src="" class="img-fluid rounded-3" style="max-height:75vh;"></div>
            <div class="modal-footer py-2 px-3"><a id="posterLightboxDownload" href="#" download class="btn btn-sm text-white fw-semibold" style="background:#0f5c4d;">Unduh</a></div>
        </div>
    </div>
</div>
<div class="modal fade" id="withdrawCampaignModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="withdrawCampaignForm" method="POST" action="#" class="modal-content rounded-4 border-0 shadow">
            @csrf
            <div class="modal-header py-3 px-4"><h6 class="modal-title fw-bold mb-0">Tarik Promosi Medsos</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body p-4">
                <div class="small text-muted mb-2" id="withdrawCampaignSubtitle"></div>
                <select name="reason_preset" class="form-select form-select-sm mb-2">
                    @foreach(\App\Services\UmkmTakedownService::REASON_PRESETS as $rKey => $rLabel)
                        <option value="{{ $rKey }}">{{ $rLabel }}</option>
                    @endforeach
                </select>
                <input type="text" name="reason_note" maxlength="200" class="form-control form-control-sm mb-2" placeholder="Catatan tambahan (opsional)...">
                <label class="form-check-label small d-block"><input class="form-check-input me-1" type="checkbox" name="attempt_api_delete" value="1" checked>Hapus otomatis FB/IG via API</label>
                <label class="form-check-label small d-block" id="wdProductWrap"><input class="form-check-input me-1" type="checkbox" name="deactivate_product" value="1">Tandai produk Stok Habis</label>
            </div>
            <div class="modal-footer py-2 px-4"><button type="submit" class="btn btn-danger btn-sm fw-semibold">Jalankan Penarikan</button></div>
        </form>
    </div>
</div>
<script>
document.querySelectorAll('.js-open-withdraw-modal').forEach(btn => btn.addEventListener('click', () => {
    document.getElementById('withdrawCampaignForm').action = btn.dataset.withdrawUrl || '#';
    document.getElementById('withdrawCampaignSubtitle').textContent = btn.dataset.withdrawTitle || '';
    document.getElementById('wdProductWrap').style.display = btn.dataset.hasProduct === '1' ? '' : 'none';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('withdrawCampaignModal')).show();
}));
</script>
@if(! empty($promptStudio['enabled']))
    @include('kecamatan.layanan.umkm.partials.prompt-studio')
@endif
@include('kecamatan.partials.social_studio._video-studio-modal')
@include('kecamatan.partials.social_studio._audio-library-modal')
@endsection

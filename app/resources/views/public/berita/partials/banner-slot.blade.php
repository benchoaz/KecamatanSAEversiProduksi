@php
    $slotKey = $slotKey ?? 'sidebar';
    $slotBanners = $slotBanners ?? collect();
    $label = $label ?? 'Ruang Publikasi';
    $placeholderTitle = $placeholderTitle ?? 'Slot Banner Iklan / Promosi';
    $placeholderDesc = $placeholderDesc ?? 'Tersedia untuk informasi layanan, agenda kecamatan, atau promosi UMKM lokal.';
    $placeholderSpec = $placeholderSpec ?? '1200×300 px · Rasio 4:1';
    $variantClass = match ($slotKey) {
        'top', 'bottom' => 'warta-ad-placeholder--leaderboard',
        'in_feed' => 'warta-ad-placeholder--infeed',
        default => 'warta-ad-placeholder--sidebar',
    };
    $isEager = $slotKey === 'top';
@endphp

<section class="warta-ad-slot" data-banner-slot="{{ $slotKey }}" aria-label="{{ $label }}">
    <div class="warta-ad-meta">
        <span>{{ $slotBanners->isNotEmpty() ? 'Promosi · Info' : $label }}</span>
        @if($slotBanners->isEmpty())
            <span class="tabular">{{ $placeholderSpec }}</span>
        @endif
    </div>

    @if($slotBanners->isNotEmpty())
        <div class="space-y-3">
            @foreach($slotBanners as $banner)
                @php
                    $safeHref = $banner->safe_link_url;
                    $imgSrc = $banner->image_url;
                @endphp
                @if($safeHref)
                    <a href="{{ $safeHref }}"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="warta-ad-frame"
                       aria-label="{{ $banner->title }} (membuka tautan di tab baru)">
                        <img src="{{ $imgSrc }}"
                             alt="{{ $banner->title }}"
                             @if(!$isEager) loading="lazy" @endif
                             class="warta-ad-img">
                    </a>
                @else
                    <div class="warta-ad-frame">
                        <img src="{{ $imgSrc }}"
                             alt="{{ $banner->title }}"
                             @if(!$isEager) loading="lazy" @endif
                             class="warta-ad-img">
                    </div>
                @endif
            @endforeach
        </div>
    @else
        <div class="warta-ad-placeholder {{ $variantClass }}">
            <div class="{{ $slotKey === 'sidebar' ? 'space-y-1.5' : 'space-y-1' }}">
                <p class="warta-ad-placeholder-title">{{ $placeholderTitle }}</p>
                <p class="warta-ad-placeholder-desc">{{ $placeholderDesc }}</p>
            </div>
            <span class="warta-ad-spec">Kelola di Redaksi → Banner Iklan</span>
        </div>
    @endif
</section>

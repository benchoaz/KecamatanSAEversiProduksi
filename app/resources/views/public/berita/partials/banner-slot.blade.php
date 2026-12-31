@php
    $slotKey = $slotKey ?? 'sidebar';
    $slotBanners = $slotBanners ?? collect();
    $label = $label ?? 'Ruang Informasi & Promosi';
    $placeholderTitle = $placeholderTitle ?? 'Ruang Informasi & Promosi';
    $variantClass = match ($slotKey) {
        'top', 'bottom' => 'warta-ad-placeholder--leaderboard',
        'in_feed' => 'warta-ad-placeholder--infeed',
        default => 'warta-ad-placeholder--sidebar',
    };
    $isEager = $slotKey === 'top';
@endphp

<section class="warta-ad-slot" data-banner-slot="{{ $slotKey }}" aria-label="{{ $label }}">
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
            <p class="warta-ad-placeholder-title">{{ $placeholderTitle }}</p>
        </div>
    @endif
</section>

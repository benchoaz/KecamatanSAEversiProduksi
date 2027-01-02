<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @php
        $isWithdrawn = (bool) ($isWithdrawn ?? false);
        $titleText = $isWithdrawn
            ? 'Promosi Tidak Lagi Tersedia | '.$region
            : (($product?->nama_produk ? $product->nama_produk.' — ' : '').$umkm->nama_usaha.' | '.$region);
        $descText = $isWithdrawn
            ? "Promosi atau produk ini sudah ditarik oleh penjual atau pengelola {$region}."
            : \Illuminate\Support\Str::limit(strip_tags($product?->deskripsi ?: $umkm->deskripsi ?: "Produk {$umkm->jenis_usaha} lokal warga Desa {$umkm->desa}, {$region}."), 155);
    @endphp
    <title>{{ $titleText }}</title>
    @if($isWithdrawn)
        <meta name="robots" content="noindex, nofollow">
    @endif
    <meta property="og:type" content="product">
    <meta property="og:title" content="{{ $titleText }}">
    <meta property="og:description" content="{{ $descText }}">
    @if($ogImage && ! $isWithdrawn)
        <meta property="og:image" content="{{ $ogImage }}">
    @endif
    <meta name="description" content="{{ $descText }}">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body style="background:#f8fafc;color:#0f172a;">
<div class="container py-4" style="max-width:680px;">
    @if($isWithdrawn)
        <div class="bg-white border rounded-4 shadow-sm p-4 p-md-5 text-center" style="border-color:#e2e8f0;">
            <div class="mx-auto mb-3 d-inline-flex align-items-center justify-content-center rounded-circle" style="width:64px;height:64px;background:#fef3c7;color:#b45309;">
                <i class="fas fa-store-slash fa-lg"></i>
            </div>
            <h1 class="h4 fw-bold mb-2">Promosi atau Produk Ini Sudah Tidak Tersedia</h1>
            <p class="text-secondary mb-4" style="line-height:1.6;">
                Penjual atau pengelola telah menarik promosi ini. Silakan lihat produk UMKM warga {{ $region }} lainnya yang masih tersedia.
            </p>
            <div class="d-grid gap-2 mx-auto" style="max-width:340px;">
                <a href="{{ route('economy.index', ['tab' => 'produk']) }}" class="btn btn-lg text-white fw-bold rounded-3" style="background:#0f5c4d;">
                    <i class="fas fa-store me-2"></i>Lihat Produk UMKM Lainnya
                </a>
            </div>
        </div>
    @else
    <div class="bg-white border rounded-4 shadow-sm overflow-hidden" style="border-color:#e2e8f0;">
        @if($ogImage)
            <img src="{{ $ogImage }}" alt="{{ $umkm->nama_usaha }}" class="w-100 d-block" style="max-height:560px;object-fit:contain;background:#f8fafc;">
        @else
            <div class="p-5 text-center text-white" style="background:#0f5c4d;">
                <i class="fas fa-store fa-3x mb-2"></i>
                <div class="fw-bold fs-4">{{ $umkm->jenis_usaha }}</div>
            </div>
        @endif

        <div class="p-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                <span class="badge rounded-pill" style="background:#e6f4f1;color:#0f5c4d;">
                    <i class="fas fa-check-circle me-1"></i>UMKM Terverifikasi {{ $region }}
                </span>
                <span class="small text-secondary"><i class="fas fa-map-marker-alt me-1"></i>Desa {{ $umkm->desa ?: appProfile()->short_region_name }}</span>
            </div>

            <h1 class="h3 fw-bold mb-1">{{ $product?->nama_produk ?: $umkm->nama_usaha }}</h1>
            @if($product)
                <div class="text-secondary small mb-2">Oleh: <strong>{{ $umkm->nama_usaha }}</strong></div>
                @php $price = $product->discount_price ?: $product->harga; @endphp
                @if($price)
                    <div class="fs-4 fw-bold mb-3" style="color:#b45309;">Rp {{ number_format((float) $price, 0, ',', '.') }}</div>
                @endif
            @else
                <div class="text-secondary small mb-3">{{ $umkm->jenis_usaha }} · {{ $umkm->patokan_lokasi }}</div>
            @endif

            <p class="text-secondary mb-4" style="line-height:1.6;">
                {{ $product?->deskripsi ?: $umkm->deskripsi ?: "Dukung usaha warga {$region}. Hubungi langsung penjual melalui WhatsApp di bawah ini." }}
            </p>

            @if($umkm->products->count() > 1)
                <div class="border-top pt-3 mb-4">
                    <h2 class="h6 fw-bold mb-2">Produk Lainnya</h2>
                    <div class="row g-2">
                        @foreach($umkm->products as $p)
                            <div class="col-6">
                                <div class="p-2 border rounded-3 small">
                                    <div class="fw-semibold">{{ $p->nama_produk }}</div>
                                    @if($p->harga)
                                        <div style="color:#b45309;">Rp {{ number_format((float) ($p->discount_price ?: $p->harga), 0, ',', '.') }}</div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="d-grid gap-2">
                <a href="{{ $waRedirectUrl }}" class="btn btn-lg text-white fw-bold rounded-3" style="background:#0f5c4d;">
                    <i class="fab fa-whatsapp me-2"></i>Pesan Langsung via WhatsApp
                </a>
                <a href="{{ route('economy.index', ['tab' => 'produk']) }}" class="btn btn-outline-secondary rounded-3">
                    Lihat Semua UMKM {{ $region }}
                </a>
            </div>
        </div>
    </div>
    @endif
    <div class="text-center text-secondary small mt-3">
        Promosi Ekonomi Warga · {{ $region }}
    </div>
</div>
</body>
</html>

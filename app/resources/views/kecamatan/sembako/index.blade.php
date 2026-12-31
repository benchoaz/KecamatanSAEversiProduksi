@extends('layouts.kecamatan')

@section('title', 'Pantauan Harga Bahan Pokok')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4 pb-3 border-bottom">
        <div>
            <div class="text-uppercase small fw-bold text-secondary" style="letter-spacing: 0.08em;">Ekonomi &amp; Ketahanan Pangan</div>
            <h1 class="h3 fw-bold text-dark mb-1">Pantauan Harga Bahan Pokok Harian</h1>
            <p class="text-muted small mb-0">
                Sinkronisasi otomatis 3x sehari dari SISKAPERBAPO Disperindag Jawa Timur untuk pasar pantau terdekat &amp; acuan jawaban AI Bot.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ url('/#harga-pangan') }}" target="_blank" class="btn btn-outline-secondary btn-sm px-3 py-2 fw-semibold">
                <i class="fas fa-arrow-up-right-from-square me-1"></i> Lihat di Beranda
            </a>
            <form action="{{ route('kecamatan.umkm.sembako.sync') }}" method="POST" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-primary btn-sm px-3 py-2">
                    <i class="fas fa-rotate me-1"></i> Sinkronkan Sekarang
                </button>
            </form>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success border-0 shadow-sm small fw-semibold">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger border-0 shadow-sm small fw-semibold">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger border-0 shadow-sm small">
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Ringkasan Status Kesegaran Data --}}
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="p-3 rounded-3 border bg-white h-100">
                <div class="small text-muted fw-semibold">Pasar Acuan Aktif (Anti-Stale)</div>
                <div class="fs-6 fw-bold text-dark mt-1">{{ $recommendedMarketName ?: $config['primary_market_name'] }}</div>
                <div class="small text-secondary mt-1">Area: {{ $config['area_name'] }} (<code>{{ $config['kabkota'] }}</code>)</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="p-3 rounded-3 border bg-white h-100">
                <div class="small text-muted fw-semibold">Tanggal Data Efektif</div>
                <div class="fs-6 fw-bold text-dark mt-1" style="font-variant-numeric: tabular-nums;">
                    {{ ($monitor['has_data'] ?? false) ? $monitor['effective_date_label'] : 'Belum tersinkronisasi' }}
                </div>
                <div class="small text-secondary mt-1">
                    Status: {{ ($monitor['has_data'] ?? false) ? $monitor['freshness_label'] : 'Klik Sinkronkan Sekarang' }}
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="p-3 rounded-3 border bg-white h-100">
                <div class="small text-muted fw-semibold">Jadwal &amp; Integrasi Bot AI</div>
                <div class="fs-6 fw-bold text-dark mt-1" style="font-variant-numeric: tabular-nums;">08:45 · 11:30 · 15:15 WIB</div>
                <div class="small text-secondary mt-1">Aktif melayani Beranda, Bot WhatsApp &amp; Web Chat</div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        {{-- Kolom Kiri: Tabel Harga Aktif --}}
        <div class="col-lg-7">
            <div class="border rounded-3 bg-white overflow-hidden">
                <div class="px-3 py-3 border-bottom d-flex justify-content-between align-items-center bg-light">
                    <div>
                        <h2 class="h6 fw-bold text-dark mb-0">12 Komoditas Utama yang Tayang ke Warga</h2>
                        @if($monitor['has_data'] ?? false)
                            @php $activeTab = $monitor['tabs'][$monitor['default_tab']]; @endphp
                            <span class="small text-muted">Menampilkan acuan utama: <strong>{{ $activeTab['label'] }}</strong> ({{ $activeTab['total_count'] }} total komoditas tersimpan)</span>
                        @endif
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0" style="font-variant-numeric: tabular-nums;">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3 py-2 small text-secondary">Komoditas</th>
                                <th class="py-2 small text-secondary">Satuan</th>
                                <th class="py-2 small text-secondary text-end">Kemarin</th>
                                <th class="py-2 small text-secondary text-end">Hari Ini</th>
                                <th class="pe-3 py-2 small text-secondary text-end">Perubahan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if($monitor['has_data'] ?? false)
                                @php $activeTab = $monitor['tabs'][$monitor['default_tab']]; @endphp
                                @foreach($activeTab['featured'] as $item)
                                    <tr>
                                        <td class="ps-3 py-2 fw-semibold text-dark">
                                            {{ $item['name'] }}
                                            @if(!empty($item['is_area_fallback']))
                                                <span class="badge bg-light text-secondary border ms-1">Rata-rata Kab.</span>
                                            @endif
                                        </td>
                                        <td class="py-2 small text-muted">{{ $item['unit'] }}</td>
                                        <td class="py-2 small text-muted text-end">
                                            {{ $item['price_yesterday'] > 0 ? 'Rp ' . number_format($item['price_yesterday'], 0, ',', '.') : '-' }}
                                        </td>
                                        <td class="py-2 fw-bold text-dark text-end">
                                            Rp {{ number_format($item['price_today'], 0, ',', '.') }}
                                        </td>
                                        <td class="pe-3 py-2 text-end small">
                                            @if($item['trend'] === 'up')
                                                <span class="text-danger fw-bold">&uarr; +Rp {{ number_format($item['change_amount'], 0, ',', '.') }}</span>
                                            @elseif($item['trend'] === 'down')
                                                <span class="text-success fw-bold">&darr; -Rp {{ number_format(abs($item['change_amount']), 0, ',', '.') }}</span>
                                            @else
                                                <span class="text-muted">Tetap</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            @else
                                <tr>
                                    <td colspan="5" class="text-center py-5 text-muted small">
                                        Belum ada data harga bahan pokok tersimpan. Klik tombol <strong>Sinkronkan Sekarang</strong> di kanan atas.
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Form Opsional: Input Sidak Pasar Lokal Kecamatan --}}
            <div class="border rounded-3 bg-white mt-4 overflow-hidden">
                <div class="px-3 py-3 border-bottom bg-light d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="h6 fw-bold text-dark mb-0">Input Sidak Pasar Lokal ({{ $config['local_market_name'] }}) — Opsional</h2>
                        <span class="small text-muted">Isi hanya saat petugas kecamatan melakukan pemantauan langsung/operasi pasar lokal (berlaku aktif 7 hari).</span>
                    </div>
                    @if($latestLocalRows->isNotEmpty())
                        <form action="{{ route('kecamatan.umkm.sembako.local.clear') }}" method="POST" onsubmit="return confirm('Hapus harga manual pasar lokal dan kembali ke otomatis SISKAPERBAPO?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger btn-sm">Reset Override Lokal</button>
                        </form>
                    @endif
                </div>
                <form action="{{ route('kecamatan.umkm.sembako.local.save') }}" method="POST" class="p-3">
                    @csrf
                    <div class="row g-3 mb-3">
                        <div class="col-sm-5">
                            <label class="form-label small fw-semibold">Tanggal Pantauan</label>
                            <input type="date" name="effective_date" class="form-control form-control-sm" value="{{ now('Asia/Jakarta')->toDateString() }}" required>
                        </div>
                        <div class="col-sm-7">
                            <label class="form-label small fw-semibold">Catatan Pantauan (Opsional)</label>
                            <input type="text" name="notes" class="form-control form-control-sm" placeholder="Contoh: Sidak Pasar menjelang Ramadan">
                        </div>
                    </div>
                    <div class="row g-2">
                        @foreach($featuredMap as $slug => $meta)
                            @php $existingLocal = $latestLocalRows->get($slug); @endphp
                            <div class="col-sm-6">
                                <label class="form-label small text-secondary mb-1">{{ $meta['label'] }}</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text">Rp</span>
                                    <input type="number" name="prices[{{ $slug }}]" min="0" step="100"
                                        class="form-control" style="font-variant-numeric: tabular-nums;"
                                        value="{{ $existingLocal?->price_today ?? '' }}"
                                        placeholder="Kosongkan bila ikut SISKAPERBAPO">
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-3 text-end">
                        <button type="submit" class="btn btn-success btn-sm px-3">
                            <i class="fas fa-check me-1"></i> Simpan Pantauan Pasar Lokal
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Kolom Kanan: Konfigurasi Sumber Wilayah & Pasar Terdekat --}}
        <div class="col-lg-5">
            <div class="border rounded-3 bg-white overflow-hidden">
                <div class="px-3 py-3 border-bottom bg-light">
                    <h2 class="h6 fw-bold text-dark mb-0">Konfigurasi Sumber Pasar Terdekat</h2>
                    <span class="small text-muted">Mendukung Multi-Kecamatan &amp; failover otomatis bila pasar utama jarang update.</span>
                </div>
                <form action="{{ route('kecamatan.umkm.sembako.settings.update') }}" method="POST" class="p-3">
                    @csrf
                    @method('PUT')

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Mode Sumber Data Resmi</label>
                        <select name="source_mode" class="form-select form-select-sm">
                            <option value="bapanas" {{ ($config['source_mode'] ?? 'bapanas') === 'bapanas' ? 'selected' : '' }}>Panel Harga Bapanas JSON (Stabil di VPS Cloud)</option>
                            <option value="siskaperbapo" {{ ($config['source_mode'] ?? '') === 'siskaperbapo' ? 'selected' : '' }}>SISKAPERBAPO Jatim + Fallback Bapanas</option>
                            <option value="auto" {{ ($config['source_mode'] ?? '') === 'auto' ? 'selected' : '' }}>Otomatis (SISKAPERBAPO lalu Bapanas)</option>
                        </select>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">ID Provinsi Bapanas</label>
                            <input type="number" name="bapanas_province_id" class="form-control form-control-sm" value="{{ $config['bapanas_province_id'] ?? 15 }}">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">ID Kab/Kota Bapanas</label>
                            <input type="number" name="bapanas_city_id" class="form-control form-control-sm" value="{{ $config['bapanas_city_id'] ?? 238 }}">
                        </div>
                        <div class="col-12">
                            <div class="form-text small">Jawa Timur = <code>15</code> · Kab. Probolinggo = <code>238</code> (bukan Kota Probolinggo <code>258</code>).</div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Kode Kabupaten/Kota SISKAPERBAPO</label>
                        <input type="text" name="kabkota" class="form-control form-control-sm" value="{{ $config['kabkota'] }}" required>
                        <div class="form-text small">Gunakan <code>probolinggokab</code> untuk Kabupaten Probolinggo (bukan <code>probolinggokota</code>).</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Nama Wilayah Kabupaten/Kota</label>
                        <input type="text" name="area_name" class="form-control form-control-sm" value="{{ $config['area_name'] }}" required>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="form-label small fw-semibold">ID Pasar Terdekat</label>
                            <input type="text" name="primary_market_code" class="form-control form-control-sm" value="{{ $config['primary_market_code'] }}" required>
                        </div>
                        <div class="col-8">
                            <label class="form-label small fw-semibold">Nama Pasar Terdekat (Utama)</label>
                            <input type="text" name="primary_market_name" class="form-control form-control-sm" value="{{ $config['primary_market_name'] }}" required>
                        </div>
                        <div class="col-12">
                            <div class="form-text small">Kode resmi Kab. Probolinggo: <code>85</code> = Pasar Semampir (Kraksaan), <code>83</code> = Pasar Dringu, <code>84</code> = Pasar Leces.</div>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="form-label small fw-semibold">ID Pasar Cadangan</label>
                            <input type="text" name="secondary_market_code" class="form-control form-control-sm" value="{{ $config['secondary_market_code'] }}">
                        </div>
                        <div class="col-8">
                            <label class="form-label small fw-semibold">Nama Pasar Cadangan Aktif</label>
                            <input type="text" name="secondary_market_name" class="form-control form-control-sm" value="{{ $config['secondary_market_name'] }}">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Label Pasar Lokal Kecamatan</label>
                        <input type="text" name="local_market_name" class="form-control form-control-sm" value="{{ $config['local_market_name'] }}" required>
                    </div>

                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="isHomepageEnabled" name="is_homepage_enabled" value="1" {{ $config['is_homepage_enabled'] ? 'checked' : '' }}>
                        <label class="form-check-label small fw-semibold" for="isHomepageEnabled">
                            Tampilkan Papan Harga Bahan Pokok di Beranda Utama
                        </label>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm w-100 py-2">
                        Simpan Konfigurasi Pasar
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

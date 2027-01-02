@extends('layouts.kecamatan')

@section('title', 'Buat Kunci Akses Baru')

@section('content')
    <style>
        .bsk-form-wrap {
            --bsk-ink: #0f172a;
            --bsk-muted: #475569;
            --bsk-surface: #f8fafc;
            --bsk-border: #e2e8f0;
            --bsk-accent: #1d4ed8;
            --bsk-accent-hover: #1e40af;
            --bsk-accent-soft: #eff6ff;
            max-width: 820px;
            color: var(--bsk-ink);
        }

        .bsk-form-card {
            background: #ffffff;
            border: 1px solid var(--bsk-border);
            border-radius: 10px;
        }

        .bsk-preset-card {
            display: block;
            border: 1px solid var(--bsk-border);
            border-radius: 8px;
            padding: 0.875rem 1rem;
            cursor: pointer;
            transition: border-color 0.15s ease, background-color 0.15s ease;
            background: #ffffff;
            height: 100%;
        }

        .bsk-preset-card:hover {
            border-color: #94a3b8;
            background: var(--bsk-surface);
        }

        .bsk-preset-input:checked + .bsk-preset-card {
            border-color: var(--bsk-accent);
            background: var(--bsk-accent-soft);
            box-shadow: 0 0 0 1px var(--bsk-accent);
        }

        .bsk-btn-primary {
            background-color: var(--bsk-accent);
            border: 1px solid var(--bsk-accent);
            color: #ffffff;
            font-weight: 500;
            font-size: 0.875rem;
            padding: 0.55rem 1.15rem;
            border-radius: 8px;
        }

        .bsk-btn-primary:hover {
            background-color: var(--bsk-accent-hover);
            border-color: var(--bsk-accent-hover);
            color: #ffffff;
        }
    </style>

    <div class="container-fluid py-4">
        <div class="mx-auto bsk-form-wrap">

            {{-- Breadcrumb / Back --}}
            <div class="mb-3">
                <a href="{{ route('kecamatan.settings.api-tokens.index') }}"
                    class="text-decoration-none small fw-medium" style="color: var(--bsk-muted);">
                    <i class="fas fa-arrow-left me-1"></i>Kembali ke Pusat Berbagi Data
                </a>
            </div>

            <div class="mb-4">
                <h4 class="fw-bold mb-1" style="letter-spacing: -0.01em;">Tambah Kunci Akses Aplikasi Mitra</h4>
                <p class="small mb-0" style="color: var(--bsk-muted);">
                    Pilih peran aplikasi mitra agar sistem mengatur izin akses secara otomatis sesuai prinsip keamanan data.
                </p>
            </div>

            <div class="bsk-form-card p-4">
                <form action="{{ route('kecamatan.settings.api-tokens.store') }}" method="POST" id="createTokenForm">
                    @csrf

                    {{-- Bagian 1: Identitas --}}
                    <div class="mb-4 pb-4 border-bottom" style="border-color: var(--bsk-border) !important;">
                        <h6 class="fw-semibold mb-3">1. Identitas Aplikasi Mitra</h6>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="name" class="form-label small fw-semibold">
                                    Nama Aplikasi / Instansi <span class="text-danger">*</span>
                                </label>
                                <input type="text" class="form-control @error('name') is-invalid @enderror"
                                    id="name" name="name" value="{{ old('name') }}"
                                    placeholder="Contoh: Website Desa {{ appProfile()->sampleDesaNames(1)[0] ?? 'Sukamaju' }}" required>
                                @error('name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6">
                                <label for="description" class="form-label small fw-semibold">
                                    Catatan Peruntukan (Opsional)
                                </label>
                                <input type="text" class="form-control @error('description') is-invalid @enderror"
                                    id="description" name="description" value="{{ old('description') }}"
                                    placeholder="Contoh: Sinkronisasi berita & UMKM harian">
                                @error('description')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>

                    {{-- Bagian 2: Preset Peran & Izin --}}
                    <div class="mb-4 pb-4 border-bottom" style="border-color: var(--bsk-border) !important;">
                        <h6 class="fw-semibold mb-1">2. Pilih Jenis Akses (Preset Peran)</h6>
                        <p class="small mb-3" style="color: var(--bsk-muted);">
                            Pilih salah satu preset yang paling sesuai, atau pilih <strong>Kustom</strong> untuk mengatur izin satu per satu.
                        </p>

                        @php $selectedPreset = old('preset', 'website-desa'); @endphp

                        <div class="row g-2 mb-3">
                            @foreach($presets as $presetKey => $preset)
                                <div class="col-md-6">
                                    <input type="radio" class="btn-check bsk-preset-input" name="preset"
                                        id="preset_{{ $presetKey }}" value="{{ $presetKey }}"
                                        data-abilities='@json($preset['abilities'])'
                                        @checked($selectedPreset === $presetKey)>
                                    <label class="bsk-preset-card" for="preset_{{ $presetKey }}">
                                        <div class="fw-semibold small mb-1" style="color: var(--bsk-ink);">
                                            {{ $preset['label'] }}
                                        </div>
                                        <div class="small" style="color: var(--bsk-muted); line-height: 1.45;">
                                            {{ $preset['summary'] }}
                                        </div>
                                    </label>
                                </div>
                            @endforeach

                            <div class="col-md-6">
                                <input type="radio" class="btn-check bsk-preset-input" name="preset"
                                    id="preset_custom" value="custom"
                                    @checked($selectedPreset === 'custom')>
                                <label class="bsk-preset-card" for="preset_custom">
                                    <div class="fw-semibold small mb-1" style="color: var(--bsk-ink);">
                                        Kustom (Pilih Izin Manual)
                                    </div>
                                    <div class="small" style="color: var(--bsk-muted); line-height: 1.45;">
                                        Tentukan sendiri modul data mana saja yang boleh diakses oleh aplikasi mitra.
                                    </div>
                                </label>
                            </div>
                        </div>

                        {{-- Custom Abilities Checklist --}}
                        <div id="customAbilitiesBox" class="p-3 rounded"
                            style="background: var(--bsk-surface); border: 1px solid var(--bsk-border); {{ $selectedPreset === 'custom' ? '' : 'display:none;' }}">
                            <div class="small fw-semibold mb-2" style="color: var(--bsk-ink);">
                                Pilih Izin Akses (Minimal 1):
                            </div>
                            <div class="row g-2">
                                @foreach($abilities as $key => $description)
                                    <div class="col-md-6">
                                        <div class="form-check">
                                            <input class="form-check-input ability-checkbox" type="checkbox"
                                                name="abilities[]" value="{{ $key }}" id="ability_{{ $key }}"
                                                @checked(in_array($key, old('abilities', [])))>
                                            <label class="form-check-label small" for="ability_{{ $key }}">
                                                <span class="font-monospace fw-semibold" style="color: var(--bsk-ink);">{{ $key }}</span>
                                                <div style="color: var(--bsk-muted); font-size: 0.78rem;">{{ $description }}</div>
                                            </label>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        @error('abilities')
                            <div class="text-danger small mt-2">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Bagian 3: Batas & Masa Berlaku --}}
                    <div class="mb-4">
                        <h6 class="fw-semibold mb-3">3. Batas Permintaan &amp; Masa Berlaku</h6>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="rate_limit_per_minute" class="form-label small fw-semibold">
                                    Batas Permintaan / Menit
                                </label>
                                <input type="number" min="10" max="600"
                                    class="form-control @error('rate_limit_per_minute') is-invalid @enderror"
                                    id="rate_limit_per_minute" name="rate_limit_per_minute"
                                    value="{{ old('rate_limit_per_minute', 60) }}">
                                @error('rate_limit_per_minute')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <div class="form-text">Standar aman: 60 permintaan per menit.</div>
                            </div>
                            <div class="col-md-6">
                                <label for="expires_at" class="form-label small fw-semibold">
                                    Tanggal Kedaluwarsa (Opsional)
                                </label>
                                <input type="datetime-local"
                                    class="form-control @error('expires_at') is-invalid @enderror"
                                    id="expires_at" name="expires_at" value="{{ old('expires_at') }}">
                                @error('expires_at')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <div class="form-text">Kosongkan jika kunci aktif hingga dicabut manual.</div>
                            </div>
                        </div>
                    </div>

                    {{-- Notice Show-Once --}}
                    <div class="p-3 rounded mb-4 d-flex align-items-start gap-2 small"
                        style="background: #fffbeb; border: 1px solid #fde68a; color: #92400e;">
                        <i class="fas fa-shield-alt mt-1"></i>
                        <div>
                            <strong>Tampil Sekali:</strong> Kunci akses penuh hanya akan ditampilkan satu kali setelah tombol ditekan dan tidak disimpan dalam bentuk teks mentah di server.
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <button type="submit" class="btn bsk-btn-primary">
                            <i class="fas fa-key me-2"></i>Buat Kunci Akses
                        </button>
                        <a href="{{ route('kecamatan.settings.api-tokens.index') }}"
                            class="btn btn-outline-secondary btn-sm px-3 py-2">
                            Batal
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const radios = document.querySelectorAll('input[name="preset"]');
                const customBox = document.getElementById('customAbilitiesBox');

                function syncPresetUI() {
                    const checked = document.querySelector('input[name="preset"]:checked');
                    if (!checked) return;
                    customBox.style.display = checked.value === 'custom' ? 'block' : 'none';
                }

                radios.forEach(r => r.addEventListener('change', syncPresetUI));
                syncPresetUI();
            });
        </script>
    @endpush
@endsection

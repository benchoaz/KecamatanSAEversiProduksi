@extends('layouts.kecamatan')

@section('title', 'Edit Pengumuman')

@section('content')
    <div class="container-fluid px-4 py-4">
        <div class="mb-4">
            <a href="{{ route('kecamatan.announcements.index') }}"
                class="btn btn-link text-slate-500 text-decoration-none p-0 small fw-bold">
                <i class="fas fa-arrow-left me-1"></i> Kembali ke Daftar
            </a>
        </div>

        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="card border-0 shadow-premium rounded-4 overflow-hidden border border-slate-100">
                    <div class="card-header bg-white py-3 px-4 border-bottom border-light">
                        <h5 class="mb-0 fw-bold fs-6">Ubah Data Pengumuman</h5>
                    </div>
                    <div class="card-body p-4">
                        @if($errors->any())
                            <div class="alert alert-danger border-0 rounded-3 small mb-3">
                                <ul class="mb-0 ps-3">
                                    @foreach($errors->all() as $err)
                                        <li>{{ $err }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        <form action="{{ route('kecamatan.announcements.update', $announcement->id) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label small fw-bold text-slate-700">Judul Pengumuman</label>
                                    <input type="text" name="title" class="form-control bg-slate-50 border-slate-200 @error('title') is-invalid @enderror"
                                        value="{{ old('title', $announcement->title) }}" required>
                                    @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>

                                <div class="col-12">
                                    <label class="form-label small fw-bold text-slate-700">Isi Pengumuman</label>
                                    <textarea name="content" class="form-control bg-slate-50 border-slate-200 h-32 @error('content') is-invalid @enderror" required
                                        maxlength="500">{{ old('content', $announcement->content) }}</textarea>
                                    @error('content')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <div class="text-[10px] text-slate-400 mt-1 italic">Maksimal 500 karakter. Gunakan
                                        bahasa formal pemerintahan.</div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-slate-700">Target Audiens</label>
                                    <select name="target_type" id="target_type"
                                        class="form-select bg-slate-50 border-slate-200" required>
                                        <option value="public" {{ $announcement->target_type == 'public' ? 'selected' : '' }}>Publik (Landing Page)</option>
                                        <option value="service" {{ $announcement->target_type == 'service' ? 'selected' : '' }}>Publik (Halaman Pelayanan)</option>
                                        <option value="all_desa" {{ $announcement->target_type == 'all_desa' ? 'selected' : '' }}>Semua Desa (Dashboard Desa)</option>
                                        <option value="specific_desa" {{ $announcement->target_type == 'specific_desa' ? 'selected' : '' }}>Desa Tertentu</option>
                                        <option value="internal" {{ $announcement->target_type == 'internal' ? 'selected' : '' }}>Internal Kecamatan Saja</option>
                                    </select>
                                </div>

                                <div class="col-md-6" id="specific_desa_container"
                                    style="{{ $announcement->target_type == 'specific_desa' ? '' : 'display: none;' }}">
                                    <label class="form-label small fw-bold text-slate-700">Pilih Desa</label>
                                    <select name="target_desa_ids[]" class="form-select bg-slate-50 border-slate-200"
                                        multiple style="height: 100px;">
                                        @php $selectedDesa = $announcement->target_desa_ids ?? []; @endphp
                                        @foreach($desa as $d)
                                            <option value="{{ $d->id }}" {{ in_array($d->id, $selectedDesa) ? 'selected' : '' }}>{{ $d->nama_desa }}</option>
                                        @endforeach
                                    </select>
                                    <div class="text-[10px] text-slate-400 mt-1">Tahan Ctrl untuk memilih lebih dari satu.
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-slate-700">Tanggal Mulai</label>
                                    <input type="date" name="start_date" class="form-control bg-slate-50 border-slate-200 @error('start_date') is-invalid @enderror"
                                        value="{{ old('start_date', $announcement->start_date->format('Y-m-d')) }}" required>
                                    @error('start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-slate-700">Tanggal Berakhir</label>
                                    <input type="date" name="end_date" class="form-control bg-slate-50 border-slate-200 @error('end_date') is-invalid @enderror"
                                        value="{{ old('end_date', $announcement->end_date->format('Y-m-d')) }}" required>
                                    @error('end_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-slate-700" for="display_mode">Mode Tampilan</label>
                                    <select name="display_mode" id="display_mode" class="form-select bg-slate-50 border-slate-200" required>
                                        <option value="ticker" {{ old('display_mode', $announcement->display_mode) == 'ticker' ? 'selected' : '' }}>Tulisan Berjalan (Ticker)</option>
                                        <option value="banner" {{ old('display_mode', $announcement->display_mode) == 'banner' ? 'selected' : '' }}>Banner Statis</option>
                                        <option value="notification" {{ old('display_mode', $announcement->display_mode) == 'notification' ? 'selected' : '' }}>Notifikasi Popup</option>
                                    </select>
                                </div>

                                <div class="col-md-4" id="ticker_speed_container"
                                    style="{{ old('display_mode', $announcement->display_mode) === 'ticker' ? '' : 'display: none;' }}">
                                    <label class="form-label small fw-bold text-slate-700" for="ticker_speed">Kecepatan Teks Berjalan</label>
                                    <select name="ticker_speed" id="ticker_speed" class="form-select bg-slate-50 border-slate-200">
                                        @php $selectedSpeed = old('ticker_speed', \App\Models\Announcement::normalizeTickerSpeed($announcement->ticker_speed)); @endphp
                                        @foreach(\App\Models\Announcement::tickerSpeedOptions() as $value => $label)
                                            <option value="{{ $value }}" {{ $selectedSpeed === $value ? 'selected' : '' }}>
                                                {{ $label }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-slate-700">Prioritas</label>
                                    <select name="priority" class="form-select bg-slate-50 border-slate-200" required>
                                        <option value="normal" {{ old('priority', $announcement->priority) == 'normal' ? 'selected' : '' }}>
                                            Normal</option>
                                        <option value="important" {{ old('priority', $announcement->priority) == 'important' ? 'selected' : '' }}>Penting / Urgent</option>
                                    </select>
                                </div>

                                <div class="col-12">
                                    <div class="form-check form-switch pt-1">
                                        <input class="form-check-input" type="checkbox" name="is_active" id="is_active" {{ $announcement->is_active ? 'checked' : '' }}>
                                        <label class="form-check-label small fw-bold text-slate-700" for="is_active">Status
                                            Aktif</label>
                                    </div>
                                </div>
                            </div>

                            <hr class="my-4 border-slate-100">

                            <div class="d-flex justify-content-end gap-2">
                                <button type="submit" class="btn btn-primary px-5 rounded-3 fw-bold shadow-sm">Simpan
                                    Perubahan</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            document.getElementById('target_type').addEventListener('change', function () {
                const specificDesaContainer = document.getElementById('specific_desa_container');
                if (this.value === 'specific_desa') {
                    specificDesaContainer.style.display = 'block';
                } else {
                    specificDesaContainer.style.display = 'none';
                }
            });

            function toggleTickerSpeed() {
                const displayMode = document.getElementById('display_mode');
                const tickerSpeedContainer = document.getElementById('ticker_speed_container');
                if (displayMode && tickerSpeedContainer) {
                    tickerSpeedContainer.style.display = displayMode.value === 'ticker' ? 'block' : 'none';
                }
            }

            document.getElementById('display_mode').addEventListener('change', toggleTickerSpeed);
            window.addEventListener('load', toggleTickerSpeed);
        </script>
    @endpush
@endsection
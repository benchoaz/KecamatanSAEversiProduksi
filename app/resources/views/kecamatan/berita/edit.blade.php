@extends('layouts.kecamatan')

@section('title', 'Edit Berita')

@section('content')
    <div class="container-fluid px-4 py-4">
        <div class="mb-4">
            <a href="{{ route('kecamatan.berita.index') }}"
                class="btn btn-link text-slate-500 text-decoration-none p-0 small fw-bold">
                <i class="fas fa-arrow-left me-1"></i> Kembali ke Daftar
            </a>
        </div>

        @if(session('success'))
            <div class="alert alert-success border-0 shadow-sm rounded-4 mb-4">
                <i class="fas fa-check-circle me-2"></i> {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger border-0 shadow-sm rounded-4 mb-4">
                <i class="fas fa-exclamation-triangle me-2"></i> {{ session('error') }}
            </div>
        @endif

        @if($berita->distributionLogs && $berita->distributionLogs->isNotEmpty())
            <div class="card border-0 shadow-premium rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white py-3 px-4 border-bottom border-light d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold fs-6"><i class="fas fa-satellite-dish me-2 text-primary"></i>Status Distribusi Omnichannel</h5>
                    <span class="small text-slate-400">{{ $berita->distributionLogs->count() }} kanal tercatat</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-4 py-2 small text-slate-500">Kanal / Target</th>
                                <th class="px-3 py-2 small text-slate-500">Status</th>
                                <th class="px-3 py-2 small text-slate-500">Detail / Link</th>
                                <th class="px-4 py-2 small text-slate-500 text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($berita->distributionLogs as $log)
                                <tr>
                                    <td class="px-4 py-2">
                                        <div class="fw-bold small text-slate-800">{{ $log->target_name_snapshot }}</div>
                                        <div class="text-[11px] text-slate-400">{{ strtoupper($log->channel_type) }} • Percobaan: {{ $log->attempts }}</div>
                                    </td>
                                    <td class="px-3 py-2">
                                        <span class="badge {{ $log->status_badge_class }}">{{ $log->status_label }}</span>
                                    </td>
                                    <td class="px-3 py-2 small">
                                        @if($log->remote_url)
                                            <a href="{{ $log->remote_url }}" target="_blank" class="text-decoration-none">
                                                <i class="fas fa-external-link-alt me-1"></i>Lihat hasil
                                            </a>
                                        @endif
                                        @if($log->error_message)
                                            <div class="text-danger small">{{ $log->error_message }}</div>
                                        @elseif($log->response_excerpt)
                                            <div class="text-slate-500 small">{{ \Illuminate\Support\Str::limit($log->response_excerpt, 120) }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2 text-end">
                                        @if($log->status !== \App\Models\NewsDistributionLog::STATUS_PUBLISHED)
                                            <form action="{{ route('kecamatan.berita.distribution.retry', $log->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-primary rounded-3 fw-bold">
                                                    <i class="fas fa-redo me-1"></i> Kirim Ulang
                                                </button>
                                            </form>
                                        @else
                                            <span class="text-success small"><i class="fas fa-check"></i> Selesai</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <form action="{{ route('kecamatan.berita.update', $berita->id) }}" method="POST" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            <div class="row">
                <div class="col-lg-8">
                    <!-- Main Editor -->
                    <div class="card border-0 shadow-premium rounded-4 overflow-hidden mb-4">
                        <div class="card-header bg-white py-3 px-4 border-bottom border-light">
                            <h5 class="mb-0 fw-bold fs-6">Edit Konten Berita</h5>
                        </div>
                        <div class="card-body p-4">
                            <div class="mb-4">
                                <label class="form-label small fw-bold text-slate-700">Judul Berita</label>
                                <input type="text" name="judul" id="input-judul"
                                    class="form-control form-control-lg bg-slate-50 border-slate-200 fw-bold @error('judul') is-invalid @enderror"
                                    placeholder="Masukkan judul berita yang menarik..."
                                    value="{{ old('judul', $berita->judul) }}" required>
                                @error('judul') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <div class="mb-4">
                                <label class="form-label small fw-bold text-slate-700">Ringkasan (Snippet)</label>
                                <textarea name="ringkasan" id="input-ringkasan" class="form-control bg-slate-50 border-slate-200" rows="3"
                                    placeholder="Tulis ringkasan singkat untuk tampilan kartu berita...">{{ old('ringkasan', $berita->ringkasan) }}</textarea>
                                <div class="text-[10px] text-slate-400 mt-1 italic">Tampil pada daftar berita di halaman
                                    depan.</div>
                            </div>

                            <div class="mb-0">
                                <label class="form-label small fw-bold text-slate-700">Isi Berita Lengkap</label>
                                <textarea name="konten" id="editor" class="form-control bg-slate-50 border-slate-200"
                                    style="min-height: 400px;"
                                    placeholder="Tuliskan berita lengkap di sini...">{{ old('konten', $berita->konten) }}</textarea>
                                @error('konten') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>

                    <!-- Social Captions Card (Reusable Partial) -->
                    @include('kecamatan.berita.partials.social_captions_card', ['existingCaptions' => is_array($berita->social_captions) ? $berita->social_captions : []])
                </div>

                <div class="col-lg-4">
                    <!-- Sidebar Control -->
                    <div class="card border-0 shadow-premium rounded-4 overflow-hidden mb-4">
                        <div class="card-header bg-white py-3 px-4 border-bottom border-light">
                            <h5 class="mb-0 fw-bold fs-6">Publikasi</h5>
                        </div>
                        <div class="card-body p-4">
                            <div class="mb-4">
                                <label class="form-label small fw-bold text-slate-700">Status</label>
                                <select name="status" class="form-select bg-slate-50 border-slate-200" required>
                                    <option value="draft" {{ old('status', $berita->status) == 'draft' ? 'selected' : '' }}>
                                        Simpan sebagai Draft</option>
                                    <option value="published" {{ old('status', $berita->status) == 'published' ? 'selected' : '' }}>Terbitkan Langsung</option>
                                </select>
                            </div>

                            <div class="mb-4">
                                <label class="form-label small fw-bold text-slate-700">Kategori</label>
                                <select name="kategori" id="input-kategori" class="form-select bg-slate-50 border-slate-200" required>
                                    <option value="">Pilih Kategori</option>
                                    @foreach(['Pemerintahan', 'Pembangunan', 'Ekonomi', 'Sosial', 'Kesehatan', 'Pendidikan', 'Umum'] as $cat)
                                        <option value="{{ $cat }}" {{ old('kategori', $berita->kategori) == $cat ? 'selected' : '' }}>{{ $cat }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="mb-4">
                                <label class="form-label small fw-bold text-slate-700">Waktu Terbit</label>
                                <input type="datetime-local" name="published_at"
                                    class="form-control bg-slate-50 border-slate-200"
                                    value="{{ old('published_at', $berita->published_at ? $berita->published_at->format('Y-m-d\TH:i') : '') }}">
                            </div>

                            <div class="mb-0 pt-2 border-top border-slate-100">
                                <div class="d-flex justify-content-between text-xs text-slate-400 mb-2">
                                    <span>Dibuat:</span>
                                    <span>{{ $berita->created_at->format('d/m/Y H:i') }}</span>
                                </div>
                                <div class="d-flex justify-content-between text-xs text-slate-400">
                                    <span>Views:</span>
                                    <span>{{ number_format($berita->view_count) }}</span>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer bg-slate-50 border-0 p-3">
                            <button type="submit" class="btn btn-primary w-100 py-2 rounded-3 fw-bold shadow-sm">
                                <i class="fas fa-save me-2"></i> Simpan Perubahan
                            </button>
                        </div>
                    </div>

                    <!-- Target Distribusi Tambahan -->
                    <div class="card border-0 shadow-premium rounded-4 overflow-hidden mb-4">
                        <div class="card-header bg-white py-3 px-4 border-bottom border-light d-flex justify-content-between align-items-center">
                            <h5 class="mb-0 fw-bold fs-6">Kirim ke Kanal Lain</h5>
                            <a href="{{ route('kecamatan.berita.targets.index') }}" class="small text-decoration-none">Atur</a>
                        </div>
                        <div class="card-body p-4">
                            @php
                                $editSocialOnly = old('social_only', (($berita->social_captions['_publish_mode'] ?? '') === 'social_only') ? '1' : '');
                            @endphp
                            <div class="form-check p-2 px-3 rounded-3 bg-slate-50 border border-slate-200 mb-3">
                                <input class="form-check-input ms-0 me-2" type="checkbox" name="social_only" value="1"
                                    id="toggle-social-only" {{ $editSocialOnly ? 'checked' : '' }}
                                    onchange="toggleSocialOnlyMode(this.checked)">
                                <label class="form-check-label small fw-bold text-slate-800" for="toggle-social-only">
                                    Khusus Media Sosial (tanpa tayang di Website Berita)
                                </label>
                                <div class="text-[11px] text-slate-500 mt-1">Cocok untuk kirim video MP4 pendek hanya ke TikTok, IG Reels, atau FB Video.</div>
                            </div>
                            <div class="small fw-bold text-slate-600 mb-2">Website Tujuan</div>
                            @forelse($websiteTargets ?? [] as $wt)
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" name="website_target_ids[]"
                                        value="{{ $wt->id }}" id="edit-wt-{{ $wt->id }}">
                                    <label class="form-check-label small fw-bold text-slate-700" for="edit-wt-{{ $wt->id }}">
                                        {{ $wt->name }}
                                    </label>
                                </div>
                            @empty
                                <div class="small text-slate-400 mb-2">Belum ada target website eksternal.</div>
                            @endforelse

                            <div class="small fw-bold text-slate-600 mt-3 mb-2">Media Sosial Aktif</div>
                            @forelse($socialAccounts ?? [] as $sa)
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="checkbox" name="social_account_ids[]"
                                        value="{{ $sa->id }}" id="edit-sa-{{ $sa->id }}">
                                    <label class="form-check-label small text-slate-700" for="edit-sa-{{ $sa->id }}">
                                        <span class="badge bg-light text-dark border me-1">{{ strtoupper($sa->platform) }}</span>
                                        {{ $sa->account_name }}
                                    </label>
                                </div>
                            @empty
                                <div class="small text-slate-400">Belum ada akun media sosial aktif.</div>
                            @endforelse
                        </div>
                    </div>

                    <!-- Thumbnail -->
                    <div class="card border-0 shadow-premium rounded-4 overflow-hidden">
                        <div class="card-header bg-white py-3 px-4 border-bottom border-light">
                            <h5 class="mb-0 fw-bold fs-6">Gambar Utama</h5>
                        </div>
                        <div class="card-body p-4 text-center">
                            <div class="mb-3">
                                <div id="image-preview"
                                    class="image-preview-container bg-slate-100 rounded-4 border-2 border-dashed border-slate-200 d-flex align-items-center justify-content-center overflow-hidden"
                                    style="aspect-ratio: 16/9; cursor: pointer;">
                                    @if($berita->thumbnail)
                                        <img id="preview-src" src="{{ $berita->thumbnail_url }}" alt="Preview"
                                            class="w-100 h-100 object-cover">
                                    @else
                                        <i class="fas fa-cloud-upload-alt fa-2x text-slate-300"></i>
                                        <img id="preview-src" src="#" alt="Preview" class="d-none w-100 h-100 object-cover">
                                    @endif
                                </div>
                            </div>
                            <input type="file" name="thumbnail" id="thumbnail-input" class="d-none"
                                accept="image/jpeg,image/png,image/jpg,image/webp">
                            <button type="button" onclick="document.getElementById('thumbnail-input').click()"
                                class="btn btn-outline-primary btn-sm rounded-pill px-4">
                                Ubah Gambar
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    @push('scripts')
        <script>
            document.getElementById('thumbnail-input').onchange = evt => {
                const [file] = evt.target.files
                if (file) {
                    const preview = document.getElementById('preview-src');
                    preview.src = URL.createObjectURL(file);
                    preview.classList.remove('d-none');
                }
            };
            function toggleSocialOnlyMode(isSocialOnly) {
                document.querySelectorAll('input[name="website_target_ids[]"]').forEach(cb => {
                    cb.disabled = isSocialOnly;
                    if (isSocialOnly) cb.checked = false;
                });
            }
            document.addEventListener('DOMContentLoaded', () => {
                const el = document.getElementById('toggle-social-only');
                if (el && el.checked) toggleSocialOnlyMode(true);
            });
        </script>
    @endpush
@endsection
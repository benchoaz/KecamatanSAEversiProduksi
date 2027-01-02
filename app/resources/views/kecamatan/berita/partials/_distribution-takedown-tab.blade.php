{{-- Tab 4: Status Distribusi Omnichannel, Analitik Klik Kanal Zero-PII, Retry & Takedown Medsos --}}
@php
    $clickTotals = isset($berita) && $berita->exists
        ? $berita->socialClicks()->selectRaw('source_channel, SUM(clicks_count) as total')->groupBy('source_channel')->pluck('total', 'source_channel')
        : collect();
    $hasSocialLogs = isset($berita) && $berita->distributionLogs && $berita->distributionLogs->contains('channel_type', \App\Models\NewsDistributionLog::CHANNEL_SOCIAL);
@endphp

@if(isset($berita) && $berita->exists)
    <div class="row g-2 mb-3">
        @foreach(['fb' => ['Facebook', 'fab fa-facebook', '#1877f2'], 'ig' => ['Instagram', 'fab fa-instagram', '#c13584'], 'tiktok' => ['TikTok', 'fab fa-tiktok', '#0f172a'], 'wa' => ['WhatsApp', 'fab fa-whatsapp', '#15803d']] as $ck => [$cl, $ci, $cc])
            <div class="col-6 col-md-3">
                <div class="border rounded-3 p-2 bg-white d-flex justify-content-between align-items-center" style="border-color:#e2e8f0;">
                    <span class="small fw-semibold" style="color:#334155;"><i class="{{ $ci }} me-1" style="color:{{ $cc }};"></i>{{ $cl }}</span>
                    <span class="fw-bold" style="color:#0f172a;font-variant-numeric:tabular-nums;">{{ (int) ($clickTotals[$ck] ?? 0) }}</span>
                </div>
            </div>
        @endforeach
    </div>
@endif

@if(isset($berita) && $berita->distributionLogs && $berita->distributionLogs->isNotEmpty())
    <div class="border rounded-3 overflow-hidden bg-white" style="border-color:#e2e8f0;">
        <div class="px-3 py-2 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2" style="background:#f8fafc;border-color:#e2e8f0;">
            <span class="fw-bold small" style="color:#0f172a;"><i class="fas fa-satellite-dish me-2" style="color:#0f5c4d;"></i>Log Distribusi &amp; Takedown</span>
            @if($hasSocialLogs)
                <form action="{{ route('kecamatan.berita.takedown', $berita->id) }}" method="POST" class="d-flex flex-wrap align-items-center gap-1"
                      onsubmit="return confirm('Tarik postingan medsos berita ini? Facebook dicoba hapus otomatis via API; IG/TikTok ditandai bila perlu hapus manual.')">
                    @csrf
                    <input type="text" name="reason" maxlength="200" class="form-control form-control-sm" placeholder="Alasan penarikan..." style="width:180px;">
                    <label class="form-check-label small me-1"><input type="checkbox" name="unpublish_web" value="1" class="form-check-input me-1">Juga draft web</label>
                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-2 fw-semibold">
                        <i class="fas fa-ban me-1"></i>Tarik Medsos
                    </button>
                </form>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead style="background:#f8fafc;">
                    <tr class="small" style="color:#475569;">
                        <th class="px-3 py-2">Kanal / Target</th>
                        <th class="px-3 py-2">Status &amp; Takedown</th>
                        <th class="px-3 py-2">Detail / Link</th>
                        <th class="px-3 py-2 text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($berita->distributionLogs as $log)
                        <tr>
                            <td class="px-3 py-2">
                                <div class="fw-semibold small" style="color:#0f172a;">{{ $log->target_name_snapshot }}</div>
                                <div class="text-muted" style="font-size:0.7rem;">{{ strtoupper($log->channel_type) }} · Percobaan: {{ $log->attempts }}</div>
                            </td>
                            <td class="px-3 py-2">
                                <span class="badge {{ $log->status_badge_class }}">{{ $log->status_label }}</span>
                                @if($log->takedown_status === 'deleted_api')
                                    <span class="badge bg-secondary-subtle text-secondary ms-1">Dihapus API</span>
                                @elseif($log->takedown_status === 'deleted_manual')
                                    <span class="badge bg-secondary-subtle text-secondary ms-1">Dihapus Manual</span>
                                @elseif($log->takedown_status === 'manual_takedown_required')
                                    <span class="badge bg-danger-subtle text-danger ms-1">Perlu Hapus Manual</span>
                                @elseif($log->takedown_status === 'cancelled')
                                    <span class="badge bg-light text-muted border ms-1">Dibatalkan</span>
                                @endif
                            </td>
                            <td class="px-3 py-2 small">
                                @if($log->remote_url)
                                    <a href="{{ $log->remote_url }}" target="_blank" rel="noopener noreferrer" class="text-decoration-none">
                                        <i class="fas fa-external-link-alt me-1"></i>Lihat post
                                    </a>
                                @endif
                                @if($log->error_message)
                                    <div class="text-danger small">{{ $log->error_message }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-2 text-end">
                                @if($log->takedown_status === 'manual_takedown_required')
                                    <form action="{{ route('kecamatan.berita.takedown.confirm', $log->id) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-success rounded-2 fw-semibold">Tandai Dihapus</button>
                                    </form>
                                @elseif($log->status !== \App\Models\NewsDistributionLog::STATUS_PUBLISHED)
                                    <form action="{{ route('kecamatan.berita.distribution.retry', $log->id) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-secondary rounded-2 fw-semibold">
                                            <i class="fas fa-redo me-1"></i>Kirim Ulang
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
@else
    <div class="border rounded-3 p-5 text-center bg-white text-muted small" style="border-color:#e2e8f0;">
        <i class="fas fa-satellite-dish fa-2x mb-2 opacity-25 d-block"></i>
        Belum ada log distribusi website atau media sosial untuk berita ini.
    </div>
@endif

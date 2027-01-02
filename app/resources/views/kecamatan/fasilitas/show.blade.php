@extends('layouts.kecamatan')

@section('title', 'Detail Pengajuan ' . $booking->booking_code)

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="mb-3">
        <a href="{{ route('kecamatan.fasilitas.bookings.index') }}" class="btn btn-link text-slate-500 text-decoration-none p-0 small fw-bold">
            <i class="fas fa-arrow-left me-1"></i> Kembali ke Antrean Fasilitas
        </a>
    </div>

    @if(session('success'))<div class="alert alert-success rounded-4 small">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger rounded-4 small">{{ session('error') }}</div>@endif

    @if($overlapCheck['hard_conflicts']->isNotEmpty() || $overlapCheck['pending_conflicts']->isNotEmpty())
        <div class="alert alert-warning rounded-4 small">
            <strong>Peringatan Tumpang Tindih Slot:</strong>
            @if($overlapCheck['hard_conflicts']->isNotEmpty())
                Terdapat {{ $overlapCheck['hard_conflicts']->count() }} jadwal <strong>Disetujui/Diblokir</strong> yang bentrok.
            @endif
            @if($overlapCheck['pending_conflicts']->isNotEmpty())
                Terdapat {{ $overlapCheck['pending_conflicts']->count() }} pengajuan <strong>Pending</strong> lain di jam yang sama.
            @endif
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 p-4">
                <div class="d-flex justify-content-between align-items-start mb-3">
                    <div>
                        <span class="text-muted small fw-bold">{{ $booking->booking_code }}</span>
                        <h2 class="fs-5 fw-bold text-dark mb-0">{{ $booking->event_title }}</h2>
                    </div>
                    <span class="badge bg-primary-subtle text-primary-emphasis rounded-pill px-3 py-2">{{ $booking->status_label }}</span>
                </div>

                <table class="table table-sm small mb-0">
                    <tr><td class="text-muted" style="width: 35%;">Fasilitas</td><td class="fw-bold">{{ $booking->facility?->name }}</td></tr>
                    <tr><td class="text-muted">Jadwal</td><td class="fw-bold">{{ $booking->start_at?->translatedFormat('l, d F Y H:i') }} s.d. {{ $booking->end_at?->format('H:i') }} WIB</td></tr>
                    <tr><td class="text-muted">Pemohon</td><td>{{ $booking->applicant_name }} ({{ $booking->applicant_type }})</td></tr>
                    <tr><td class="text-muted">Organisasi</td><td>{{ $booking->organization_name ?: '-' }}</td></tr>
                    <tr><td class="text-muted">WhatsApp</td><td>{{ $booking->applicant_phone }}</td></tr>
                    <tr><td class="text-muted">Desa / Wilayah</td><td>{{ $booking->desa?->nama_desa ?? ($booking->outside_region_label ?: '-') }}</td></tr>
                    <tr><td class="text-muted">Estimasi Peserta</td><td>{{ $booking->estimated_attendees ?: '-' }}</td></tr>
                    <tr><td class="text-muted">Surat Permohonan</td>
                        <td>
                            @if($booking->letter_file_path)
                                <a href="{{ route('kecamatan.fasilitas.bookings.letter', $booking->id) }}" target="_blank" class="btn btn-sm btn-outline-primary fw-bold">
                                    <i class="fas fa-file-alt me-1"></i> Lihat Surat (Terautentikasi)
                                </a>
                            @elseif($booking->desa_id)
                                <span class="badge bg-success-subtle text-success-emphasis rounded-pill px-2 py-1">Bebas Surat Izin Pinjam (Desa Wilayah)</span>
                            @else
                                <span class="text-muted">Tidak ada lampiran</span>
                            @endif
                        </td>
                    </tr>
                    @if($booking->status === 'approved')
                        <tr><td class="text-muted">Bukti Izin PDF</td>
                            <td>
                                <a href="{{ route('kecamatan.fasilitas.bookings.pdf', $booking->id) }}" class="btn btn-sm btn-success fw-bold">
                                    <i class="fas fa-file-pdf me-1"></i> Unduh Bukti Izin PDF + QR
                                </a>
                            </td>
                        </tr>
                    @endif
                </table>
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-4 mt-4">
                <h6 class="fw-bold mb-3">Riwayat Audit</h6>
                <ul class="list-unstyled small mb-0 space-y-2">
                    @foreach($booking->logs as $log)
                        <li class="pb-2 mb-2 border-bottom">
                            <strong>{{ strtoupper($log->action) }}</strong> oleh {{ $log->actor_label }}
                            <span class="text-muted">({{ $log->created_at?->format('d/m/Y H:i') }})</span>
                            @if($log->note)<div class="text-muted">{{ $log->note }}</div>@endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>

        <div class="col-lg-5 space-y-3">
            @if($booking->status === 'pending')
                <div class="card border-0 shadow-sm rounded-4 p-4 mb-3">
                    <h6 class="fw-bold text-success mb-3">Setujui Pengajuan</h6>
                    <form action="{{ route('kecamatan.fasilitas.bookings.approve', $booking->id) }}" method="POST">
                        @csrf
                        <textarea name="decision_note" rows="2" class="form-control form-control-sm mb-2" placeholder="Catatan izin (opsional)..."></textarea>
                        @if($overlapCheck['pending_conflicts']->isNotEmpty())
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="reject_conflicting_pending" value="1" id="rejConf" checked>
                                <label class="form-check-label small" for="rejConf">Tolak otomatis {{ $overlapCheck['pending_conflicts']->count() }} antrean pending lain yang bentrok</label>
                            </div>
                        @endif
                        <button type="submit" class="btn btn-success w-100 fw-bold">Setujui &amp; Kirim WA</button>
                    </form>
                </div>

                <div class="card border-0 shadow-sm rounded-4 p-4 mb-3">
                    <h6 class="fw-bold text-danger mb-3">Tolak Pengajuan</h6>
                    <form action="{{ route('kecamatan.fasilitas.bookings.reject', $booking->id) }}" method="POST">
                        @csrf
                        <textarea name="decision_note" rows="2" class="form-control form-control-sm mb-2" placeholder="Alasan penolakan (wajib)..." required></textarea>
                        <button type="submit" class="btn btn-outline-danger w-100 fw-bold">Tolak Pengajuan</button>
                    </form>
                </div>
            @endif

            @if(in_array($booking->status, ['pending', 'approved'], true))
                <div class="card border-0 shadow-sm rounded-4 p-4 mb-3">
                    <h6 class="fw-bold mb-3">Jadwalkan Ulang (Reschedule)</h6>
                    <form action="{{ route('kecamatan.fasilitas.bookings.reschedule', $booking->id) }}" method="POST" class="row g-2">
                        @csrf
                        <div class="col-6"><label class="small fw-bold">Tgl Mulai</label><input type="date" name="start_date" class="form-control form-control-sm" value="{{ $booking->start_at?->format('Y-m-d') }}" required></div>
                        <div class="col-6"><label class="small fw-bold">Tgl Selesai</label><input type="date" name="end_date" class="form-control form-control-sm" value="{{ $booking->end_at?->format('Y-m-d') }}"></div>
                        <div class="col-6"><label class="small fw-bold">Jam Mulai</label><input type="time" name="start_time" class="form-control form-control-sm" value="{{ $booking->start_at?->format('H:i') }}" required></div>
                        <div class="col-6"><label class="small fw-bold">Jam Selesai</label><input type="time" name="end_time" class="form-control form-control-sm" value="{{ $booking->end_at?->format('H:i') }}" required></div>
                        <div class="col-12"><input type="text" name="decision_note" class="form-control form-control-sm" placeholder="Alasan perubahan jadwal..."></div>
                        <div class="col-12"><button type="submit" class="btn btn-outline-primary btn-sm w-100 fw-bold">Simpan Jadwal Baru</button></div>
                    </form>
                </div>

                <div class="card border-0 shadow-sm rounded-4 p-4 mb-3">
                    <h6 class="fw-bold text-secondary mb-3">Batalkan / Tandai Pasca-Kegiatan</h6>
                    <form action="{{ route('kecamatan.fasilitas.bookings.cancel', $booking->id) }}" method="POST" class="mb-3">
                        @csrf
                        <input type="text" name="decision_note" class="form-control form-control-sm mb-2" placeholder="Alasan pembatalan (wajib)..." required>
                        <button type="submit" class="btn btn-sm btn-outline-danger w-100 fw-bold">Batalkan Jadwal</button>
                    </form>
                    @if($booking->status === 'approved')
                        <form action="{{ route('kecamatan.fasilitas.bookings.outcome', $booking->id) }}" method="POST">
                            @csrf
                            <select name="outcome" class="form-select form-select-sm mb-2">
                                <option value="completed">Tandai Selesai</option>
                                <option value="no_show">Tandai Tidak Hadir (No-Show)</option>
                            </select>
                            <input type="text" name="post_event_note" class="form-control form-control-sm mb-2" placeholder="Catatan kondisi fasilitas pasca-pakai...">
                            <button type="submit" class="btn btn-sm btn-dark w-100 fw-bold">Simpan Evaluasi</button>
                        </form>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

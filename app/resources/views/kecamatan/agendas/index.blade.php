@extends('layouts.kecamatan')

@section('title', 'Agenda Kegiatan Kecamatan')

@section('content')
<div class="container-fluid px-3 px-md-4 py-4">
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4 pb-2">
        <div style="max-width: 660px;">
            <h1 class="text-slate-900 fw-bold fs-3 mb-1">Agenda Kegiatan Resmi</h1>
            <p class="text-slate-500 small mb-0">Kelola jadwal kegiatan kecamatan yang tampil di Beranda, Bot WhatsApp, dan WebChat. Anda juga dapat menambahkan lewat WA dengan <code>#agenda tambah ...</code>.</p>
        </div>
        <div class="d-flex flex-wrap gap-2 flex-shrink-0">
            <button type="button" class="btn btn-outline-primary rounded-3 px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#quickAddAgendaModal">
                <i class="fas fa-calendar-plus me-1"></i> Input Cepat
            </button>
            <a href="{{ route('kecamatan.agendas.create') }}" class="btn btn-primary rounded-3 px-4 fw-semibold shadow-sm">
                <i class="fas fa-plus me-2"></i> Buat Agenda
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success border-0 shadow-sm rounded-4 p-3 mb-4">
            <i class="fas fa-check-circle me-1"></i> {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger border-0 shadow-sm rounded-4 p-3 mb-4">
            <i class="fas fa-exclamation-triangle me-1"></i> {{ session('error') }}
        </div>
    @endif

    {{-- Filter & Pencarian --}}
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body p-3 d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center gap-3">
            <div class="d-flex flex-wrap gap-2" role="group" aria-label="Filter status agenda">
                @foreach(['today' => 'Hari Ini', 'upcoming' => 'Mendatang', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan', 'all' => 'Semua'] as $fKey => $fLbl)
                    <a href="{{ route('kecamatan.agendas.index', ['filter' => $fKey, 'q' => $search]) }}"
                        class="btn btn-sm rounded-2 {{ $filter === $fKey ? 'btn-primary fw-semibold' : 'btn-light border text-slate-600' }}">
                        {{ $fLbl }}
                    </a>
                @endforeach
            </div>
            <form method="GET" action="{{ route('kecamatan.agendas.index') }}" class="d-flex gap-2">
                <input type="hidden" name="filter" value="{{ $filter }}">
                <input type="search" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="Cari judul / lokasi...">
                <button type="submit" class="btn btn-sm btn-primary px-3 flex-shrink-0">Cari</button>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-slate-50 border-bottom">
                    <tr>
                        <th class="ps-4 py-3 text-slate-500 text-[11px] fw-bold uppercase">Tanggal & Jam</th>
                        <th class="py-3 text-slate-500 text-[11px] fw-bold uppercase">Kegiatan & Lokasi</th>
                        <th class="py-3 text-slate-500 text-[11px] fw-bold uppercase">Visibilitas & Kanal</th>
                        <th class="py-3 text-center text-slate-500 text-[11px] fw-bold uppercase">Status</th>
                        <th class="pe-4 py-3 text-end text-slate-500 text-[11px] fw-bold uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($agendas as $item)
                        <tr>
                            <td class="ps-4 py-3" style="white-space: nowrap; font-variant-numeric: tabular-nums;">
                                <div class="fw-bold text-slate-800 small">{{ $item->agenda_date?->translatedFormat('D, d M Y') }}</div>
                                <div class="text-slate-500 text-[11px]">{{ $item->time_range_label }}</div>
                            </td>
                            <td class="py-3">
                                <div class="fw-bold text-slate-900 small">
                                    <span class="text-muted me-1">#AGD-{{ $item->id }}</span> {{ $item->title }}
                                </div>
                                <div class="text-slate-500 text-[11px]">
                                    <i class="fas fa-map-marker-alt me-1 text-teal-600"></i>{{ $item->location }}
                                    @if($item->facility_badge_label)
                                        <span class="badge bg-info-subtle text-info-emphasis ms-1">{{ $item->facility_badge_label }}{{ $item->blocks_facility_slot ? ' (Terkunci)' : '' }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-3">
                                <span class="badge {{ $item->is_public ? 'bg-success-subtle text-success-emphasis' : 'bg-secondary-subtle text-secondary-emphasis' }} rounded-pill">
                                    {{ $item->is_public ? 'Publik' : 'Internal' }}
                                </span>
                                <span class="badge bg-light text-muted border ms-1 text-uppercase">{{ $item->source_channel }}</span>
                            </td>
                            <td class="py-3 text-center">
                                @php
                                    $stCls = match($item->status) {
                                        'scheduled' => 'bg-primary-subtle text-primary-emphasis',
                                        'ongoing' => 'bg-success-subtle text-success-emphasis',
                                        'completed' => 'bg-secondary-subtle text-secondary-emphasis',
                                        'cancelled' => 'bg-danger-subtle text-danger-emphasis',
                                        default => 'bg-light text-dark',
                                    };
                                @endphp
                                <span class="badge {{ $stCls }} rounded-pill">{{ $item->status_label }}</span>
                            </td>
                            <td class="pe-4 py-3 text-end">
                                <div class="d-flex justify-content-end gap-1">
                                    <a href="{{ route('kecamatan.agendas.edit', $item->id) }}" class="btn btn-sm btn-light border px-2 fw-bold">Edit</a>
                                    @if($item->status !== 'cancelled')
                                        <form action="{{ route('kecamatan.agendas.destroy', $item->id) }}" method="POST" onsubmit="return confirm('Batalkan agenda #AGD-{{ $item->id }}?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger px-2 fw-bold">Batal</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="fas fa-calendar-alt fa-2x mb-2 opacity-25"></i>
                                <p class="small mb-0">Belum ada agenda pada filter ini.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($agendas->hasPages())
            <div class="card-footer bg-white py-3 px-4">{{ $agendas->links() }}</div>
        @endif
    </div>
</div>
@endsection

@section('modal')
{{-- Quick-Add Agenda Modal --}}
<div class="modal fade" id="quickAddAgendaModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="{{ route('kecamatan.agendas.store') }}" method="POST" class="modal-content rounded-4 border-0 shadow">
            @csrf
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold fs-6"><i class="fas fa-calendar-plus text-primary me-2"></i>Input Cepat Agenda Kegiatan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label small fw-bold">Judul Kegiatan</label>
                        <input type="text" name="title" class="form-control" placeholder="Contoh: Rapat Koordinasi Kepala Desa" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Tanggal</label>
                        <input type="date" name="agenda_date" class="form-control" value="{{ now('Asia/Jakarta')->toDateString() }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Jam Mulai</label>
                        <input type="time" name="start_time" class="form-control" value="09:00" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Jam Selesai (Opsional)</label>
                        <input type="time" name="end_time" class="form-control" value="12:00">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Lokasi</label>
                        <input type="text" name="location" class="form-control" placeholder="Contoh: Pendopo Kantor Kecamatan" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Kategori</label>
                        <select name="category" class="form-select" required>
                            @foreach(\App\Models\Agenda::CATEGORIES as $cKey => $cLbl)
                                <option value="{{ $cKey }}">{{ $cLbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Memakai Fasilitas Kecamatan? (Opsional)</label>
                        <select name="facility_slug" class="form-select">
                            <option value="">-- Tidak memakai fasilitas khusus --</option>
                            @foreach($facilityOptions as $fSlug => $fName)
                                <option value="{{ $fSlug }}">{{ $fName }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6 d-flex flex-column justify-content-end gap-2">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="blocks_facility_slot" value="1" id="quickBlocksSlot">
                            <label class="form-check-label small fw-bold" for="quickBlocksSlot">Kunci slot fasilitas agar tidak dibooking warga</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_public" value="1" id="quickIsPublic" checked>
                            <label class="form-check-label small fw-bold" for="quickIsPublic">Tampilkan di Beranda Publik, WA & WebChat</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary px-4 fw-bold">Simpan Agenda</button>
            </div>
        </form>
    </div>
</div>
@endsection

@extends('layouts.public')

@section('title', 'Lacak Peminjaman Fasilitas — ' . appProfile()->full_region_name)

@section('content')
<div class="max-w-3xl mx-auto px-4 sm:px-6 pt-6 sm:pt-10 pb-24 lg:pb-12">
    <div class="mb-4">
        <a href="{{ route('public.fasilitas.index') }}" class="text-xs font-bold text-slate-500 hover:text-teal-700">&larr; Kembali ke Katalog Fasilitas</a>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden mb-6">
        <div class="h-1 w-full bg-teal-700"></div>
        <div class="p-6">
            <h1 class="text-xl font-extrabold text-slate-900">Lacak Status Peminjaman Fasilitas</h1>
            <p class="text-xs text-slate-600 mt-1">Masukkan Kode Booking dan 4 digit terakhir Nomor WhatsApp pemohon (perlindungan privasi UU PDP).</p>

            @if(session('success'))
                <div class="mt-4 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-semibold">{{ session('success') }}</div>
            @endif
            @if(session('error') || $trackError)
                <div class="mt-4 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">{{ session('error') ?: $trackError }}</div>
            @endif

            <form action="{{ route('public.fasilitas.track') }}" method="POST" class="mt-4 grid grid-cols-1 sm:grid-cols-12 gap-3">
                @csrf
                <div class="sm:col-span-6">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Kode Booking</label>
                    <input type="text" name="code" value="{{ old('code', $code) }}" placeholder="PJM-20270115-ABCD" class="w-full text-sm rounded-xl border border-slate-300 px-3.5 py-2.5 uppercase" required>
                </div>
                <div class="sm:col-span-3">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">4 Digit Akhir WA</label>
                    <input type="text" name="last_four" value="{{ old('last_four', $lastFour) }}" maxlength="4" placeholder="7890" class="w-full text-sm rounded-xl border border-slate-300 px-3.5 py-2.5" required>
                </div>
                <div class="sm:col-span-3 flex items-end">
                    <button type="submit" class="w-full py-2.5 px-4 rounded-xl bg-teal-700 hover:bg-teal-800 text-white text-sm font-bold">Lacak</button>
                </div>
            </form>
        </div>
    </div>

    @if($booking)
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-100">
                <div>
                    <div class="text-xs font-bold text-slate-400">KODE BOOKING</div>
                    <div class="text-lg font-extrabold text-slate-900">{{ $booking->booking_code }}</div>
                </div>
                <span class="px-3 py-1 rounded-full text-xs font-bold {{ $booking->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($booking->status === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') }}">
                    {{ $booking->status_label }}
                </span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div><span class="text-slate-500">Fasilitas:</span> <strong class="text-slate-900">{{ $booking->facility?->name }}</strong></div>
                <div><span class="text-slate-500">Kegiatan:</span> <strong class="text-slate-900">{{ $booking->event_title }}</strong></div>
                <div><span class="text-slate-500">Mulai:</span> <strong class="text-slate-900">{{ $booking->start_at?->translatedFormat('l, d F Y H:i') }} WIB</strong></div>
                <div><span class="text-slate-500">Selesai:</span> <strong class="text-slate-900">{{ $booking->end_at?->translatedFormat('l, d F Y H:i') }} WIB</strong></div>
            </div>

            @if($booking->decision_note)
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-700">
                    <strong>Catatan Petugas:</strong> {{ $booking->decision_note }}
                </div>
            @endif

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 pt-3 border-t border-slate-100">
                @if($booking->status === 'approved')
                    <a href="{{ route('public.fasilitas.download-pdf', ['code' => $booking->booking_code, 'last_four' => $lastFour]) }}"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-teal-700 hover:bg-teal-800 text-white text-xs font-bold transition-colors">
                        <i class="fas fa-file-pdf" aria-hidden="true"></i> Unduh Bukti Izin (PDF + QR)
                    </a>
                @endif

                @if(in_array($booking->status, ['pending', 'approved'], true))
                    <form action="{{ route('public.fasilitas.self-cancel') }}" method="POST" class="w-full sm:w-auto" onsubmit="return confirm('Yakin membatalkan pengajuan ini?')">
                        @csrf
                        <input type="hidden" name="code" value="{{ $booking->booking_code }}">
                        <input type="hidden" name="last_four" value="{{ $lastFour }}">
                        <button type="submit" class="w-full sm:w-auto px-4 py-2.5 rounded-xl border border-rose-300 text-rose-700 hover:bg-rose-50 text-xs font-bold transition-colors">
                            Batalkan Pengajuan
                        </button>
                    </form>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection

@extends('layouts.public')

@section('title', 'Verifikasi Izin Pemakaian Fasilitas — ' . appProfile()->full_region_name)

@section('content')
@php
    $isValid = $booking->status === \App\Models\FacilityBooking::STATUS_APPROVED;
@endphp
<div class="max-w-xl mx-auto px-4 sm:px-6 pt-8 pb-24 lg:pb-12">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="h-1.5 w-full {{ $isValid ? 'bg-emerald-600' : 'bg-rose-600' }}"></div>
        <div class="p-6 sm:p-8 text-center">
            <div class="w-14 h-14 mx-auto rounded-full flex items-center justify-center {{ $isValid ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }} mb-3">
                <i class="fas {{ $isValid ? 'fa-circle-check' : 'fa-circle-xmark' }} text-2xl" aria-hidden="true"></i>
            </div>
            <h1 class="text-xl font-extrabold text-slate-900">
                {{ $isValid ? 'IZIN PEMAKAIAN SAH' : 'IZIN TIDAK AKTIF / ' . strtoupper($booking->status_label) }}
            </h1>
            <p class="text-xs text-slate-500 mt-1">{{ appProfile()->full_region_name }} · Verifikasi QR Resmi</p>

            <div class="mt-6 text-left bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-2 text-xs" style="font-variant-numeric: tabular-nums;">
                <div class="flex justify-between gap-2"><span class="text-slate-500">Kode Booking</span><strong class="text-slate-900">{{ $booking->booking_code }}</strong></div>
                <div class="flex justify-between gap-2"><span class="text-slate-500">Fasilitas</span><strong class="text-slate-900">{{ $booking->facility?->name }}</strong></div>
                <div class="flex justify-between gap-2"><span class="text-slate-500">Kegiatan</span><strong class="text-slate-900 text-right">{{ $publicData['event_title'] }}</strong></div>
                <div class="flex justify-between gap-2"><span class="text-slate-500">Penyelenggara</span><strong class="text-slate-900 text-right">{{ $publicData['organization_label'] }}</strong></div>
                <div class="flex justify-between gap-2"><span class="text-slate-500">Tanggal</span><strong class="text-slate-900">{{ $publicData['date'] }}</strong></div>
                <div class="flex justify-between gap-2"><span class="text-slate-500">Jam</span><strong class="text-slate-900">{{ $publicData['start_time'] }}–{{ $publicData['end_time'] }} WIB</strong></div>
                <div class="flex justify-between gap-2"><span class="text-slate-500">Status</span><strong class="{{ $isValid ? 'text-emerald-700' : 'text-rose-700' }}">{{ $publicData['status_label'] }}</strong></div>
            </div>
        </div>
    </div>
</div>
@endsection

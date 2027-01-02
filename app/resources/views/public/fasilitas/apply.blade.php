@extends('layouts.public')

@section('title', 'Ajukan Peminjaman Fasilitas — ' . appProfile()->full_region_name)

@section('content')
<div class="max-w-3xl mx-auto px-4 sm:px-6 pt-6 sm:pt-10 pb-24 lg:pb-12">
    <div class="mb-4">
        <a href="{{ route('public.fasilitas.index') }}" class="text-xs font-bold text-slate-500 hover:text-teal-700">
            &larr; Kembali ke Katalog Fasilitas
        </a>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="h-1 w-full bg-teal-700"></div>
        <div class="p-6 sm:p-8">
            <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900">Formulir Pengajuan Pemakaian Fasilitas</h1>
            <p class="text-xs sm:text-sm text-slate-600 mt-1">
                Tanpa perlu login. Anda akan menerima Kode Booking (<strong>PJM-...</strong>) &amp; konfirmasi resmi melalui WhatsApp.
            </p>

            @if(session('error'))
                <div class="mt-4 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">{{ session('error') }}</div>
            @endif
            @if($errors->any())
                <div class="mt-4 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs">
                    <ul class="list-disc ps-4 space-y-1">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @endif

            <form action="{{ route('public.fasilitas.store') }}" method="POST" enctype="multipart/form-data" class="mt-6 space-y-5">
                @csrf

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Pilih Fasilitas</label>
                    <select name="facility_id" id="facility_id" class="w-full text-sm rounded-xl border border-slate-300 px-3.5 py-2.5 bg-slate-50 focus:bg-white focus:border-teal-700" required>
                        @foreach($facilities as $f)
                            <option value="{{ $f->id }}"
                                data-require-letter="{{ $f->require_letter ? '1' : '0' }}"
                                {{ (int) old('facility_id', $selectedFacility?->id) === $f->id ? 'selected' : '' }}>
                                {{ $f->name }} ({{ $f->operating_hours_label }} · Min H-{{ $f->min_lead_days }}{{ $f->require_letter ? ' · Surat Khusus Luar Wilayah' : '' }})
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Preset Sesi Cepat --}}
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2" style="font-variant-numeric: tabular-nums;">
                    @foreach(\App\Services\Facility\FacilityScheduleService::SESSION_PRESETS as $sKey => $sVal)
                        <button type="button"
                            onclick="document.getElementById('start_time').value='{{ $sVal['start'] }}';document.getElementById('end_time').value='{{ $sVal['end'] }}';document.querySelectorAll('.js-sesi-preset').forEach(function(b){b.classList.remove('bg-teal-50','border-teal-600','text-teal-900');b.classList.add('bg-slate-50','border-slate-200','text-slate-700');});this.classList.remove('bg-slate-50','border-slate-200','text-slate-700');this.classList.add('bg-teal-50','border-teal-600','text-teal-900');"
                            class="js-sesi-preset text-[11px] font-bold px-2.5 py-2.5 rounded-xl border transition-colors {{ $rawSesi === $sKey ? 'bg-teal-50 border-teal-600 text-teal-900' : 'bg-slate-50 border-slate-200 text-slate-700 hover:border-teal-600' }}">
                            {{ $sVal['label'] }}
                        </button>
                    @endforeach
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Tanggal Mulai</label>
                        <input type="date" name="start_date" value="{{ old('start_date', $prefillDate ?: now('Asia/Jakarta')->addDays(3)->toDateString()) }}"
                            class="w-full text-sm rounded-xl border border-slate-300 px-3.5 py-2.5" required>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Tanggal Selesai (Opsional lintas hari)</label>
                        <input type="date" name="end_date" value="{{ old('end_date', $prefillDate ?: '') }}"
                            class="w-full text-sm rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Jam Mulai (WIB)</label>
                        <input type="time" name="start_time" id="start_time" value="{{ old('start_time', $prefillStart) }}"
                            class="w-full text-sm rounded-xl border border-slate-300 px-3.5 py-2.5" required>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Jam Selesai (WIB)</label>
                        <input type="time" name="end_time" id="end_time" value="{{ old('end_time', $prefillEnd) }}"
                            class="w-full text-sm rounded-xl border border-slate-300 px-3.5 py-2.5" required>
                    </div>
                </div>

                <hr class="border-slate-100">

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Jenis Pemohon</label>
                        <select name="applicant_type" class="w-full text-sm rounded-xl border border-slate-300 px-3.5 py-2.5" required>
                            @foreach(\App\Models\FacilityBooking::APPLICANT_TYPES as $tKey => $tLbl)
                                <option value="{{ $tKey }}" {{ old('applicant_type', 'perorangan') === $tKey ? 'selected' : '' }}>{{ $tLbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Nama Penanggung Jawab</label>
                        <input type="text" name="applicant_name" value="{{ old('applicant_name') }}" class="w-full text-sm rounded-xl border border-slate-300 px-3.5 py-2.5" required>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Nama Organisasi / Instansi (Opsional)</label>
                        <input type="text" name="organization_name" value="{{ old('organization_name') }}" class="w-full text-sm rounded-xl border border-slate-300 px-3.5 py-2.5" placeholder="Karang Taruna / PKK / Desa...">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Nomor WhatsApp Aktif</label>
                        <input type="text" name="applicant_phone" value="{{ old('applicant_phone') }}" class="w-full text-sm rounded-xl border border-slate-300 px-3.5 py-2.5" placeholder="0812xxxxxxxx" required>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Asal Desa</label>
                        <select name="desa_id" id="desa_id" class="w-full text-sm rounded-xl border border-slate-300 px-3.5 py-2.5">
                            <option value="">-- Luar Wilayah / Umum --</option>
                            @foreach($desas as $d)
                                <option value="{{ $d->id }}" {{ (int) old('desa_id') === $d->id ? 'selected' : '' }}>{{ $d->nama_desa }}</option>
                            @endforeach
                        </select>
                        <p class="text-[11px] text-teal-700 font-medium mt-1">Desa wilayah {{ appProfile()->full_region_name }} bebas surat izin pinjam.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Estimasi Jumlah Peserta</label>
                        <input type="number" name="estimated_attendees" value="{{ old('estimated_attendees') }}" min="1" class="w-full text-sm rounded-xl border border-slate-300 px-3.5 py-2.5" placeholder="Contoh: 100">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Nama / Judul Kegiatan</label>
                    <input type="text" name="event_title" value="{{ old('event_title') }}" class="w-full text-sm rounded-xl border border-slate-300 px-3.5 py-2.5" placeholder="Contoh: Rapat Koordinasi Karang Taruna" required>
                </div>

                <div id="letterUploadSection" class="space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label for="letter_file" class="block text-xs font-bold text-slate-700">Surat Permohonan / Proposal (PDF/JPG/PNG, maks 3 MB)</label>
                        <span id="letterRequirementBadge" class="inline-flex items-center text-[10px] font-bold uppercase tracking-wide px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 border border-slate-200">
                            Opsional
                        </span>
                    </div>

                    <div id="letterExemptNotice" class="hidden p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs leading-relaxed">
                        <div class="flex items-start gap-2.5">
                            <i class="fas fa-circle-check text-emerald-600 mt-0.5 shrink-0" aria-hidden="true"></i>
                            <div>
                                <strong class="font-bold">Bebas Surat Izin Pinjam.</strong>
                                Pemohon dari desa wilayah {{ appProfile()->full_region_name }} tidak perlu mengunggah surat izin pinjam.
                            </div>
                        </div>
                    </div>

                    <div id="letterInputWrap">
                        <input type="file" name="letter_file" id="letter_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-xs rounded-xl border border-slate-300 px-3 py-2 bg-slate-50">
                        <p id="letterHelpText" class="text-[11px] text-slate-500 mt-1">
                            Wajib untuk pemohon di luar wilayah desa {{ appProfile()->full_region_name }} pada fasilitas bersyarat surat. Berkas hanya dapat diakses oleh petugas terotorisasi.
                        </p>
                    </div>
                </div>

                <label class="flex items-start gap-2.5 p-3.5 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer">
                    <input type="checkbox" name="agreed_rules" value="1" class="mt-0.5 rounded border-slate-400 text-teal-700" required>
                    <span class="text-xs text-slate-700 leading-relaxed">
                        Saya menyetujui tata tertib pemakaian fasilitas (menjaga kebersihan, ketertiban, keamanan, bebas pungutan liar, serta bersedia dijadwalkan ulang apabila ada agenda darurat kedinasan).
                    </span>
                </label>

                <div class="pt-2 flex justify-end">
                    <button type="submit" class="w-full sm:w-auto px-6 py-3 rounded-xl bg-teal-700 hover:bg-teal-800 text-white text-sm font-bold shadow-sm transition-colors">
                        Kirim Pengajuan Pemakaian
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    (function () {
        var facilityEl = document.getElementById('facility_id');
        var desaEl = document.getElementById('desa_id');
        var badgeEl = document.getElementById('letterRequirementBadge');
        var exemptEl = document.getElementById('letterExemptNotice');
        var inputWrapEl = document.getElementById('letterInputWrap');
        var fileEl = document.getElementById('letter_file');
        var helpEl = document.getElementById('letterHelpText');

        function syncLetterRequirement() {
            if (!facilityEl || !desaEl || !fileEl) return;

            var selectedOpt = facilityEl.options[facilityEl.selectedIndex];
            var facilityRequiresLetter = selectedOpt && selectedOpt.getAttribute('data-require-letter') === '1';
            var isLocalDesa = desaEl.value !== '';

            if (isLocalDesa) {
                fileEl.required = false;
                if (exemptEl) exemptEl.classList.remove('hidden');
                if (inputWrapEl) inputWrapEl.classList.add('hidden');
                if (badgeEl) {
                    badgeEl.textContent = 'Bebas Surat (Desa Wilayah)';
                    badgeEl.className = 'inline-flex items-center text-[10px] font-bold uppercase tracking-wide px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-800 border border-emerald-200';
                }
            } else if (facilityRequiresLetter) {
                fileEl.required = true;
                if (exemptEl) exemptEl.classList.add('hidden');
                if (inputWrapEl) inputWrapEl.classList.remove('hidden');
                if (badgeEl) {
                    badgeEl.textContent = 'Wajib (Luar Wilayah)';
                    badgeEl.className = 'inline-flex items-center text-[10px] font-bold uppercase tracking-wide px-2 py-0.5 rounded-md bg-amber-50 text-amber-900 border border-amber-200';
                }
                if (helpEl) {
                    helpEl.textContent = 'Wajib unggah surat permohonan / izin pinjam karena pemohon berasal dari luar wilayah desa. Berkas hanya dapat diakses oleh petugas terotorisasi.';
                }
            } else {
                fileEl.required = false;
                if (exemptEl) exemptEl.classList.add('hidden');
                if (inputWrapEl) inputWrapEl.classList.remove('hidden');
                if (badgeEl) {
                    badgeEl.textContent = 'Opsional';
                    badgeEl.className = 'inline-flex items-center text-[10px] font-bold uppercase tracking-wide px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 border border-slate-200';
                }
                if (helpEl) {
                    helpEl.textContent = 'Opsional — Anda tetap dapat melampirkan surat permohonan atau proposal jika tersedia.';
                }
            }
        }

        if (facilityEl) facilityEl.addEventListener('change', syncLetterRequirement);
        if (desaEl) desaEl.addEventListener('change', syncLetterRequirement);
        syncLetterRequirement();
    })();
</script>
@endsection

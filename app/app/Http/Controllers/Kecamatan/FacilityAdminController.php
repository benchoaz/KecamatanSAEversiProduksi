<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\StoreFacilityRequest;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Services\ModuleSettingsService;
use App\Support\PhoneNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FacilityAdminController extends Controller
{
    public function index()
    {
        $facilities = Facility::withCount('bookings')->orderBy('sort_order')->orderBy('id')->get();
        $settings = app(ModuleSettingsService::class);
        $moduleConfig = [
            'is_active' => (bool) $settings->get('fasilitas', 'is_active', true),
            'strict_block_pending' => (bool) $settings->get('fasilitas', 'strict_block_pending', false),
            'cancel_cutoff_hours' => (int) $settings->get('fasilitas', 'cancel_cutoff_hours', 24),
            'operator_wa_numbers' => implode(', ', (array) $settings->get('fasilitas', 'operator_wa_numbers', [])),
        ];

        return view('kecamatan.fasilitas.master', compact('facilities', 'moduleConfig'));
    }

    public function store(StoreFacilityRequest $request)
    {
        $data = $this->prepareFacilityPayload($request);
        $data['slug'] = $this->uniqueSlug($data['name']);

        Facility::create($data);

        return redirect()->route('kecamatan.fasilitas.master.index')->with('success', 'Fasilitas baru berhasil ditambahkan.');
    }

    public function update(StoreFacilityRequest $request, Facility $facility)
    {
        $data = $this->prepareFacilityPayload($request, $facility);
        $facility->update($data);

        return redirect()->route('kecamatan.fasilitas.master.index')->with('success', 'Data fasilitas berhasil diperbarui.');
    }

    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'is_active' => 'nullable|boolean',
            'strict_block_pending' => 'nullable|boolean',
            'cancel_cutoff_hours' => 'required|integer|min:1|max:168',
            'operator_wa_numbers' => 'nullable|string|max:500',
        ]);

        $rawNums = preg_split('/[\s,;]+/', (string) ($validated['operator_wa_numbers'] ?? '')) ?: [];
        $phones = [];
        foreach ($rawNums as $n) {
            $norm = PhoneNormalizer::toIndonesian($n);
            if ($norm !== '') {
                $phones[] = $norm;
            }
        }

        $settings = app(ModuleSettingsService::class);
        $settings->set('fasilitas', 'is_active', $request->boolean('is_active'), 'boolean');
        $settings->set('fasilitas', 'strict_block_pending', $request->boolean('strict_block_pending'), 'boolean');
        $settings->set('fasilitas', 'cancel_cutoff_hours', (int) $validated['cancel_cutoff_hours'], 'integer');
        $settings->set('fasilitas', 'operator_wa_numbers', array_values(array_unique($phones)), 'json');

        return redirect()->route('kecamatan.fasilitas.master.index')->with('success', 'Pengaturan modul fasilitas berhasil disimpan.');
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $rows = FacilityBooking::with(['facility', 'desa'])
            ->latest('start_at')
            ->limit(1000)
            ->get();

        $filename = 'rekap_peminjaman_fasilitas_'.now('Asia/Jakarta')->format('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Kode Booking', 'Fasilitas', 'Tipe', 'Status', 'Mulai', 'Selesai', 'Kegiatan', 'Pemohon', 'Organisasi', 'Desa', 'Kanal']);
            foreach ($rows as $b) {
                fputcsv($out, [
                    $b->booking_code,
                    $b->facility?->name ?? '-',
                    $b->booking_type,
                    $b->status_label,
                    $b->start_at?->format('Y-m-d H:i'),
                    $b->end_at?->format('Y-m-d H:i'),
                    $b->event_title,
                    $b->applicant_name,
                    $b->organization_name ?? '-',
                    $b->desa?->nama_desa ?? ($b->outside_region_label ?? '-'),
                    $b->source_channel,
                ]);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function prepareFacilityPayload(StoreFacilityRequest $request, ?Facility $existing = null): array
    {
        $validated = $request->validated();
        $data = Arr::except($validated, ['cover_image', 'amenities_text']);
        $data['allow_night_slot'] = $request->boolean('allow_night_slot', true);
        $data['require_letter'] = $request->boolean('require_letter', true);
        $data['sort_order'] = (int) ($validated['sort_order'] ?? ($existing?->sort_order ?? 0));

        $amenitiesRaw = trim((string) ($validated['amenities_text'] ?? ''));
        $data['amenities'] = $amenitiesRaw !== ''
            ? array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $amenitiesRaw) ?: [])))
            : ($existing?->amenities ?? []);

        if ($request->hasFile('cover_image')) {
            $file = $request->file('cover_image');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
            $data['cover_image_path'] = Storage::disk('public')->putFileAs(
                'facilities',
                $file,
                (string) Str::uuid().'.'.$ext
            );
        }

        return $data;
    }

    protected function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'fasilitas';
        $slug = $base;
        $i = 2;
        while (Facility::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}

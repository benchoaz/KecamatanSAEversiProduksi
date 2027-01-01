<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Services\Geospatial\GeoJsonLayerService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;

class GeospasialWilayahController extends Controller
{
    public function __construct(
        private readonly GeoJsonLayerService $geoJsonLayerService
    ) {}

    public function index()
    {
        $layers = $this->geoJsonLayerService->getLayersSummary();
        $layerUrls = $this->geoJsonLayerService->getPublicLayerUrls();
        $desaAreas = $this->geoJsonLayerService->getDesaAreaComparison();
        $totalDesaLuasDb = round(array_sum(array_column($desaAreas, 'db_luas_km2')), 2);
        $totalDesaLuasGeo = round(array_sum(array_map(
            fn (array $row): float => (float) ($row['geo_luas_km2'] ?? 0),
            $desaAreas
        )), 2);

        return view('kecamatan.settings.geospasial', compact(
            'layers',
            'layerUrls',
            'desaAreas',
            'totalDesaLuasDb',
            'totalDesaLuasGeo'
        ));
    }

    public function upload(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:'.implode(',', GeoJsonLayerService::ALLOWED_TYPES),
            'geojson_file' => 'nullable|file|max:10240',
            'geojson_files' => 'nullable|array|max:50',
            'geojson_files.*' => 'file|max:10240',
            'sync_luas_desa' => 'nullable|boolean',
        ]);

        /** @var array<int, UploadedFile> $files */
        $files = [];
        if ($request->hasFile('geojson_files')) {
            $uploaded = $request->file('geojson_files');
            $files = is_array($uploaded) ? array_values($uploaded) : [$uploaded];
        } elseif ($request->hasFile('geojson_file')) {
            $files = [$request->file('geojson_file')];
        }

        if (empty($files)) {
            return redirect()->back()
                ->withErrors(['geojson_file' => 'Pilih minimal satu berkas GeoJSON (.geojson atau .json) untuk diunggah.'])
                ->withInput();
        }

        if ($validated['type'] !== 'desa' && count($files) > 1) {
            return redirect()->back()
                ->withErrors(['geojson_file' => 'Unggah multi-berkas hanya didukung untuk layer Batas Desa.'])
                ->withInput();
        }

        $rawContents = [];
        foreach ($files as $file) {
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, ['json', 'geojson'], true)) {
                return redirect()->back()
                    ->withErrors(['geojson_file' => "Ekstensi berkas '{$file->getClientOriginalName()}' harus .geojson atau .json."])
                    ->withInput();
            }

            $content = file_get_contents($file->getRealPath());
            if ($content === false) {
                return redirect()->back()
                    ->withErrors(['geojson_file' => "Gagal membaca berkas '{$file->getClientOriginalName()}'."])
                    ->withInput();
            }

            $rawContents[] = $content;
        }

        $syncAreas = $validated['type'] === 'desa' && $request->boolean('sync_luas_desa');

        try {
            $result = $this->geoJsonLayerService->processAndStore(
                $validated['type'],
                $rawContents,
                $syncAreas
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()
                ->withErrors(['geojson_file' => $e->getMessage()])
                ->withInput();
        }

        $message = "Layer GeoJSON {$validated['type']} berhasil diperbarui ({$result['feature_count']} feature";
        if (($result['merged_count'] ?? 0) > 0) {
            $message .= ", {$result['merged_count']} poligon exclave digabung menjadi MultiPolygon";
        }
        $message .= ').';

        if (is_array($result['sync_result'] ?? null)) {
            $sync = $result['sync_result'];
            $message .= " Luas wilayah {$sync['updated']} desa tersinkronisasi (total ".number_format((float) $sync['total_luas_km2'], 2).' km²).';
        }

        return redirect()->back()->with('success', $message);
    }

    public function syncAreas()
    {
        try {
            $sync = $this->geoJsonLayerService->syncDesaAreasFromLayer();
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['sync_areas' => $e->getMessage()]);
        }

        $message = "Sinkronisasi selesai: {$sync['updated']} desa diperbarui (total ".number_format((float) $sync['total_luas_km2'], 2).' km²).';
        if (! empty($sync['unmatched'])) {
            $message .= ' Feature belum cocok: '.implode(', ', array_slice($sync['unmatched'], 0, 5)).'.';
        }

        return redirect()->back()->with('success', $message);
    }

    public function destroy(string $type)
    {
        abort_unless(in_array($type, GeoJsonLayerService::ALLOWED_TYPES, true), 404);

        $deleted = $this->geoJsonLayerService->resetLayer($type);
        if (! $deleted) {
            return redirect()->back()->withErrors([
                'reset' => "Layer {$type} sedang menggunakan berkas bawaan sistem dan tidak memiliki unggahan kustom untuk direset.",
            ]);
        }

        return redirect()->back()->with('success', "Layer {$type} berhasil direset ke berkas bawaan sistem.");
    }
}

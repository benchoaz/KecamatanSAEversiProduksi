<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\CommodityPrice;
use App\Services\Economy\SembakoQueryService;
use App\Services\Economy\SembakoSyncService;
use App\Services\Economy\SiskaperbapoFetcherService;
use App\Services\ModuleSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SembakoPriceController extends Controller
{
    public function __construct(
        private SembakoSyncService $syncService,
        private SembakoQueryService $queryService,
        private ModuleSettingsService $moduleSettings
    ) {}

    public function index(): View
    {
        $config = $this->syncService->getConfig();
        $monitor = $this->queryService->getHomepageMonitorData();

        $latestLocalRows = CommodityPrice::query()
            ->where('area_code', $config['kabkota'])
            ->where('market_code', 'local')
            ->orderByDesc('effective_date')
            ->get()
            ->unique('commodity_slug')
            ->keyBy('commodity_slug');

        $featuredMap = SiskaperbapoFetcherService::FEATURED_MAP;
        $lastSyncedAt = $this->moduleSettings->get('sembako', 'last_synced_at');
        $recommendedMarketName = $this->moduleSettings->get('sembako', 'recommended_market_name', $config['primary_market_name']);

        return view('kecamatan.sembako.index', compact(
            'config',
            'monitor',
            'latestLocalRows',
            'featuredMap',
            'lastSyncedAt',
            'recommendedMarketName'
        ));
    }

    public function syncNow(): RedirectResponse
    {
        try {
            $result = $this->syncService->sync();
            $msg = "Sinkronisasi harga pangan berhasil (Data efektif: {$result['effective_date']}, Pasar acuan aktif: {$result['active_market_name']}).";
            if (! empty($result['stale_warning'])) {
                $msg .= ' Catatan: '.$result['stale_warning'];
            }

            return redirect()->route('kecamatan.umkm.sembako.index')->with('success', $msg);
        } catch (\Throwable $e) {
            return redirect()->route('kecamatan.umkm.sembako.index')
                ->with('error', 'Sinkronisasi SISKAPERBAPO gagal: '.$e->getMessage());
        }
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'source_mode' => 'nullable|in:bapanas,siskaperbapo,auto',
            'bapanas_province_id' => 'nullable|integer|min:1|max:99',
            'bapanas_city_id' => 'nullable|integer|min:0|max:9999',
            'kabkota' => 'required|string|max:50|regex:/^[a-z0-9_-]+$/i',
            'area_name' => 'required|string|max:120',
            'primary_market_code' => 'required|string|max:32|regex:/^[a-z0-9_-]+$/i',
            'primary_market_name' => 'required|string|max:120',
            'secondary_market_code' => 'nullable|string|max:32|regex:/^[a-z0-9_-]*$/i',
            'secondary_market_name' => 'nullable|string|max:120',
            'local_market_name' => 'required|string|max:120',
            'is_homepage_enabled' => 'nullable|boolean',
        ]);

        if (! empty($validated['source_mode'])) {
            $this->moduleSettings->set('sembako', 'source_mode', $validated['source_mode'], 'string');
        }
        if (array_key_exists('bapanas_province_id', $validated) && $validated['bapanas_province_id'] !== null) {
            $this->moduleSettings->set('sembako', 'bapanas_province_id', (int) $validated['bapanas_province_id'], 'integer');
        }
        if (array_key_exists('bapanas_city_id', $validated) && $validated['bapanas_city_id'] !== null) {
            $this->moduleSettings->set('sembako', 'bapanas_city_id', (int) $validated['bapanas_city_id'], 'integer');
        }
        $this->moduleSettings->set('sembako', 'kabkota', trim($validated['kabkota']), 'string');
        $this->moduleSettings->set('sembako', 'area_name', trim($validated['area_name']), 'string');
        $this->moduleSettings->set('sembako', 'primary_market_code', trim($validated['primary_market_code']), 'string');
        $this->moduleSettings->set('sembako', 'primary_market_name', trim($validated['primary_market_name']), 'string');
        $this->moduleSettings->set('sembako', 'secondary_market_code', trim((string) ($validated['secondary_market_code'] ?? '')), 'string');
        $this->moduleSettings->set('sembako', 'secondary_market_name', trim((string) ($validated['secondary_market_name'] ?? '')), 'string');
        $this->moduleSettings->set('sembako', 'local_market_name', trim($validated['local_market_name']), 'string');
        $this->moduleSettings->set('sembako', 'is_homepage_enabled', $request->boolean('is_homepage_enabled'), 'boolean');

        $this->queryService->clearCache();

        return redirect()->route('kecamatan.umkm.sembako.index')
            ->with('success', 'Konfigurasi pasar pantau harga pangan berhasil disimpan.');
    }

    public function saveLocalOverride(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'effective_date' => 'required|date',
            'notes' => 'nullable|string|max:200',
            'prices' => 'required|array',
            'prices.*' => 'nullable|numeric|min:0|max:5000000',
        ]);

        $count = $this->syncService->saveLocalMarketOverrides(
            $validated['prices'] ?? [],
            $validated['effective_date'],
            auth()->id(),
            $validated['notes'] ?? null
        );

        if ($count === 0) {
            return redirect()->route('kecamatan.umkm.sembako.index')
                ->with('error', 'Tidak ada nominal harga pasar lokal yang diisi.');
        }

        return redirect()->route('kecamatan.umkm.sembako.index')
            ->with('success', "Berhasil menyimpan {$count} harga pantauan pasar lokal kecamatan.");
    }

    public function clearLocalOverride(): RedirectResponse
    {
        $cfg = $this->syncService->getConfig();

        CommodityPrice::query()
            ->where('area_code', $cfg['kabkota'])
            ->where('market_code', 'local')
            ->delete();

        $this->queryService->clearCache();

        return redirect()->route('kecamatan.umkm.sembako.index')
            ->with('success', 'Data override pasar lokal dihapus. Tampilan kembali memakai sinkronisasi otomatis SISKAPERBAPO.');
    }
}

<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\BltDesa;
use App\Models\Desa;
use App\Models\PembangunanDesa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class PembangunanController extends Controller
{
    public function index(Request $request)
    {
        // Stats
        $stats = [
            'total_proyek' => PembangunanDesa::count(),
            'total_anggaran' => PembangunanDesa::sum('pagu_anggaran'),
            'proyek_selesai' => PembangunanDesa::where('status_kegiatan', 'Selesai')->count(),
            'proyek_berjalan' => PembangunanDesa::whereIn('status_kegiatan', ['Sedang Berjalan', 'Persiapan'])->count(),
        ];

        // Project List
        $query = PembangunanDesa::with([
            'desa',
            'logbooks' => function ($q) {
                $q->latest();
            },
        ]);

        if ($request->desa_id) {
            $query->where('desa_id', $request->desa_id);
        }

        if ($request->status) {
            $query->where('status_kegiatan', $request->status);
        }

        $projects = $query->latest()->paginate(10);

        return view('kecamatan.pembangunan.index', compact('stats', 'projects'));
    }

    public function show($id)
    {
        $project = PembangunanDesa::with(['desa', 'logbooks.createdBy'])->findOrFail($id);

        return view('kecamatan.pembangunan.show', compact('project'));
    }

    public function bltIndex(Request $request)
    {
        $query = BltDesa::with('desa')->latest();

        if ($request->filled('desa_id')) {
            $query->where('desa_id', $request->desa_id);
        }

        if ($request->filled('tahun')) {
            $query->where('tahun_anggaran', $request->tahun);
        }

        $blt = $query->paginate(20)->withQueryString();
        $desas = Desa::orderBy('nama_desa')->get();

        if (view()->exists('kecamatan.pembangunan.blt.index')) {
            return view('kecamatan.pembangunan.blt.index', compact('blt', 'desas'));
        }

        return response()->json([
            'status' => 'success',
            'data' => $blt,
        ]);
    }

    public function updateMonitoring(Request $request, $id, string $type)
    {
        $project = PembangunanDesa::findOrFail($id);

        $validated = $request->validate([
            'status_monitoring' => 'nullable|string|max:100',
            'catatan' => 'nullable|string|max:1000',
        ]);

        if ($type === 'status' && ! empty($validated['status_monitoring'])) {
            $project->status_kegiatan = $validated['status_monitoring'];
        }
        if (array_key_exists('catatan', $validated) && Schema::hasColumn('pembangunan_desa', 'catatan_monitoring')) {
            $project->catatan_monitoring = $validated['catatan'];
        }
        $project->save();

        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => 'Monitoring pembangunan diperbarui.']);
        }

        return back()->with('success', 'Monitoring pembangunan berhasil diperbarui.');
    }
}

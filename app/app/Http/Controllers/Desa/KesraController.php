<?php

namespace App\Http\Controllers\Desa;

use App\Helpers\AuditHelper;
use App\Http\Controllers\Controller;
use App\Models\Aspek;
use App\Models\Menu;
use App\Models\Submission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class KesraController extends Controller
{
    /**
     * Display a listing of Kesra submissions for the village
     */
    public function index()
    {
        $user = auth()->user();
        abort_unless($user->desa_id !== null, 403, 'Anda tidak memiliki akses ke desa.');

        $desa_id = $user->desa_id;
        $desa = $user->desa;

        // Get Kesra menu
        $menu = Menu::where('kode_menu', 'kesra')->first();

        if (! $menu) {
            return redirect()->route('desa.dashboard')->with('error', 'Menu Kesra belum dikonfigurasi.');
        }

        // Get all Kesra submissions for this village
        $submissions = Submission::where('desa_id', $desa_id)
            ->where('menu_id', $menu->id)
            ->with(['aspek', 'verifikasi'])
            ->latest()
            ->paginate(15);

        // Get Kesra aspects for category breakdown
        $aspeks = Aspek::where('menu_id', $menu->id)->get();

        return view('desa.kesra.index', compact('submissions', 'menu', 'aspeks', 'desa'));
    }

    /**
     * Show the form for creating a new Kesra submission
     */
    public function create()
    {
        $user = auth()->user();
        abort_unless($user->desa_id !== null, 403);

        $menu = Menu::where('kode_menu', 'kesra')->first();

        if (! $menu) {
            return redirect()->route('desa.kesra.index')->with('error', 'Menu Kesra belum dikonfigurasi.');
        }

        // Get aspects and indicators
        $aspeks = Aspek::where('menu_id', $menu->id)->with('indikators')->get();

        return view('desa.kesra.create', compact('menu', 'aspeks'));
    }

    /**
     * Store a newly created Kesra submission in storage
     */
    public function store(Request $request)
    {
        $user = auth()->user();
        abort_unless($user->desa_id !== null, 403);

        $validated = $request->validate([
            'aspek_id' => 'required|exists:aspek,id',
            'tahun' => 'nullable|integer|min:2020|max:2100',
            'periode' => 'nullable|in:bulanan,triwulan,semester,tahunan',
            'bulan' => 'nullable|integer|min:1|max:12',
            'triwulan' => 'nullable|integer|min:1|max:4',
            'semester' => 'nullable|integer|min:1|max:2',
            'kategori_kesra' => 'required|string|in:bansos,pendidikan,kesehatan,sosial_budaya',
            'judul' => 'required|string|max:255',
            'deskripsi' => 'required|string',
            'data_pendukung' => 'nullable|array',
        ]);

        $menu = Menu::where('kode_menu', 'kesra')->firstOrFail();

        $tahun = (int) ($validated['tahun'] ?? now()->year);
        $periode = $validated['periode'] ?? 'bulanan';
        $bulan = $periode === 'bulanan' ? (int) ($validated['bulan'] ?? now()->month) : null;
        $triwulan = $periode === 'triwulan' ? (int) ($validated['triwulan'] ?? ceil(now()->month / 3)) : null;
        $semester = $periode === 'semester' ? (int) ($validated['semester'] ?? (now()->month <= 6 ? 1 : 2)) : null;

        $exists = Submission::where([
            'desa_id' => $user->desa_id,
            'aspek_id' => $validated['aspek_id'],
            'tahun' => $tahun,
            'periode' => $periode,
            'bulan' => $bulan,
            'triwulan' => $triwulan,
            'semester' => $semester,
        ])->exists();

        if ($exists) {
            return back()->withInput()->withErrors([
                'aspek_id' => 'Laporan Kesra untuk aspek dan periode tersebut sudah ada.',
            ]);
        }

        $submission = Submission::create([
            'uuid' => (string) Str::uuid(),
            'desa_id' => $user->desa_id,
            'menu_id' => $menu->id,
            'aspek_id' => $validated['aspek_id'],
            'tahun' => $tahun,
            'periode' => $periode,
            'bulan' => $bulan,
            'triwulan' => $triwulan,
            'semester' => $semester,
            'status' => Submission::STATUS_DRAFT,
            'submitted_by' => $user->id,
            'catatan_desa' => '['.strtoupper($validated['kategori_kesra']).'] '.$validated['judul']."\n".$validated['deskripsi'],
        ]);

        AuditHelper::log('create', 'submission', $submission->id, null, $submission->toArray());

        return redirect()->route('desa.kesra.show', $submission->id)
            ->with('success', 'Data Kesra berhasil disimpan sebagai draft.');
    }

    /**
     * Display the specified Kesra submission
     */
    public function show($id)
    {
        $user = auth()->user();
        $submission = Submission::with(['desa', 'menu', 'aspek', 'jawabanIndikator', 'buktiDukung', 'verifikasi'])
            ->findOrFail($id);

        // Security check
        abort_unless($submission->desa_id === $user->desa_id, 403);

        return view('desa.kesra.show', compact('submission'));
    }

    /**
     * Show the form for editing the specified Kesra submission
     */
    public function edit($id)
    {
        $user = auth()->user();
        $submission = Submission::with(['aspek', 'jawabanIndikator'])->findOrFail($id);

        // Security checks
        abort_unless($submission->desa_id === $user->desa_id, 403);
        abort_if($submission->status === 'submitted' || $submission->status === 'approved', 403, 'Data yang sudah disubmit tidak dapat diedit.');

        $menu = $submission->menu;
        $aspeks = Aspek::where('menu_id', $menu->id)->with('indikators')->get();

        return view('desa.kesra.edit', compact('submission', 'menu', 'aspeks'));
    }

    /**
     * Update the specified Kesra submission in storage
     */
    public function update(Request $request, $id)
    {
        $user = auth()->user();
        $submission = Submission::findOrFail($id);

        // Security checks
        abort_unless($submission->desa_id === $user->desa_id, 403);
        abort_if($submission->status === 'submitted' || $submission->status === 'approved', 403);

        $validated = $request->validate([
            'aspek_id' => 'required|exists:aspek,id',
            'kategori_kesra' => 'required|string|in:bansos,pendidikan,kesehatan,sosial_budaya',
            'judul' => 'required|string|max:255',
            'deskripsi' => 'required|string',
        ]);

        $oldValues = $submission->toArray();
        $submission->update([
            'aspek_id' => $validated['aspek_id'],
            'catatan_desa' => '['.strtoupper($validated['kategori_kesra']).'] '.$validated['judul']."\n".$validated['deskripsi'],
        ]);

        AuditHelper::log('update', 'submission', $submission->id, $oldValues, $submission->fresh()->toArray());

        return redirect()->route('desa.kesra.show', $submission->id)
            ->with('success', 'Data Kesra berhasil diperbarui.');
    }

    /**
     * Submit the Kesra data for verification
     */
    public function submit(Request $request, $id)
    {
        $user = auth()->user();
        $submission = Submission::findOrFail($id);

        // Security checks
        abort_unless($submission->desa_id === $user->desa_id, 403);
        abort_if($submission->status !== 'draft', 403, 'Hanya data dengan status draft yang dapat disubmit.');

        // Update status to submitted
        $oldValues = $submission->toArray();
        $submission->update([
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        AuditHelper::log('submit', 'submissions', $id, $oldValues, $submission->fresh()->toArray());

        return redirect()->route('desa.kesra.index')
            ->with('success', 'Data Kesra berhasil dikirim untuk verifikasi Kecamatan.');
    }

    /**
     * Remove the specified Kesra submission from storage
     */
    public function destroy($id)
    {
        $user = auth()->user();
        $submission = Submission::findOrFail($id);

        // Security checks
        abort_unless($submission->desa_id === $user->desa_id, 403);
        abort_unless($submission->status === 'draft' || $submission->status === 'returned', 403, 'Data yang sudah disubmit tidak dapat dihapus.');

        // Delete associated files if any
        foreach ($submission->buktiDukung as $bukti) {
            if ($bukti->file_path) {
                Storage::disk('public')->delete($bukti->file_path);
                Storage::disk('local')->delete($bukti->file_path);
            }
            $bukti->delete();
        }

        $oldValues = $submission->toArray();
        $submission->delete();

        AuditHelper::log('delete', 'submissions', $id, $oldValues, null);

        return redirect()->route('desa.kesra.index')
            ->with('success', 'Draft data Kesra berhasil dihapus.');
    }
}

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

class TrantibumController extends Controller
{
    /**
     * Display a listing of Trantibum submissions for the village
     */
    public function index()
    {
        $user = auth()->user();
        abort_unless($user->desa_id !== null, 403, 'Anda tidak memiliki akses ke desa.');

        $desa_id = $user->desa_id;
        $desa = $user->desa;

        // Get Trantibum menu
        $menu = Menu::where('kode_menu', 'trantibum')->first();

        if (! $menu) {
            return redirect()->route('desa.dashboard')->with('error', 'Menu Trantibum belum dikonfigurasi.');
        }

        // Get all Trantibum submissions for this village
        $submissions = Submission::where('desa_id', $desa_id)
            ->where('menu_id', $menu->id)
            ->with(['aspek', 'verifikasi'])
            ->latest()
            ->paginate(15);

        return view('desa.trantibum.index', compact('submissions', 'menu', 'desa'));
    }

    /**
     * Show the form for creating a new Trantibum submission
     */
    public function create()
    {
        $user = auth()->user();
        abort_unless($user->desa_id !== null, 403);

        $menu = Menu::where('kode_menu', 'trantibum')->first();

        if (! $menu) {
            return redirect()->route('desa.trantibum.index')->with('error', 'Menu Trantibum belum dikonfigurasi.');
        }

        // Get aspects and indicators
        $aspeks = Aspek::where('menu_id', $menu->id)->with('indikators')->get();

        return view('desa.trantibum.create', compact('menu', 'aspeks'));
    }

    /**
     * Store a newly created Trantibum submission in storage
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
            'judul' => 'required|string|max:255',
            'deskripsi' => 'required|string',
            'tanggal_kejadian' => 'nullable|date',
        ]);

        $menu = Menu::where('kode_menu', 'trantibum')->firstOrFail();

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
                'aspek_id' => 'Laporan Trantibum untuk aspek dan periode tersebut sudah ada.',
            ]);
        }

        $note = $validated['judul'];
        if (! empty($validated['tanggal_kejadian'])) {
            $note .= ' (Tanggal: '.$validated['tanggal_kejadian'].')';
        }
        $note .= "\n".$validated['deskripsi'];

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
            'catatan_desa' => $note,
        ]);

        AuditHelper::log('create', 'submission', $submission->id, null, $submission->toArray());

        return redirect()->route('desa.trantibum.show', $submission->id)
            ->with('success', 'Data Trantibum berhasil disimpan sebagai draft.');
    }

    /**
     * Display the specified Trantibum submission
     */
    public function show($id)
    {
        $user = auth()->user();
        $submission = Submission::with(['desa', 'menu', 'aspek', 'jawabanIndikator', 'buktiDukung', 'verifikasi'])
            ->findOrFail($id);

        // Security check
        abort_unless($submission->desa_id === $user->desa_id, 403);

        return view('desa.trantibum.show', compact('submission'));
    }

    /**
     * Show the form for editing the specified Trantibum submission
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

        return view('desa.trantibum.edit', compact('submission', 'menu', 'aspeks'));
    }

    /**
     * Update the specified Trantibum submission in storage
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
            'judul' => 'required|string|max:255',
            'deskripsi' => 'required|string',
            'tanggal_kejadian' => 'nullable|date',
        ]);

        $note = $validated['judul'];
        if (! empty($validated['tanggal_kejadian'])) {
            $note .= ' (Tanggal: '.$validated['tanggal_kejadian'].')';
        }
        $note .= "\n".$validated['deskripsi'];

        $oldValues = $submission->toArray();
        $submission->update([
            'aspek_id' => $validated['aspek_id'],
            'catatan_desa' => $note,
        ]);

        AuditHelper::log('update', 'submission', $submission->id, $oldValues, $submission->fresh()->toArray());

        return redirect()->route('desa.trantibum.show', $submission->id)
            ->with('success', 'Data Trantibum berhasil diperbarui.');
    }

    /**
     * Submit the Trantibum data for verification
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

        return redirect()->route('desa.trantibum.index')
            ->with('success', 'Data Trantibum berhasil dikirim untuk verifikasi Kecamatan.');
    }

    /**
     * Remove the specified Trantibum submission draft from storage
     */
    public function destroy($id)
    {
        $user = auth()->user();
        $submission = Submission::findOrFail($id);

        abort_unless($submission->desa_id === $user->desa_id, 403);
        abort_unless(in_array($submission->status, [Submission::STATUS_DRAFT, Submission::STATUS_RETURNED], true), 403, 'Data yang sudah disubmit tidak dapat dihapus.');

        foreach ($submission->buktiDukung as $bukti) {
            if ($bukti->file_path) {
                Storage::disk('public')->delete($bukti->file_path);
                Storage::disk('local')->delete($bukti->file_path);
            }
            $bukti->delete();
        }

        $oldValues = $submission->toArray();
        $submission->delete();

        AuditHelper::log('delete', 'submission', $id, $oldValues, null);

        return redirect()->route('desa.trantibum.index')
            ->with('success', 'Draft data Trantibum berhasil dihapus.');
    }
}

<?php

namespace App\Http\Controllers\Desa;

use App\Helpers\AuditHelper;
use App\Http\Controllers\Controller;
use App\Models\BltDesa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class BltController extends Controller
{
    public function index()
    {
        $blt = BltDesa::query()
            ->when(! auth()->user()->isSuperAdmin(), fn ($q) => $q->where('desa_id', auth()->user()->desa_id))
            ->latest()
            ->get();

        return view('desa.blt.index', compact('blt'));
    }

    public function create()
    {
        return view('desa.blt.create');
    }

    public function store(Request $request)
    {
        $desaId = auth()->user()?->desa_id;
        abort_unless($desaId !== null, 403, 'Akun ini belum terikat ke desa tertentu.');

        $validated = $request->validate([
            'tahun_anggaran' => 'required|integer',
            'jumlah_kpm' => 'required|integer|min:0',
            'kpm_terealisasi' => 'required|integer|min:0',
            'total_dana_tersalurkan' => 'required|numeric|min:0',
            'status_penyaluran' => 'required|string|max:100',
            'dokumen_ba' => 'nullable|file|mimes:pdf|max:5120',
            'daftar_kpm_file' => 'nullable|file|mimes:pdf,xlsx,xls,csv|max:5120',
            'foto_penyaluran' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
        ]);

        $data = $validated;
        $data['desa_id'] = $desaId;
        $data['status_laporan'] = 'Draft';

        if ($request->hasFile('dokumen_ba')) {
            $data['dokumen_ba'] = $request->file('dokumen_ba')->store('blt/ba', 'local');
        }

        if ($request->hasFile('daftar_kpm_file')) {
            $data['daftar_kpm_file'] = $request->file('daftar_kpm_file')->store('blt/data', 'local');
        }

        if ($request->hasFile('foto_penyaluran')) {
            $data['foto_penyaluran'] = $request->file('foto_penyaluran')->store('blt/foto', 'public');
        }

        $blt = BltDesa::create($data);

        AuditHelper::log('create', 'blt_desa', $blt->id, null, $blt->toArray());

        return redirect()->route('desa.blt.index')->with('success', 'Data BLT berhasil disimpan sebagai draft.');
    }

    public function edit($id)
    {
        $item = BltDesa::query()
            ->when(! auth()->user()->isSuperAdmin(), fn ($q) => $q->where('desa_id', auth()->user()->desa_id))
            ->findOrFail($id);

        if ($item->status_laporan !== 'Draft' && $item->status_laporan !== 'Dikembalikan') {
            return back()->with('error', 'Laporan yang sudah dikirim tidak dapat diedit.');
        }

        return view('desa.blt.edit', compact('item'));
    }

    public function update(Request $request, $id)
    {
        $item = BltDesa::query()
            ->when(! auth()->user()->isSuperAdmin(), fn ($q) => $q->where('desa_id', auth()->user()->desa_id))
            ->findOrFail($id);

        if ($item->status_laporan !== 'Draft' && $item->status_laporan !== 'Dikembalikan') {
            return back()->with('error', 'Laporan yang sudah dikirim tidak dapat diubah.');
        }

        $validated = $request->validate([
            'tahun_anggaran' => 'required|integer',
            'jumlah_kpm' => 'required|integer|min:0',
            'kpm_terealisasi' => 'required|integer|min:0',
            'total_dana_tersalurkan' => 'required|numeric|min:0',
            'status_penyaluran' => 'required|string|max:100',
            'dokumen_ba' => 'nullable|file|mimes:pdf|max:5120',
            'daftar_kpm_file' => 'nullable|file|mimes:pdf,xlsx,xls,csv|max:5120',
            'foto_penyaluran' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
        ]);

        $oldValues = $item->toArray();
        $data = $validated;

        if ($request->hasFile('dokumen_ba')) {
            if ($item->dokumen_ba) {
                Storage::disk('local')->delete($item->dokumen_ba);
                Storage::disk('public')->delete($item->dokumen_ba);
            }
            $data['dokumen_ba'] = $request->file('dokumen_ba')->store('blt/ba', 'local');
        }

        if ($request->hasFile('daftar_kpm_file')) {
            if ($item->daftar_kpm_file) {
                Storage::disk('local')->delete($item->daftar_kpm_file);
                Storage::disk('public')->delete($item->daftar_kpm_file);
            }
            $data['daftar_kpm_file'] = $request->file('daftar_kpm_file')->store('blt/data', 'local');
        }

        if ($request->hasFile('foto_penyaluran')) {
            if ($item->foto_penyaluran) {
                Storage::disk('public')->delete($item->foto_penyaluran);
            }
            $data['foto_penyaluran'] = $request->file('foto_penyaluran')->store('blt/foto', 'public');
        }

        $item->update($data);

        AuditHelper::log('update', 'blt_desa', $item->id, $oldValues, $item->fresh()->toArray());

        return back()->with('success', 'Data BLT berhasil diperbarui.');
    }

    public function show($id)
    {
        $item = BltDesa::query()
            ->when(! auth()->user()->isSuperAdmin(), fn ($q) => $q->where('desa_id', auth()->user()->desa_id))
            ->findOrFail($id);

        return view('desa.blt.show', compact('item'));
    }

    public function submit($id)
    {
        $item = BltDesa::query()
            ->when(! auth()->user()->isSuperAdmin(), fn ($q) => $q->where('desa_id', auth()->user()->desa_id))
            ->findOrFail($id);

        if ($item->status_laporan !== 'Draft' && $item->status_laporan !== 'Dikembalikan') {
            return back()->with('error', 'Laporan sudah dikirim atau dicatat.');
        }

        $oldValues = $item->toArray();
        $item->update(['status_laporan' => 'Dikirim']);

        AuditHelper::log('submit', 'blt_desa', $id, $oldValues, $item->fresh()->toArray());

        return back()->with('success', 'Laporan BLT berhasil dikirim ke Kecamatan.');
    }

    public function destroy($id)
    {
        $item = BltDesa::query()
            ->when(! auth()->user()->isSuperAdmin(), fn ($q) => $q->where('desa_id', auth()->user()->desa_id))
            ->findOrFail($id);

        if ($item->status_laporan !== 'Draft' && $item->status_laporan !== 'Dikembalikan') {
            return back()->with('error', 'Laporan yang sudah dikirim tidak dapat dihapus.');
        }

        // Delete files from both private local and legacy public disks
        if ($item->dokumen_ba) {
            Storage::disk('local')->delete($item->dokumen_ba);
            Storage::disk('public')->delete($item->dokumen_ba);
        }
        if ($item->foto_penyaluran) {
            Storage::disk('public')->delete($item->foto_penyaluran);
        }
        if ($item->daftar_kpm_file) {
            Storage::disk('local')->delete($item->daftar_kpm_file);
            Storage::disk('public')->delete($item->daftar_kpm_file);
        }

        $oldValues = $item->toArray();
        $item->delete();

        AuditHelper::log('delete', 'blt_desa', $id, $oldValues, null);

        return back()->with('success', 'Draft laporan BLT berhasil dihapus.');
    }
}

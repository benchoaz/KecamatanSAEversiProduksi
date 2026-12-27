<?php

namespace App\Http\Controllers\Desa;

use App\Http\Controllers\Controller;
use App\Models\BltDesa;
use App\Models\DokumenDesa;
use App\Models\LembagaDesa;
use App\Models\PersonilDesa;
use App\Models\TrantibumRelawan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class FileController extends Controller
{
    /**
     * Download SK Personil (Perangkat & BPD)
     */
    public function personil(Request $request, $id)
    {
        $personil = PersonilDesa::findOrFail($id);

        // Security Check: Ensure user belongs to the same desa (or is Super Admin)
        if (! auth()->user()->isSuperAdmin() && auth()->user()->desa_id !== $personil->desa_id) {
            abort(403, 'Unauthorized access to this file.');
        }

        $type = $request->query('type', 'sk'); // Default to sk
        $filePath = ($type === 'foto') ? $personil->foto : $personil->file_sk;

        if (! $filePath || ! Storage::disk('local')->exists($filePath)) {
            abort(404, 'File not found.');
        }

        return response()->file(storage_path('app/'.$filePath));
    }

    /**
     * Download SK Lembaga
     */
    public function lembaga($id)
    {
        $lembaga = LembagaDesa::findOrFail($id);

        if (! auth()->user()->isSuperAdmin() && auth()->user()->desa_id !== $lembaga->desa_id) {
            abort(403, 'Unauthorized access to this file.');
        }

        if (! $lembaga->file_sk || ! Storage::disk('local')->exists($lembaga->file_sk)) {
            abort(404, 'File not found.');
        }

        return response()->file(storage_path('app/'.$lembaga->file_sk));
    }

    /**
     * Download Dokumen Desa
     */
    public function dokumen($id)
    {
        $dokumen = DokumenDesa::findOrFail($id);

        if (! auth()->user()->isSuperAdmin() && auth()->user()->desa_id !== $dokumen->desa_id) {
            abort(403, 'Unauthorized access to this file.');
        }

        if (! $dokumen->file_path || ! Storage::disk('local')->exists($dokumen->file_path)) {
            abort(404, 'File not found.');
        }

        return response()->file(storage_path('app/'.$dokumen->file_path));
    }

    /**
     * Download BLT private documents (Berita Acara / Daftar KPM) with legacy public fallback.
     */
    public function blt($id, string $type)
    {
        if (! in_array($type, ['dokumen_ba', 'daftar_kpm_file'], true)) {
            abort(404);
        }

        $blt = BltDesa::findOrFail($id);

        if (! auth()->user()->isSuperAdmin() && auth()->user()->desa_id !== $blt->desa_id) {
            abort(403, 'Unauthorized access to this file.');
        }

        $filePath = $blt->$type;
        if (! $filePath) {
            abort(404, 'File not found.');
        }

        if (Storage::disk('local')->exists($filePath)) {
            return response()->file(storage_path('app/'.$filePath));
        }

        if (Storage::disk('public')->exists($filePath)) {
            return response()->file(storage_path('app/public/'.$filePath));
        }

        abort(404, 'File not found.');
    }

    /**
     * Download Trantibum Relawan SK file with legacy public fallback.
     */
    public function relawanSk($id)
    {
        $relawan = TrantibumRelawan::findOrFail($id);

        if (! auth()->user()->isSuperAdmin() && auth()->user()->desa_id !== $relawan->desa_id) {
            abort(403, 'Unauthorized access to this file.');
        }

        $filePath = $relawan->sk_file;
        if (! $filePath) {
            abort(404, 'File not found.');
        }

        if (Storage::disk('local')->exists($filePath)) {
            return response()->file(storage_path('app/'.$filePath));
        }

        if (Storage::disk('public')->exists($filePath)) {
            return response()->file(storage_path('app/public/'.$filePath));
        }

        abort(404, 'File not found.');
    }
}

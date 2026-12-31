<?php

namespace App\Http\Controllers\Desa;

use App\Helpers\AuditHelper;
use App\Http\Controllers\Controller;
use App\Models\DokumenDesa;
use App\Models\LembagaDesa;
use App\Models\PersonilDesa;
use App\Models\RiwayatJabatanPersonil;
use App\Traits\ImageOptimizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AdministrasiController extends Controller
{
    use ImageOptimizer;

    /**
     * Menu Utama Administrasi Desa
     */
    public function index()
    {
        $desaId = auth()->user()->desa_id;

        // Hitung Summary Status
        $counts = [
            'perangkat' => [
                'total' => PersonilDesa::where('desa_id', $desaId)->where('kategori', 'perangkat')->count(),
                'draft' => PersonilDesa::where('desa_id', $desaId)->where('kategori', 'perangkat')->where('status', 'draft')->count(),
                'revisi' => PersonilDesa::where('desa_id', $desaId)->where('kategori', 'perangkat')->where('status', 'dikembalikan')->count(),
            ],
            'bpd' => [
                'total' => PersonilDesa::where('desa_id', $desaId)->where('kategori', 'bpd')->count(),
                'draft' => PersonilDesa::where('desa_id', $desaId)->where('kategori', 'bpd')->where('status', 'draft')->count(),
            ],
            'lembaga' => [
                'total' => LembagaDesa::where('desa_id', $desaId)->count(),
                'draft' => LembagaDesa::where('desa_id', $desaId)->where('status', 'draft')->count(),
            ],
            'dokumen' => [
                'total' => DokumenDesa::where('desa_id', $desaId)->count(),
                'draft' => DokumenDesa::where('desa_id', $desaId)->where('status', 'draft')->count(),
            ],
        ];

        return view('desa.administrasi.index', compact('counts'));
    }

    // =========================================================================
    // MODUL: PERSONIL DESA (Perangkat & BPD)
    // =========================================================================

    public function personilIndex(Request $request)
    {
        $kategori = $request->query('kategori', 'perangkat'); // perangkat or bpd
        $desaId = auth()->user()->desa_id;

        $personils = PersonilDesa::where('desa_id', $desaId)
            ->where('kategori', $kategori)
            ->latest()
            ->paginate(10);

        return view('desa.administrasi.personil.index', compact('personils', 'kategori'));
    }

    public function personilCreate(Request $request)
    {
        $kategori = $request->query('kategori', 'perangkat');

        return view('desa.administrasi.personil.create', compact('kategori'));
    }

    public function personilStore(Request $request)
    {
        $desaId = auth()->user()?->desa_id;
        abort_unless($desaId !== null, 403, 'Akun ini belum terikat ke desa tertentu.');

        $request->validate([
            'nama' => 'required|string|max:255',
            'nik' => 'required|digits:16|unique:personil_desa,nik',
            'tempat_lahir' => 'required|string|max:255',
            'tanggal_lahir' => 'required|date',
            'jabatan' => 'required|string',
            'nama_dusun' => 'nullable|required_if:jabatan,Kepala Dusun|string|max:255',
            'masa_jabatan_mulai' => $request->kategori == 'perangkat' ? 'required|date' : 'nullable|date',
            'nomor_sk' => 'required|string',
            'tanggal_sk' => 'required|date',
            'file_sk' => 'required|file|mimes:pdf|max:2048',
            'foto' => 'nullable|image|mimes:jpg,jpeg,png|max:1024',
            'kategori' => 'required|in:perangkat,bpd',
            'siltap_pokok' => 'nullable|numeric|min:0',
            'rekening_bank' => 'nullable|string|max:50',
            'nama_bank' => 'nullable|string|max:100',
            'no_hp' => 'nullable|string|max:20',
        ], [
            'nama.required' => 'Nama lengkap wajib diisi.',
            'nik.required' => 'NIK wajib diisi.',
            'nik.digits' => 'NIK harus tepat 16 digit angka.',
            'nik.unique' => 'NIK ini sudah terdaftar di sistem. Silakan cek kembali.',
            'nik.numeric' => 'NIK hanya boleh berisi angka.',
            'tempat_lahir.required' => 'Tempat lahir wajib diisi.',
            'tanggal_lahir.required' => 'Tanggal lahir wajib diisi.',
            'jabatan.required' => 'Jabatan wajib dipilih.',
            'nama_dusun.required_if' => 'Nama Dusun wajib diisi untuk jabatan Kepala Dusun.',
            'masa_jabatan_mulai.required' => 'Tanggal mulai menjabat (TMT) wajib diisi.',
            'nomor_sk.required' => 'Nomor SK wajib diisi.',
            'tanggal_sk.required' => 'Tanggal SK wajib diisi.',
            'file_sk.required' => 'File Lampiran SK (PDF) wajib diunggah.',
            'file_sk.mimes' => 'Format file SK harus PDF.',
            'file_sk.max' => 'Ukuran file SK maksimal 2MB.',
            'foto.image' => 'File foto harus berupa gambar (JPG/PNG).',
            'foto.max' => 'Ukuran foto maksimal 1MB.',
            'kategori.required' => 'Kategori wajib dipilih.',
        ]);

        DB::transaction(function () use ($request) {
            $fotoPath = $request->hasFile('foto') ? $this->optimizeAndStore($request->file('foto'), 'foto_personil', 1200, 80, 'local') : null;

            $personil = new PersonilDesa;
            $personil->desa_id = auth()->user()->desa_id;
            $personil->kategori = $request->kategori;
            $personil->nama = $request->nama;
            $personil->nik = $request->nik;
            $personil->foto = $fotoPath;
            $personil->tempat_lahir = $request->tempat_lahir;
            $personil->tanggal_lahir = $request->tanggal_lahir;
            $personil->jabatan = $request->jabatan;
            $personil->nama_dusun = $request->nama_dusun;
            $personil->masa_jabatan_mulai = $request->masa_jabatan_mulai;
            $personil->nomor_sk = $request->nomor_sk;
            $personil->tanggal_sk = $request->tanggal_sk;
            $path = $request->file('file_sk')->store('sk_personil', 'local');
            $personil->file_sk = $path;
            $personil->siltap_pokok = $request->siltap_pokok ?? 0;
            $personil->nama_bank = $request->nama_bank;
            $personil->rekening_bank = $request->rekening_bank;
            $personil->no_hp = $request->no_hp;
            $personil->status = 'draft';
            $personil->save();

            AuditHelper::log('create', 'personil_desa', $personil->id, null, $personil->toArray());

            // Log Riwayat Awal
            RiwayatJabatanPersonil::create([
                'personil_desa_id' => $personil->id,
                'jabatan_baru' => $request->jabatan,
                'tmt_baru' => $request->masa_jabatan_mulai ?: $request->tanggal_sk,
                'sk_baru' => $request->nomor_sk,
                'keterangan' => 'Pengangkatan Awal / Input Data Baru',
                'created_by' => auth()->id(),
            ]);
        });

        return redirect()->route('desa.administrasi.personil.index', ['kategori' => $request->kategori])
            ->with('success', 'Data berhasil disimpan sebagai Draft.');
    }

    public function personilSubmit($id)
    {
        $personil = PersonilDesa::findOrFail($id);
        abort_unless((int) $personil->desa_id === (int) auth()->user()->desa_id, 403);
        abort_unless($personil->isEditable(), 403, 'Data tidak dapat dikirim (Status Read-only).');

        $oldValues = $personil->toArray();
        $personil->update([
            'status' => 'dikirim',
            'tanggal_pengajuan' => now(),
        ]);

        AuditHelper::log('submit', 'personil_desa', $id, $oldValues, $personil->fresh()->toArray());

        return back()->with('success', 'Data berhasil dikirim ke Kecamatan untuk verifikasi.');
    }

    public function personilRequestRevision(Request $request, $id)
    {
        $request->validate([
            'alasan_revisi' => 'required|string|max:500',
        ]);

        $personil = PersonilDesa::findOrFail($id);
        abort_unless($personil->desa_id == auth()->user()->desa_id, 403);

        // Hanya bisa diajukan jika sudah diterima/terverifikasi
        abort_unless($personil->status == 'diterima', 403, 'Hanya data terverifikasi yang dapat diajukan revisi.');

        $oldValues = $personil->toArray();
        $personil->update([
            'status' => 'permohonan_revisi',
            'alasan_revisi' => $request->alasan_revisi,
            'tanggal_permohonan_revisi' => now(),
        ]);

        AuditHelper::log('update', 'personil_desa', $id, $oldValues, $personil->fresh()->toArray());

        return back()->with('success', 'Permohonan buka kunci revisi telah dikirim ke Kecamatan.');
    }

    public function personilEdit($id)
    {
        $personil = PersonilDesa::findOrFail($id);
        $kategori = $personil->kategori;

        // Cek akses desa
        abort_unless($personil->desa_id == auth()->user()->desa_id, 403);

        return view('desa.administrasi.personil.edit', compact('personil', 'kategori'));
    }

    public function personilUpdate(Request $request, $id)
    {
        $personil = PersonilDesa::findOrFail($id);
        abort_unless((int) $personil->desa_id === (int) auth()->user()->desa_id, 403);
        abort_unless($personil->isEditable(), 403, 'Data terkunci dan tidak dapat diedit.');

        $request->validate([
            'nama' => 'required|string|max:255',
            'nik' => 'required|digits:16|unique:personil_desa,nik,'.$id,
            'tempat_lahir' => 'required|string|max:255',
            'tanggal_lahir' => 'required|date',
            'jabatan' => 'required|string',
            'nama_dusun' => 'nullable|required_if:jabatan,Kepala Dusun|string|max:255',
            'masa_jabatan_mulai' => $personil->kategori == 'perangkat' ? 'required|date' : 'nullable|date',
            'nomor_sk' => 'required|string',
            'tanggal_sk' => 'required|date',
            'file_sk' => 'nullable|file|mimes:pdf|max:2048', // Nullable on update
            'foto' => 'nullable|image|mimes:jpg,jpeg,png|max:1024',
            'siltap_pokok' => 'nullable|numeric|min:0',
            'tunjangan_jabatan' => 'nullable|numeric|min:0',
            'rekening_bank' => 'nullable|string|max:50',
            'nama_bank' => 'nullable|string|max:100',
            'no_hp' => 'nullable|string|max:20',
        ], [
            'nama.required' => 'Nama lengkap wajib diisi.',
            'nik.required' => 'NIK wajib diisi.',
            'nik.digits' => 'NIK harus tepat 16 digit angka.',
            'nik.unique' => 'NIK ini sudah terdaftar di sistem. Silakan cek kembali.',
            'tempat_lahir.required' => 'Tempat lahir wajib diisi.',
            'tanggal_lahir.required' => 'Tanggal lahir wajib diisi.',
            'jabatan.required' => 'Jabatan wajib dipilih.',
            'nomor_sk.required' => 'Nomor SK wajib diisi.',
            'tanggal_sk.required' => 'Tanggal SK wajib diisi.',
            'file_sk.mimes' => 'Format file SK harus PDF.',
            'file_sk.max' => 'Ukuran file SK maksimal 2MB.',
            'foto.image' => 'File foto harus berupa gambar.',
            'foto.max' => 'Ukuran foto maksimal 1MB.',
        ]);

        DB::transaction(function () use ($request, $personil) {
            $oldValues = $personil->toArray();

            // Record History if specific fields change (Jabatan/SK)
            if ($personil->jabatan != $request->jabatan || $personil->nomor_sk != $request->nomor_sk) {
                RiwayatJabatanPersonil::create([
                    'personil_desa_id' => $personil->id,
                    'jabatan_lama' => $personil->jabatan,
                    'jabatan_baru' => $request->jabatan,
                    'tmt_lama' => $personil->masa_jabatan_mulai,
                    'tmt_baru' => $request->masa_jabatan_mulai,
                    'sk_lama' => $personil->nomor_sk,
                    'sk_baru' => $request->nomor_sk,
                    'keterangan' => 'Perubahan Data / Edit',
                    'created_by' => auth()->id(),
                ]);
            }

            // Sync all fields
            $personil->nama = $request->nama;
            $personil->nik = $request->nik;
            $personil->tempat_lahir = $request->tempat_lahir;
            $personil->tanggal_lahir = $request->tanggal_lahir;
            $personil->jabatan = $request->jabatan;
            $personil->nama_dusun = $request->nama_dusun;
            $personil->masa_jabatan_mulai = $request->masa_jabatan_mulai;
            $personil->nomor_sk = $request->nomor_sk;
            $personil->tanggal_sk = $request->tanggal_sk;
            $personil->siltap_pokok = $request->siltap_pokok ?? 0;
            $personil->nama_bank = $request->nama_bank;
            $personil->rekening_bank = $request->rekening_bank;
            $personil->no_hp = $request->no_hp;

            if ($request->hasFile('file_sk')) {
                if ($personil->file_sk && Storage::disk('local')->exists($personil->file_sk)) {
                    Storage::disk('local')->delete($personil->file_sk);
                }
                $personil->file_sk = $request->file('file_sk')->store('sk_personil', 'local');
            }

            if ($request->hasFile('foto')) {
                // Delete old photo if exists
                if ($personil->foto && Storage::disk('local')->exists($personil->foto)) {
                    Storage::disk('local')->delete($personil->foto);
                }
                $personil->foto = $this->optimizeAndStore($request->file('foto'), 'foto_personil', 1200, 80, 'local');
            }

            $personil->save();

            AuditHelper::log('update', 'personil_desa', $personil->id, $oldValues, $personil->fresh()->toArray());
        });

        return redirect()->route('desa.administrasi.personil.index', ['kategori' => $personil->kategori])
            ->with('success', 'Perubahan berhasil disimpan.');
    }

    public function personilDestroy($id)
    {
        $personil = PersonilDesa::findOrFail($id);
        abort_unless((int) $personil->desa_id === (int) auth()->user()->desa_id, 403);
        abort_unless($personil->isEditable(), 403, 'Data tidak dapat dihapus.');

        DB::transaction(function () use ($personil) {
            // Hapus file SK jika ada
            if ($personil->file_sk && Storage::disk('local')->exists($personil->file_sk)) {
                Storage::disk('local')->delete($personil->file_sk);
            }

            // Hapus riwayat (Cascade di DB sebenarnya sudah handle, tapi explicit lebih aman)
            RiwayatJabatanPersonil::where('personil_desa_id', $personil->id)->delete();

            $oldValues = $personil->toArray();
            $personil->delete();

            AuditHelper::log('delete', 'personil_desa', $personil->id, $oldValues, null);
        });

        return redirect()->route('desa.administrasi.personil.index', ['kategori' => $personil->kategori])
            ->with('success', 'Data berhasil dihapus.');
    }

    // =========================================================================
    // MODUL: LEMBAGA DESA
    // =========================================================================

    // =========================================================================
    // MODUL: LEMBAGA DESA
    // =========================================================================

    public function lembagaIndex(Request $request)
    {
        $desaId = auth()->user()->desa_id;
        $lembagas = LembagaDesa::where('desa_id', $desaId)
            ->latest()
            ->paginate(10);

        return view('desa.administrasi.lembaga.index', compact('lembagas'));
    }

    public function lembagaCreate()
    {
        return view('desa.administrasi.lembaga.create');
    }

    public function lembagaStore(Request $request)
    {
        $desaId = auth()->user()?->desa_id;
        abort_unless($desaId !== null, 403, 'Akun ini belum terikat ke desa tertentu.');

        $validated = $request->validate([
            'nama_lembaga' => 'required|string|max:255',
            'tipe_lembaga' => 'nullable|string|max:100',
            'ketua' => 'required|string|max:255',
            'sk_pendirian' => 'required|string',
            'tahun_pembentukan' => 'nullable|digits:4',
            'file_sk' => 'required|file|mimes:pdf|max:2048',
        ], [
            'nama_lembaga.required' => 'Nama Lembaga wajib diisi.',
            'ketua.required' => 'Nama Ketua wajib diisi.',
            'sk_pendirian.required' => 'Nomor SK Pendirian wajib diisi.',
            'file_sk.required' => 'File SK (PDF) wajib diunggah.',
            'file_sk.mimes' => 'Format file SK harus PDF.',
            'file_sk.max' => 'Ukuran file SK maksimal 2MB.',
        ]);

        DB::transaction(function () use ($request, $validated, $desaId) {
            $path = $request->file('file_sk')->store('sk_lembaga', 'local');

            $lembaga = new LembagaDesa([
                'nama_lembaga' => $validated['nama_lembaga'],
                'tipe_lembaga' => ($validated['tipe_lembaga'] ?? null) ?: 'Kemasyarakatan',
                'ketua' => $validated['ketua'],
                'nomor_sk' => $validated['sk_pendirian'],
                'tahun_pembentukan' => $validated['tahun_pembentukan'] ?? null,
            ]);
            $lembaga->desa_id = $desaId;
            $lembaga->file_sk = $path;
            $lembaga->status = 'draft';
            $lembaga->save();

            AuditHelper::log('create', 'lembaga_desa', $lembaga->id, null, $lembaga->toArray());
        });

        return redirect()->route('desa.administrasi.lembaga.index')
            ->with('success', 'Data Lembaga berhasil disimpan sebagai Draft.');
    }

    public function lembagaEdit($id)
    {
        $lembaga = LembagaDesa::findOrFail($id);
        abort_unless($lembaga->desa_id == auth()->user()->desa_id, 403);

        return view('desa.administrasi.lembaga.edit', compact('lembaga'));
    }

    public function lembagaUpdate(Request $request, $id)
    {
        $lembaga = LembagaDesa::findOrFail($id);
        abort_unless((int) $lembaga->desa_id === (int) auth()->user()->desa_id, 403);
        abort_unless($lembaga->isEditable(), 403, 'Data terkunci dan tidak dapat diedit.');

        $request->validate([
            'nama_lembaga' => 'required|string|max:255',
            'ketua' => 'required|string|max:255',
            'sk_pendirian' => 'required|string',
            'file_sk' => 'nullable|file|mimes:pdf|max:2048',
        ], [
            'nama_lembaga.required' => 'Nama Lembaga wajib diisi.',
            'ketua.required' => 'Nama Ketua wajib diisi.',
            'sk_pendirian.required' => 'Nomor SK Pendirian wajib diisi.',
            'file_sk.mimes' => 'Format file SK harus PDF.',
            'file_sk.max' => 'Ukuran file SK maksimal 2MB.',
        ]);

        DB::transaction(function () use ($request, $lembaga) {
            $data = [
                'nama_lembaga' => $request->input('nama_lembaga'),
                'ketua' => $request->input('ketua'),
                'nomor_sk' => $request->input('sk_pendirian'),
            ];

            if ($request->hasFile('file_sk')) {
                $data['file_sk'] = $request->file('file_sk')->store('sk_lembaga', 'local');
            }

            $oldValues = $lembaga->toArray();
            $lembaga->update($data);

            AuditHelper::log('update', 'lembaga_desa', $lembaga->id, $oldValues, $lembaga->fresh()->toArray());
        });

        return redirect()->route('desa.administrasi.lembaga.index')
            ->with('success', 'Perubahan data Lembaga berhasil disimpan.');
    }

    public function lembagaDestroy($id)
    {
        $lembaga = LembagaDesa::findOrFail($id);
        abort_unless((int) $lembaga->desa_id === (int) auth()->user()->desa_id, 403);
        abort_unless($lembaga->isEditable(), 403, 'Data tidak dapat dihapus.');

        DB::transaction(function () use ($lembaga) {
            if ($lembaga->file_sk && Storage::disk('local')->exists($lembaga->file_sk)) {
                Storage::disk('local')->delete($lembaga->file_sk);
            }
            $oldValues = $lembaga->toArray();
            $lembaga->delete();

            AuditHelper::log('delete', 'lembaga_desa', $lembaga->id, $oldValues, null);
        });

        return redirect()->route('desa.administrasi.lembaga.index')
            ->with('success', 'Data Lembaga berhasil dihapus.');
    }

    public function lembagaSubmit($id)
    {
        $lembaga = LembagaDesa::findOrFail($id);
        abort_unless((int) $lembaga->desa_id === (int) auth()->user()->desa_id, 403);
        abort_unless($lembaga->isEditable(), 403, 'Data tidak dapat dikirim (Status Read-only).');

        $oldValues = $lembaga->toArray();
        $lembaga->update([
            'status' => 'dikirim',
            'tanggal_pengajuan' => now(),
        ]);

        AuditHelper::log('submit', 'lembaga_desa', $id, $oldValues, $lembaga->fresh()->toArray());

        return back()->with('success', 'Data Lembaga berhasil dikirim ke Kecamatan.');
    }

    // =========================================================================
    // MODUL: DOKUMEN DESA (Perdes, LPPD, LKPJ, etc)
    // =========================================================================

    public function dokumenIndex(Request $request)
    {
        $desaId = auth()->user()->desa_id;
        $tipe = $request->query('tipe'); // optional filter: Perdes, Laporan, etc

        $query = DokumenDesa::where('desa_id', $desaId);

        if ($tipe == 'perdes') {
            $query->whereIn('tipe_dokumen', ['Perdes', 'Perkades', 'SK_Desa']);
        } elseif ($tipe == 'laporan') {
            $query->whereIn('tipe_dokumen', ['LKPJ', 'LPPD', 'APBDes', 'LKPPD', 'LPJ_APBDes', 'IPPD', 'BUMDes', 'Rekap_Penduduk', 'LPPD_AMJ']);
        }

        $dokumens = $query->latest()->paginate(10);

        return view('desa.administrasi.dokumen.index', compact('dokumens', 'tipe'));
    }

    public function dokumenCreate(Request $request)
    {
        $tipe = $request->query('tipe', 'Perdes');

        return view('desa.administrasi.dokumen.create', compact('tipe'));
    }

    public function dokumenStore(Request $request)
    {
        $desaId = auth()->user()?->desa_id;
        abort_unless($desaId !== null, 403, 'Akun ini belum terikat ke desa tertentu.');

        $validated = $request->validate([
            'tipe_dokumen' => 'required|string',
            'nomor_dokumen' => 'required|string',
            'perihal' => 'required|string',
            'tahun' => 'required|digits:4',
            'file_dokumen' => 'required|file|mimes:pdf|max:5120',
        ]);

        DB::transaction(function () use ($request, $validated, $desaId) {
            $path = $request->file('file_dokumen')->store('dokumen_desa', 'local');

            $dokumen = new DokumenDesa([
                'tipe_dokumen' => $validated['tipe_dokumen'],
                'nomor_dokumen' => $validated['nomor_dokumen'],
                'perihal' => $validated['perihal'],
                'tahun' => $validated['tahun'],
            ]);
            $dokumen->desa_id = $desaId;
            $dokumen->file_path = $path;
            $dokumen->status = 'draft';
            $dokumen->save();

            AuditHelper::log('create', 'dokumen_desa', $dokumen->id, null, $dokumen->toArray());
        });

        $redirectTipe = in_array($request->tipe_dokumen, ['Perdes', 'Perkades', 'SK_Desa']) ? 'perdes' : 'laporan';

        return redirect()->route('desa.administrasi.dokumen.index', ['tipe' => $redirectTipe])
            ->with('success', 'Dokumen berhasil disimpan sebagai Draft.');
    }

    public function dokumenEdit($id)
    {
        $dokumen = DokumenDesa::findOrFail($id);
        abort_unless($dokumen->desa_id == auth()->user()->desa_id, 403);

        return view('desa.administrasi.dokumen.edit', compact('dokumen'));
    }

    public function dokumenUpdate(Request $request, $id)
    {
        $dokumen = DokumenDesa::findOrFail($id);
        abort_unless((int) $dokumen->desa_id === (int) auth()->user()->desa_id, 403);
        abort_unless($dokumen->isEditable(), 403, 'Data terkunci dan tidak dapat diedit.');

        $request->validate([
            'tipe_dokumen' => 'required|string',
            'nomor_dokumen' => 'required|string',
            'perihal' => 'required|string',
            'tahun' => 'required|digits:4',
            'file_dokumen' => 'nullable|file|mimes:pdf|max:5120',
        ]);

        DB::transaction(function () use ($request, $dokumen) {
            $data = $request->only(['tipe_dokumen', 'nomor_dokumen', 'perihal', 'tahun']);

            if ($request->hasFile('file_dokumen')) {
                $data['file_path'] = $request->file('file_dokumen')->store('dokumen_desa', 'local');
            }

            $oldValues = $dokumen->toArray();
            $dokumen->update($data);

            AuditHelper::log('update', 'dokumen_desa', $dokumen->id, $oldValues, $dokumen->fresh()->toArray());
        });

        $redirectTipe = in_array($dokumen->tipe_dokumen, ['Perdes', 'Perkades']) ? 'perdes' : 'laporan';

        return redirect()->route('desa.administrasi.dokumen.index', ['tipe' => $redirectTipe])
            ->with('success', 'Perubahan dokumen berhasil disimpan.');
    }

    public function dokumenDestroy($id)
    {
        $dokumen = DokumenDesa::findOrFail($id);
        abort_unless((int) $dokumen->desa_id === (int) auth()->user()->desa_id, 403);
        abort_unless($dokumen->isEditable(), 403, 'Data tidak dapat dihapus.');

        DB::transaction(function () use ($dokumen) {
            if ($dokumen->file_path && Storage::disk('local')->exists($dokumen->file_path)) {
                Storage::disk('local')->delete($dokumen->file_path);
            }
            $oldValues = $dokumen->toArray();
            $dokumen->delete();

            AuditHelper::log('delete', 'dokumen_desa', $dokumen->id, $oldValues, null);
        });

        return back()->with('success', 'Dokumen berhasil dihapus.');
    }

    public function dokumenSubmit($id)
    {
        $dokumen = DokumenDesa::findOrFail($id);
        abort_unless((int) $dokumen->desa_id === (int) auth()->user()->desa_id, 403);
        abort_unless($dokumen->isEditable(), 403, 'Data tidak dapat dikirim.');

        $oldValues = $dokumen->toArray();
        $dokumen->update([
            'status' => 'dikirim',
            'tanggal_pengajuan' => now(),
        ]);

        AuditHelper::log('submit', 'dokumen_desa', $id, $oldValues, $dokumen->fresh()->toArray());

        return back()->with('success', 'Dokumen berhasil dikirim ke Kecamatan.');
    }
}

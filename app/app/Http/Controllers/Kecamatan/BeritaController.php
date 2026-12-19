<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Berita;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BeritaController extends Controller
{
    use \App\Traits\ImageOptimizer;

    /**
     * List semua berita untuk dashboard internal.
     */
    public function index(Request $request)
    {
        $activeTab = $request->get('tab', 'news');
        $sourceFilter = $request->get('source', 'all');

        $query = Berita::with(['author', 'desa'])->latest();

        if ($activeTab === 'news') {
            if ($sourceFilter === 'kecamatan') {
                $query->whereNull('desa_id');
            } elseif ($sourceFilter === 'desa') {
                $query->whereNotNull('desa_id');
            }
        }

        $berita = $query->paginate(10);
        $berita->appends(['tab' => $activeTab, 'source' => $sourceFilter]);

        $banners = [];
        if ($activeTab === 'banners') {
            $banners = \App\Models\NewsBanner::with('creator')->latest()->get();
        }

        return view('kecamatan.berita.index', compact('berita', 'banners', 'activeTab', 'sourceFilter'));
    }

    public function create()
    {
        $this->authorize('create', Berita::class);

        return view('kecamatan.berita.create');
    }

    /**
     * Simpan berita baru.
     */
    public function store(Request $request)
    {
        $this->authorize('create', Berita::class);
        $validated = $request->validate([
            'judul' => 'required|string|max:255',
            'ringkasan' => 'nullable|string|max:500',
            'konten' => 'required|string',
            'kategori' => 'required|string',
            'thumbnail' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'status' => 'required|in:draft,published',
            'published_at' => 'nullable|date',
        ]);

        if ($request->hasFile('thumbnail')) {
            $path = $this->optimizeAndStore($request->file('thumbnail'), 'berita/thumbnails');
            $validated['thumbnail'] = $path;
        }

        $validated['author_id'] = auth()->id();
        $validated['slug'] = Str::slug($validated['judul']).'-'.Str::random(5);

        if ($validated['status'] === 'published' && ! $validated['published_at']) {
            $validated['published_at'] = now();
        }

        $berita = Berita::create($validated);

        $this->logAudit('create', $berita);

        return redirect()->route('kecamatan.berita.index')->with('success', 'Berita berhasil dibuat.');
    }

    /**
     * Form edit berita.
     */
    public function edit($id)
    {
        $berita = Berita::findOrFail($id);
        $this->authorize('update', $berita);

        return view('kecamatan.berita.edit', compact('berita'));
    }

    /**
     * Update berita.
     */
    public function update(Request $request, $id)
    {
        $berita = Berita::findOrFail($id);
        $this->authorize('update', $berita);

        $validated = $request->validate([
            'judul' => 'required|string|max:255',
            'ringkasan' => 'nullable|string|max:500',
            'konten' => 'required|string',
            'kategori' => 'required|string',
            'thumbnail' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'status' => 'required|in:draft,published',
            'published_at' => 'nullable|date',
        ]);

        if ($request->hasFile('thumbnail')) {
            // Hapus thumbnail lama jika ada
            if ($berita->thumbnail) {
                Storage::disk('public')->delete($berita->thumbnail);
            }
            $path = $this->optimizeAndStore($request->file('thumbnail'), 'berita/thumbnails');
            $validated['thumbnail'] = $path;
        }

        if ($validated['status'] === 'published' && ! $berita->published_at && ! $validated['published_at']) {
            $validated['published_at'] = now();
        }

        $oldValues = $berita->getOriginal();
        $berita->update($validated);

        $this->logAudit('update', $berita, $oldValues);

        return redirect()->route('kecamatan.berita.index')->with('success', 'Berita berhasil diperbarui.');
    }

    /**
     * Soft delete berita (Arsip).
     */
    public function destroy($id)
    {
        $berita = Berita::findOrFail($id);
        $this->authorize('delete', $berita);
        $berita->delete();

        $this->logAudit('archive', $berita);

        return redirect()->route('kecamatan.berita.index')->with('success', 'Berita berhasil diarsipkan.');
    }

    /**
     * Permanent delete berita (Hapus Selamanya).
     * HANYA Super Admin.
     */
    public function forceDestroy($id)
    {
        $berita = Berita::withTrashed()->findOrFail($id);
        $this->authorize('forceDelete', $berita);

        // Hapus file thumbnail jika ada
        if ($berita->thumbnail) {
            Storage::disk('public')->delete($berita->thumbnail);
        }

        $this->logAudit('permanent_delete', $berita);

        $berita->forceDelete();

        return redirect()->route('kecamatan.berita.index')->with('success', 'Berita berhasil dihapus secara permanen.');
    }

    /**
     * Toggle status publish/draft.
     */
    public function toggleStatus($id)
    {
        $berita = Berita::findOrFail($id);
        $this->authorize('update', $berita);
        $newStatus = $berita->status === 'published' ? 'draft' : 'published';

        $updateData = ['status' => $newStatus];
        if ($newStatus === 'published' && ! $berita->published_at) {
            $updateData['published_at'] = now();
        }

        $oldValues = $berita->getOriginal();
        $berita->update($updateData);

        $this->logAudit('toggle_status', $berita, $oldValues);

        return back()->with('success', "Status berita berhasil diubah menjadi $newStatus.");
    }

    /**
     * Sinkronisasi manual berita dari portal Tatadesa 17 desa.
     */
    public function syncDesaNews()
    {
        set_time_limit(180);

        try {
            \Illuminate\Support\Facades\Artisan::call('scrape:desa-news');

            return redirect()->route('kecamatan.berita.index')
                ->with('success', 'Sinkronisasi berita dari 17 desa berhasil dijalankan.');
        } catch (\Throwable $e) {
            return redirect()->route('kecamatan.berita.index')
                ->with('error', 'Gagal menarik berita desa: '.$e->getMessage());
        }
    }

    /**
     * Helper untuk pencatatan Audit Log.
     * Dibungkus try-catch agar tidak memicu Error 500 jika tabel log bermasalah.
     */
    private function logAudit($action, $model, $oldValues = null)
    {
        try {
            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => $action,
                'model_type' => get_class($model),
                'model_id' => $model->id,
                'details' => "Aksi $action pada modul Berita: ".$model->judul,
                'old_values' => $oldValues,
                'new_values' => $model->getAttributes(),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'domain' => 'kecamatan',
            ]);
        } catch (\Exception $e) {
            \Log::error('Gagal mencatat Audit Log: '.$e->getMessage());
        }
    }
}

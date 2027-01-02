<?php

namespace App\Http\Controllers\Kecamatan;

use App\Actions\SocialMedia\CreateWeeklyNewsRoundupAction;
use App\Http\Controllers\Controller;
use App\Models\Berita;
use App\Services\Media\NewsPromptStudioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controller tipis untuk fitur editorial lanjutan Berita:
 * Kompilasi Mingguan (3 Kabar Utama) & Prompt Studio Mode Berita (berlabel "Ilustrasi").
 */
class BeritaEditorialToolsController extends Controller
{
    public function createWeeklyRoundup(Request $request, CreateWeeklyNewsRoundupAction $action)
    {
        $this->authorize('create', Berita::class);

        $draft = $action->execute($request->user()?->id);
        if (! $draft) {
            return redirect()->route('kecamatan.berita.index')
                ->with('error', 'Minimal diperlukan 2 berita berstatus Published untuk membuat Rekap Mingguan.');
        }

        return redirect()->route('kecamatan.berita.edit', $draft->id)
            ->with('success', "Draf \"{$draft->judul}\" berhasil dibuat! Silakan tinjau lalu klik Studio Video 9:16 untuk render Mode A.");
    }

    public function generateEditorialPrompt(Request $request, NewsPromptStudioService $service): JsonResponse
    {
        abort_unless(
            $request->user()?->can('create', Berita::class)
            || $request->user()?->can('update', new Berita),
            403
        );

        $validated = $request->validate([
            'judul' => 'required|string|max:255',
            'ringkasan' => 'nullable|string|max:500',
            'kategori' => 'nullable|string|max:100',
            'lokasi' => 'nullable|string|max:200',
            'engine' => 'nullable|in:nano_banana,chatgpt_image,flux,generic',
            'aspect_ratio' => 'nullable|in:9:16,4:5,1:1,16:9',
        ]);

        return response()->json([
            'success' => true,
            'data' => $service->generate($validated),
        ]);
    }
}

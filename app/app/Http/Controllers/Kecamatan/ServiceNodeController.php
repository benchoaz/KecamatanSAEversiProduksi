<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\AiTrustedNumber;
use App\Models\MasterLayanan;
use App\Models\ServiceNode;
use App\Models\ServiceRequirement;
use App\Services\ServiceTreeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ServiceNodeController extends Controller
{
    public function __construct(private ServiceTreeService $treeService) {}

    /**
     * Halaman Node Manager untuk satu master_layanan
     */
    public function index(int $id)
    {
        $layanan = MasterLayanan::findOrFail($id);

        $nodes = ServiceNode::where('master_layanan_id', $id)
            ->whereNull('parent_id')
            ->with(['allChildren' => function ($q) {
                $q->withCount('requirements')->orderBy('urutan');
            }])
            ->withCount('requirements')
            ->orderBy('urutan')
            ->get();

        return view('kecamatan.pelayanan.layanan.nodes', compact('layanan', 'nodes'));
    }

    /**
     * Simpan node baru
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'master_layanan_id' => 'required|exists:master_layanan,id',
            'parent_id' => 'nullable|exists:service_nodes,id',
            'depth' => 'required|integer|min:0',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'ikon' => 'nullable|string|max:100',
            'urutan' => 'required|integer|min:0',
            'is_leaf' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'show_identity_form' => 'nullable|boolean',
            'requirement_text' => 'nullable|string',
            'requirements' => 'nullable|array',
            'requirements.*' => 'required|string|max:255',
            'handler_scope' => 'nullable|string|in:'.implode(',', AiTrustedNumber::ALL_SCOPES),
            'requires_camat_sign' => 'nullable|in:inherit,1,0',
        ]);

        $masterLayananId = $request->input('master_layanan_id');

        $validated['is_leaf'] = $request->boolean('is_leaf');
        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['show_identity_form'] = $request->boolean('show_identity_form', true);
        $validated['parent_id'] = ($validated['parent_id'] ?? null) ?: null;
        $validated['handler_scope'] = ! empty($validated['handler_scope']) ? $validated['handler_scope'] : null;
        $reqSign = $request->input('requires_camat_sign', 'inherit');
        $validated['requires_camat_sign'] = $reqSign === '1' ? true : ($reqSign === '0' ? false : null);

        $node = ServiceNode::create($validated);

        // Sync requirements if leaf
        if ($validated['is_leaf'] && $request->has('requirements')) {
            foreach ($request->input('requirements') as $idx => $label) {
                ServiceRequirement::create([
                    'node_id' => $node->id,
                    'type' => 'file_upload',
                    'label' => $label,
                    'is_required' => true,
                    'urutan' => $idx,
                ]);
            }
        }

        // Aktifkan flag has_nodes pada master_layanan
        MasterLayanan::where('id', $masterLayananId)
            ->update(['has_nodes' => true]);

        $this->treeService->clearCache((int) $masterLayananId);

        return redirect()
            ->route('kecamatan.pelayanan.layanan.nodes.index', $masterLayananId)
            ->with('success', 'Node berhasil ditambahkan!');
    }

    /**
     * Update node
     */
    public function update(Request $request, ServiceNode $node): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'ikon' => 'nullable|string|max:100',
            'urutan' => 'required|integer|min:0',
            'is_leaf' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'show_identity_form' => 'nullable|boolean',
            'requirement_text' => 'nullable|string',
            'requirements' => 'nullable|array',
            'requirements.*' => 'required|string|max:255',
            'handler_scope' => 'nullable|string|in:'.implode(',', AiTrustedNumber::ALL_SCOPES),
            'requires_camat_sign' => 'nullable|in:inherit,1,0',
        ]);

        $validated['is_leaf'] = $request->boolean('is_leaf');
        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['show_identity_form'] = $request->boolean('show_identity_form', true);
        $validated['handler_scope'] = ! empty($validated['handler_scope']) ? $validated['handler_scope'] : null;
        $reqSign = $request->input('requires_camat_sign', 'inherit');
        $validated['requires_camat_sign'] = $reqSign === '1' ? true : ($reqSign === '0' ? false : null);

        $node->update($validated);

        // Sync requirements - simple approach: delete and recreate if leaf
        if ($validated['is_leaf'] && $request->has('requirements')) {
            $node->requirements()->delete();
            foreach ($request->input('requirements') as $idx => $label) {
                ServiceRequirement::create([
                    'node_id' => $node->id,
                    'type' => 'file_upload',
                    'label' => $label,
                    'is_required' => true,
                    'urutan' => $idx,
                ]);
            }
        }

        $this->treeService->clearCache($node->master_layanan_id);

        return back()->with('success', 'Node berhasil diperbarui!');
    }

    /**
     * Hapus node (cascade ke children & requirements)
     */
    public function destroy(ServiceNode $node): RedirectResponse
    {
        $layananId = $node->master_layanan_id;
        $node->delete();

        // Matikan flag jika sudah tidak ada node lagi
        $remaining = ServiceNode::where('master_layanan_id', $layananId)->count();
        if ($remaining === 0) {
            MasterLayanan::where('id', $layananId)->update(['has_nodes' => false]);
        }

        $this->treeService->clearCache($layananId);

        return back()->with('success', 'Node berhasil dihapus.');
    }

    /**
     * Simpan requirement baru (via AJAX)
     */
    public function storeRequirement(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'node_id' => 'required|exists:service_nodes,id',
            'type' => 'required|in:file_upload,text_info,checkbox',
            'label' => 'required|string|max:255',
            'description' => 'nullable|string',
            'is_required' => 'nullable|boolean',
            'accepted_types' => 'nullable|string|max:100',
            'max_size_mb' => 'nullable|integer|min:1|max:20',
            'urutan' => 'nullable|integer|min:0',
        ]);

        $validated['is_required'] = $request->boolean('is_required', true);
        $validated['max_size_mb'] = $validated['max_size_mb'] ?? 5;
        $validated['urutan'] = $validated['urutan'] ?? 0;

        ServiceRequirement::create($validated);

        return response()->json(['success' => true]);
    }

    /**
     * API: Ambil requirements untuk satu node (via AJAX)
     */
    public function getRequirements(int $nodeId): JsonResponse
    {
        $requirements = ServiceRequirement::where('node_id', $nodeId)
            ->orderBy('urutan')
            ->get();

        return response()->json(['requirements' => $requirements]);
    }

    /**
     * API: Hapus requirement (via AJAX)
     */
    public function destroyRequirement(int $id): JsonResponse
    {
        ServiceRequirement::findOrFail($id)->delete();

        return response()->json(['success' => true]);
    }

    /**
     * API: Ambil child nodes (untuk step navigator warga)
     */
    public function getChildren(int $nodeId): JsonResponse
    {
        $children = ServiceNode::where('parent_id', $nodeId)
            ->where('is_active', true)
            ->orderBy('urutan')
            ->get(['id', 'name', 'description', 'ikon', 'is_leaf', 'show_identity_form', 'requirement_text']);

        $node = ServiceNode::select('id', 'name', 'is_leaf', 'show_identity_form', 'requirement_text', 'parent_id')->find($nodeId);

        return response()->json([
            'node' => $node,
            'children' => $children,
        ]);
    }
}

<?php

namespace App\Services;

use App\Models\ServiceNode;
use App\Models\ServiceRequirement;
use App\Support\ModelCache;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class ServiceTreeService
{
    /**
     * Ambil pohon lengkap untuk satu master_layanan
     */
    public function getTree(int $layananId): Collection
    {
        $cacheKey = "service_tree_{$layananId}";
        $cached = Cache::get($cacheKey);

        if (
            is_array($cached)
            && ($cached['__service_tree_cache'] ?? null) === 1
            && is_array($cached['nodes'] ?? null)
        ) {
            return $this->hydrateTree($cached['nodes']);
        }

        if ($cached !== null) {
            // Self-heal legacy serialized Eloquent objects (e.g., __PHP_Incomplete_Class).
            Cache::forget($cacheKey);
        }

        $nodes = ServiceNode::where('master_layanan_id', $layananId)
            ->whereNull('parent_id')
            ->with('allChildren.requirements')
            ->active()
            ->orderBy('urutan')
            ->get();

        Cache::put($cacheKey, [
            '__service_tree_cache' => 1,
            'nodes' => $this->serializeTree($nodes),
        ], 300);

        return $nodes;
    }

    /**
     * Serialize tree nodes and loaded relations into pure scalar/array data.
     *
     * @return array<int, array<string, mixed>>
     */
    public function serializeTree(Collection $nodes): array
    {
        $rows = [];
        foreach ($nodes as $node) {
            if ($node instanceof ServiceNode) {
                $rows[] = $this->serializeNode($node);
            }
        }

        return $rows;
    }

    /**
     * Hydrate serialized tree rows back into ServiceNode Eloquent models and relations.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return EloquentCollection<int, ServiceNode>
     */
    public function hydrateTree(array $rows): EloquentCollection
    {
        $models = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $models[] = $this->hydrateNode($row);
            }
        }

        return (new ServiceNode)->newCollection($models);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeNode(ServiceNode $node): array
    {
        $data = [
            'exists' => $node->exists,
            'attributes' => ModelCache::extractAttributes($node),
        ];

        if ($node->relationLoaded('allChildren')) {
            $children = [];
            foreach ($node->getRelation('allChildren') as $child) {
                if ($child instanceof ServiceNode) {
                    $children[] = $this->serializeNode($child);
                }
            }
            $data['allChildren'] = $children;
        }

        if ($node->relationLoaded('requirements')) {
            $requirements = [];
            foreach ($node->getRelation('requirements') as $req) {
                if ($req instanceof ServiceRequirement) {
                    $requirements[] = [
                        'exists' => $req->exists,
                        'attributes' => ModelCache::extractAttributes($req),
                    ];
                }
            }
            $data['requirements'] = $requirements;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function hydrateNode(array $row): ServiceNode
    {
        $node = ModelCache::hydrateModel(ServiceNode::class, $row);

        if (isset($row['allChildren']) && is_array($row['allChildren'])) {
            $node->setRelation('allChildren', $this->hydrateTree($row['allChildren']));
        }

        if (isset($row['requirements']) && is_array($row['requirements'])) {
            $requirements = [];
            foreach ($row['requirements'] as $reqRow) {
                if (is_array($reqRow)) {
                    $requirements[] = ModelCache::hydrateModel(ServiceRequirement::class, $reqRow);
                }
            }
            $node->setRelation('requirements', (new ServiceRequirement)->newCollection($requirements));
        }

        return $node;
    }

    /**
     * Ambil child nodes langsung di bawah satu parent
     */
    public function getChildren(int $parentId): Collection
    {
        return ServiceNode::where('parent_id', $parentId)
            ->where('is_active', true)
            ->orderBy('urutan')
            ->get();
    }

    /**
     * Ambil requirements untuk node leaf
     */
    public function getRequirements(int $nodeId): Collection
    {
        return ServiceRequirement::where('node_id', $nodeId)
            ->orderBy('urutan')
            ->get();
    }

    /**
     * Bangun breadcrumb array dari node leaf ke root
     */
    public function getBreadcrumb(int $nodeId): array
    {
        $crumbs = [];
        $node = ServiceNode::find($nodeId);

        while ($node) {
            array_unshift($crumbs, ['id' => $node->id, 'name' => $node->name]);
            $node = $node->parent_id ? ServiceNode::find($node->parent_id) : null;
        }

        return $crumbs;
    }

    /**
     * Bersihkan cache setelah perubahan data
     */
    public function clearCache(int $layananId): void
    {
        Cache::forget("service_tree_{$layananId}");
    }
}

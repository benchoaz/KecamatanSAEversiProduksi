<?php

namespace App\Services\Pelayanan;

use App\Models\PublicService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Service terpisah untuk query & agregasi statistik Inbox Pelayanan Kecamatan.
 * Menggabungkan 4 query COUNT terpisah menjadi 1 query agregasi tunggal.
 */
class PelayananInboxQueryService
{
    public function paginateInbox(
        string $category,
        ?string $search,
        ?string $statusFilter,
        ?string $desaConfirmFilter,
        int $perPage = 15
    ): LengthAwarePaginator {
        $query = PublicService::with([
            'desa',
            'previousSimilarSuccess',
            'latestDocumentScreening',
            'confirmedByOperator',
        ])->withCount('attachments');

        $this->applyCategoryFilter($query, $category);

        if ($search) {
            $query->where(function (Builder $q) use ($search) {
                $q->where('nama_pemohon', 'like', "%{$search}%")
                    ->orWhere('uraian', 'like', "%{$search}%")
                    ->orWhere('whatsapp', 'like', "%{$search}%")
                    ->orWhere('uuid', 'like', "%{$search}%")
                    ->orWhere('tracking_code', 'like', "%{$search}%")
                    ->orWhere('nik', 'like', "%{$search}%");
            });
        }

        if ($statusFilter) {
            $query->where('status', $statusFilter);
        }

        if ($desaConfirmFilter) {
            $query->where('desa_confirmation_status', $desaConfirmFilter);
        }

        return $query->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Hitung 4 statistik inbox sekaligus dalam 1 kali query SQL.
     *
     * @return array{menunggu: int, diproses: int, menunggu_desa: int, selesai: int}
     */
    public function getInboxStats(string $category): array
    {
        $query = PublicService::query();
        $this->applyCategoryFilter($query, $category);

        $row = $query->selectRaw(
            'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as menunggu, '
            .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as diproses, '
            .'SUM(CASE WHEN desa_confirmation_status = ? THEN 1 ELSE 0 END) as menunggu_desa, '
            .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as selesai',
            [
                PublicService::STATUS_MENUNGGU,
                PublicService::STATUS_DIPROSES,
                PublicService::DESA_CONFIRM_MENUNGGU,
                PublicService::STATUS_SELESAI,
            ]
        )->first();

        return [
            'menunggu' => (int) ($row->menunggu ?? 0),
            'diproses' => (int) ($row->diproses ?? 0),
            'menunggu_desa' => (int) ($row->menunggu_desa ?? 0),
            'selesai' => (int) ($row->selesai ?? 0),
        ];
    }

    protected function applyCategoryFilter(Builder $query, string $category): void
    {
        if ($category === 'pelayanan') {
            $query->where('category', PublicService::CATEGORY_PELAYANAN);
        } elseif ($category === 'ekonomi') {
            $query->whereIn('category', [PublicService::CATEGORY_UMKM, PublicService::CATEGORY_PEKERJAAN]);
        } else {
            $query->where('category', $category);
        }
    }
}

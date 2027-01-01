<?php

namespace App\Filament\Admin\Resources\RekomendasiPencairanDdResource\Pages;

use App\Filament\Admin\Resources\RekomendasiPencairanDdResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRekomendasiPencairanDd extends CreateRecord
{
    protected static string $resource = RekomendasiPencairanDdResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = auth()->user();
        if (! RekomendasiPencairanDdResource::isValidator($user) && $user?->desa_id !== null) {
            $data['desa_id'] = $user->desa_id;
            $data['status_akhir'] = 'BELUM ADA';
            $data['catatan_revisi'] = null;
            $data['pdf_rekomendasi_camat'] = null;
        }

        return $data;
    }
}

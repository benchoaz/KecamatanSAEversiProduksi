<?php

namespace App\Filament\Admin\Resources\DokumenPencairanDesaResource\Pages;

use App\Filament\Admin\Resources\DokumenPencairanDesaResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDokumenPencairanDesa extends CreateRecord
{
    protected static string $resource = DokumenPencairanDesaResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = auth()->user();
        if ($user?->desa_id !== null) {
            $data['desa_id'] = $user->desa_id;
        }

        return $data;
    }
}

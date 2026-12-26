<?php

namespace App\Contracts;

interface WaBotFlowInterface
{
    /**
     * Tangani pesan WhatsApp jika cocok dengan alur ini.
     * Kembalikan array response bot jika ditangani, atau null untuk meneruskan ke handler berikutnya.
     */
    public function tryHandle(string $phone, string $message, ?string $mediaInput = null): ?array;
}

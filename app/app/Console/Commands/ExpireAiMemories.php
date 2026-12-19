<?php

namespace App\Console\Commands;

use App\Services\WhatsApp\TrustedMemoryService;
use Illuminate\Console\Command;

class ExpireAiMemories extends Command
{
    protected $signature = 'ai:expire-memories';

    protected $description = 'Menandai memori global AI Bot yang melewati masa berlaku (expires_at) sebagai expired dan menyegarkan cache AI.';

    public function handle(TrustedMemoryService $memoryService): int
    {
        $count = $memoryService->expireStaleMemories();
        $this->info("Memori global AI kedaluwarsa yang diperbarui: {$count}");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\DesaConfirmationService;
use Illuminate\Console\Command;

class ProcessOldSla extends Command
{
    protected $signature = 'app:process-old-sla';

    protected $description = 'Proses pengingat SLA (2 jam), eskalasi (24 jam), dan kedaluwarsa (48 jam) konfirmasi Operator Layanan Desa';

    public function handle(DesaConfirmationService $service): int
    {
        $stats = $service->processSlaEscalations();
        $this->info("SLA OLD selesai: {$stats['reminded']} pengingat, {$stats['escalated']} eskalasi, {$stats['expired']} kedaluwarsa.");

        return 0;
    }
}

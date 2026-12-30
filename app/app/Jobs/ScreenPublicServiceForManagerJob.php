<?php

namespace App\Jobs;

use App\Models\PublicService;
use App\Services\DocumentForensics\ForensicClientService;
use App\Services\WhatsApp\AiManagerDispatcher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Two-tier lightweight pre-screening before dispatching Stage 1 WhatsApp decision cards:
 * Tier 1: attachment count, risk flag, OLD confirmation status.
 * Tier 2: non-blocking quick check via ForensicClientService when enabled.
 */
class ScreenPublicServiceForManagerJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct(public int $publicServiceId)
    {
        $this->onQueue('default');
    }

    public function handle(AiManagerDispatcher $dispatcher): void
    {
        $service = PublicService::with(['desa', 'attachments'])->find($this->publicServiceId);
        if (! $service) {
            return;
        }

        if ($service->desa_confirmation_status === PublicService::DESA_CONFIRM_MENUNGGU) {
            return;
        }

        $attachments = $service->attachments;
        $summary = [
            'attachments_count' => $attachments->count(),
            'risk_flag' => (bool) ($service->risk_flag ?? false),
            'forensic_note' => null,
        ];

        // Tier 2: optional non-blocking forensic check on first attachment
        if (config('services.forensic.enabled') && $attachments->isNotEmpty()) {
            try {
                $first = $attachments->first();
                if ($first && ! empty($first->file_path) && Storage::disk('local')->exists($first->file_path)) {
                    $absPath = Storage::disk('local')->path($first->file_path);
                    $client = app(ForensicClientService::class);
                    if (method_exists($client, 'quickHealthCheck') && $client->quickHealthCheck()) {
                        $res = $client->analyze($absPath);
                        if (is_array($res) && ! empty($res['summary'])) {
                            $summary['forensic_note'] = mb_substr((string) $res['summary'], 0, 120);
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::info('[ScreenPublicServiceForManagerJob] Forensik dilewati: '.$e->getMessage());
            }
        }

        $dispatcher->dispatchServiceStage1($service, $summary);
    }
}

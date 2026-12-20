<?php

namespace App\Jobs;

use App\Models\NewsDistributionLog;
use App\Services\News\NewsDistributionOrchestrator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class PublishNewsToTargetJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 300, 900];

    public function __construct(
        public int $distributionLogId
    ) {}

    public function handle(NewsDistributionOrchestrator $orchestrator): void
    {
        $log = NewsDistributionLog::find($this->distributionLogId);
        if (! $log || $log->status === NewsDistributionLog::STATUS_PUBLISHED) {
            return;
        }

        // Serialisasi pengiriman per target (mencegah rate-limit login simultan di besuk.probolinggokab.go.id / Meta API)
        $lock = Cache::lock("news_dist_target:{$log->channel_type}:{$log->target_id}", 45);
        if (! $lock->get()) {
            $this->release(10);

            return;
        }

        try {
            $result = $orchestrator->executeLog($log);

            // Jika gagal karena error jaringan / timeout / rate-limit 429 / HTTP 5xx (transient), jadwalkan retry sesuai backoff
            if ($result->status === NewsDistributionLog::STATUS_FAILED
                && $this->attempts() < $this->tries
                && $this->isTransientError((string) $result->error_message)) {
                $delay = $this->backoff[$this->attempts() - 1] ?? 300;
                $result->update(['status' => NewsDistributionLog::STATUS_QUEUED]);
                $this->release($delay);
            }
        } finally {
            optional($lock)->release();
        }
    }

    protected function isTransientError(string $errorMessage): bool
    {
        return (bool) preg_match('/timeout|timed out|connection|could not resolve|HTTP 429|429|too many requests|HTTP 5\d\d|502|503|504/i', $errorMessage);
    }
}

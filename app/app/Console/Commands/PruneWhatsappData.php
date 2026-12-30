<?php

namespace App\Console\Commands;

use App\Models\AiMemory;
use App\Models\WaDecisionMessageLink;
use App\Models\WaSilentDigestItem;
use App\Models\WhatsappLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * UU PDP retention policy enforcement for WhatsApp interaction logs & AI memory.
 *
 * - Anonymizes whatsapp_logs older than 90 days (preserves intent, success & created_at for analytics).
 * - Clears ai_memories.context older than 30 days (keeps user_name & metadata).
 * - Deletes ai_memories rows inactive for more than 180 days.
 */
class PruneWhatsappData extends Command
{
    protected $signature = 'app:prune-whatsapp-data {--dry-run : Show counts without modifying data}';

    protected $description = 'Anonymize old WhatsApp logs (>90d) and prune stale AI conversation memory (30d/180d)';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $logCutoff = now()->subDays(90);
        $contextCutoff = now()->subDays(30);
        $memoryCutoff = now()->subDays(180);

        $logsQuery = WhatsappLog::query()
            ->where('created_at', '<', $logCutoff)
            ->where('phone', 'not like', 'anon_%');

        $logsCount = (clone $logsQuery)->count();

        $staleContextQuery = AiMemory::query()
            ->where('updated_at', '<', $contextCutoff)
            ->whereNotNull('context')
            ->where('context', '!=', '');

        $staleContextCount = (clone $staleContextQuery)->count();

        $staleMemoryQuery = AiMemory::query()
            ->where('updated_at', '<', $memoryCutoff);

        $staleMemoryCount = (clone $staleMemoryQuery)->count();

        $hasDecisionLinks = Schema::hasTable('wa_decision_message_links');
        $decisionLinksQuery = $hasDecisionLinks
            ? WaDecisionMessageLink::query()->where('created_at', '<', $logCutoff)
            : null;
        $decisionLinksCount = $decisionLinksQuery ? (clone $decisionLinksQuery)->count() : 0;

        $hasDigestItems = Schema::hasTable('wa_silent_digest_items');
        $digestItemsQuery = $hasDigestItems
            ? WaSilentDigestItem::query()->where('created_at', '<', $contextCutoff)
            : null;
        $digestItemsCount = $digestItemsQuery ? (clone $digestItemsQuery)->count() : 0;

        if ($dryRun) {
            $this->info("[DRY-RUN] Would anonymize {$logsCount} whatsapp_logs (>90d).");
            $this->info("[DRY-RUN] Would clear context on {$staleContextCount} ai_memories (>30d).");
            $this->info("[DRY-RUN] Would delete {$staleMemoryCount} ai_memories (>180d).");
            $this->info("[DRY-RUN] Would delete {$decisionLinksCount} wa_decision_message_links (>90d).");
            $this->info("[DRY-RUN] Would delete {$digestItemsCount} wa_silent_digest_items (>30d).");

            return self::SUCCESS;
        }

        $anonymized = 0;
        $logsQuery->chunkById(200, function ($rows) use (&$anonymized) {
            $key = (string) config('app.key');
            foreach ($rows as $row) {
                $anonId = 'anon_'.substr(hash('sha256', $row->id.'|'.$key), 0, 10);
                $row->update([
                    'phone' => $anonId,
                    'message' => '[REDACTED_RETENTION_90D]',
                    'response' => '[REDACTED_RETENTION_90D]',
                ]);
                $anonymized++;
            }
        });

        $clearedContext = $staleContextQuery->update(['context' => null]);
        $deletedMemories = $staleMemoryQuery->delete();
        $deletedDecisionLinks = $decisionLinksQuery ? $decisionLinksQuery->delete() : 0;
        $deletedDigestItems = $digestItemsQuery ? $digestItemsQuery->delete() : 0;

        $this->info("Prune complete: {$anonymized} logs anonymized (>90d), {$clearedContext} contexts cleared (>30d), {$deletedMemories} memories deleted (>180d), {$deletedDecisionLinks} decision links deleted (>90d), {$deletedDigestItems} digest items deleted (>30d).");

        return self::SUCCESS;
    }
}

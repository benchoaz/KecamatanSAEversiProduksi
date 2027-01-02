<?php

namespace App\Console\Commands;

use App\Models\Berita;
use App\Services\News\NewsDistributionOrchestrator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Menerbitkan otomatis Berita berstatus `scheduled` yang sudah melewati `scheduled_at`
 * sekaligus memicu distribusi omnichannel sesuai preferensi target yang tersimpan.
 */
class PublishScheduledBeritaCommand extends Command
{
    protected $signature = 'app:publish-scheduled-berita';

    protected $description = 'Terbitkan & distribusikan otomatis berita terjadwal yang sudah jatuh tempo';

    public function handle(NewsDistributionOrchestrator $orchestrator): int
    {
        $dueItems = Berita::where('status', 'scheduled')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->get();

        $publishedCount = 0;

        foreach ($dueItems as $berita) {
            $berita->update([
                'status' => 'published',
                'published_at' => $berita->published_at ?: now(),
            ]);

            $caps = is_array($berita->social_captions) ? $berita->social_captions : [];
            $prefs = is_array($caps['_target_prefs'] ?? null) ? $caps['_target_prefs'] : [];
            $websiteIds = array_values(array_map('intval', (array) ($prefs['website_ids'] ?? [])));
            $socialIds = array_values(array_map('intval', (array) ($prefs['social_ids'] ?? [])));

            if (! empty($websiteIds) || ! empty($socialIds)) {
                $orchestrator->dispatchForBerita($berita, $websiteIds, $socialIds);
            }

            $publishedCount++;
        }

        if ($publishedCount > 0) {
            Log::info("[PublishScheduledBerita] Menerbitkan {$publishedCount} berita terjadwal.");
        }
        $this->info("Selesai. Berita terjadwal yang diterbitkan: {$publishedCount}.");

        return self::SUCCESS;
    }
}

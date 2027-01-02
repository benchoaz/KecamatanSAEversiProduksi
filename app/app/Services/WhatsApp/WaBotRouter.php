<?php

namespace App\Services\WhatsApp;

use App\Contracts\WaBotFlowInterface;

/**
 * Router terpusat untuk alur prioritas WhatsApp Bot (Strategy / Pipeline Pattern).
 * Menambahkan alur bot baru cukup mendaftarkan class ke $priorityFlows tanpa mengedit WhatsappController.
 */
class WaBotRouter
{
    /**
     * @var array<int, class-string<WaBotFlowInterface>>
     */
    protected array $priorityFlows = [
        WaSocialVideoFlow::class,
        NewsCreationBotHandler::class,
        UmkmPromoBotHandler::class,
        FacilityBookingBotHandler::class,
        AgendaBotHandler::class,
        SembakoPriceBotHandler::class,
    ];

    public function dispatchPriorityFlows(string $phone, string $message, ?string $mediaInput = null): ?array
    {
        foreach ($this->priorityFlows as $flowClass) {
            /** @var WaBotFlowInterface $handler */
            $handler = app($flowClass);
            $result = $handler->tryHandle($phone, $message, $mediaInput);
            if ($result !== null) {
                return $result;
            }
        }

        return null;
    }
}

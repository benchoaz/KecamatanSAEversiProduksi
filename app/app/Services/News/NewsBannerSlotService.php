<?php

namespace App\Services\News;

use App\Models\NewsBanner;
use Illuminate\Support\Collection;

class NewsBannerSlotService
{
    /**
     * Slot placement priority for automatic banner distribution.
     *
     * @var array<int, string>
     */
    private const AUTO_SLOT_ORDER = [
        NewsBanner::POSITION_TOP,
        NewsBanner::POSITION_IN_FEED,
        NewsBanner::POSITION_SIDEBAR,
        NewsBanner::POSITION_BOTTOM,
    ];

    /**
     * Group active news banners into layout slots without duplicating entries.
     *
     * @param  Collection<int, NewsBanner>  $banners
     * @return array<string, Collection<int, NewsBanner>>
     */
    public function resolve(Collection $banners): array
    {
        $slots = [
            NewsBanner::POSITION_TOP => collect(),
            NewsBanner::POSITION_IN_FEED => collect(),
            NewsBanner::POSITION_SIDEBAR => collect(),
            NewsBanner::POSITION_BOTTOM => collect(),
        ];

        $autoQueue = collect();

        foreach ($banners as $banner) {
            $position = (string) ($banner->position ?? NewsBanner::POSITION_AUTO);

            if (array_key_exists($position, $slots)) {
                $slots[$position]->push($banner);
            } else {
                $autoQueue->push($banner);
            }
        }

        foreach ($autoQueue as $banner) {
            $placed = false;

            foreach (self::AUTO_SLOT_ORDER as $slotKey) {
                if ($slots[$slotKey]->isEmpty()) {
                    $slots[$slotKey]->push($banner);
                    $placed = true;
                    break;
                }
            }

            if (! $placed) {
                $slots[NewsBanner::POSITION_SIDEBAR]->push($banner);
            }
        }

        return $slots;
    }

    /**
     * Allow only valid http/https external URLs to prevent javascript:/data: injection.
     */
    public static function sanitizeExternalUrl(?string $url): ?string
    {
        $trimmed = trim((string) ($url ?? ''));
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $trimmed) !== 1) {
            return null;
        }

        return filter_var($trimmed, FILTER_VALIDATE_URL) !== false ? $trimmed : null;
    }
}

<?php

namespace App\Services\WhatsApp;

use App\Models\NewsDistributionTarget;
use App\Models\SocialMediaAccount;

/**
 * Parser & resolver target publikasi WhatsApp terpadu untuk modul Berita & Promosi UMKM.
 * Mendukung perintah seperti:
 * - TARGET TIKTOK | TARGET IG FB | TARGET TIKTOK WEB | TARGET WEB | TARGET MEDSOS | TARGET SEMUA
 * - TERBIT TIKTOK SAJA [PIN] | TERBIT IG SAJA [PIN] | TERBIT FB SAJA [PIN] | TERBIT WEB SAJA [PIN]
 */
class WaTargetSelectorService
{
    public const ALL_SOCIAL_PLATFORMS = ['facebook', 'instagram', 'tiktok'];

    /**
     * Parse perintah `TARGET <spec>`.
     *
     * @return array{web: bool, platforms: array<int, string>, all_social: bool, raw: string}|null
     */
    public function parseTargetCommand(string $text): ?array
    {
        if (! preg_match('/^target\s+(.+)$/is', trim($text), $m)) {
            return null;
        }

        return $this->parseSpec(trim((string) $m[1]));
    }

    /**
     * Parse perintah publikasi / shortcut konfirmasi dengan dukungan PIN opsional.
     *
     * @return array{cmd: string, pin: string, override: bool, manual_pack: bool, spec: ?array{web: bool, platforms: array<int, string>, all_social: bool, raw: string}}|null
     */
    public function parsePublishShortcut(string $text): ?array
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return null;
        }

        // Paket manual WA (khusus UMKM admin)
        if (preg_match('/^(paket\s+wa|kirim\s+paket|manual\s+wa)(?:\s+(\d{4,6}))?[\s.!]*$/iu', $trimmed, $m)) {
            return [
                'cmd' => 'PAKET WA',
                'pin' => $m[2] ?? '',
                'override' => false,
                'manual_pack' => true,
                'spec' => null,
            ];
        }

        // Konfirmasi standar tanpa override target
        if (preg_match('/^(terbit|kirim|ya|iya|ok|oke|siap|yes|y)(?:\s+(\d{4,6}))?[\s.!]*$/iu', $trimmed, $m)) {
            return [
                'cmd' => strtoupper(trim((string) $m[1])),
                'pin' => $m[2] ?? '',
                'override' => false,
                'manual_pack' => false,
                'spec' => null,
            ];
        }

        // Shortcut dengan spesifikasi target: TERBIT TIKTOK SAJA [PIN], TERBIT IG FB [PIN], TERBIT WEB SAJA [PIN], dsb.
        if (preg_match('/^(?:terbit|kirim|tayang|upload)\s+(.+?)[\s.!]*$/iu', $trimmed, $m)) {
            $body = trim((string) $m[1]);
            $pin = '';

            if (preg_match('/^(.+?)\s+(\d{4,6})$/u', $body, $pm)) {
                $body = trim((string) $pm[1]);
                $pin = (string) $pm[2];
            }

            $spec = $this->parseSpec($body);
            if ($spec === null) {
                return null;
            }

            return [
                'cmd' => strtoupper('TERBIT '.$body),
                'pin' => $pin,
                'override' => true,
                'manual_pack' => false,
                'spec' => $spec,
            ];
        }

        return null;
    }

    /**
     * Parse token tujuan (dipisahkan spasi, koma, +, /, atau "dan").
     *
     * @return array{web: bool, platforms: array<int, string>, all_social: bool, raw: string}|null
     */
    public function parseSpec(string $rawSpec): ?array
    {
        $clean = strtolower(trim($rawSpec));
        $clean = trim((string) preg_replace('/\b(saja|aja|only|khusus|ke)\b/iu', ' ', $clean));
        $clean = trim((string) preg_replace('/\s+/', ' ', $clean));

        if ($clean === '') {
            return null;
        }

        $tokens = preg_split('/[\s,+&\/]+|\bdan\b/iu', $clean) ?: [];
        $tokens = array_values(array_filter(array_map('trim', $tokens)));
        if (empty($tokens)) {
            return null;
        }

        $web = false;
        $allSocial = false;
        $platforms = [];

        foreach ($tokens as $tok) {
            if (in_array($tok, ['semua', 'all', 'semuanya', 'lengkap'], true)) {
                return [
                    'web' => true,
                    'platforms' => self::ALL_SOCIAL_PLATFORMS,
                    'all_social' => true,
                    'raw' => trim($rawSpec),
                ];
            }

            if (in_array($tok, ['medsos', 'sosmed', 'social', 'sosial'], true)) {
                $allSocial = true;
                $platforms = self::ALL_SOCIAL_PLATFORMS;

                continue;
            }

            if (in_array($tok, ['web', 'website', 'portal', 'berita'], true)) {
                $web = true;

                continue;
            }

            if (in_array($tok, ['tiktok', 'tt', 'tik'], true)) {
                $platforms[] = 'tiktok';

                continue;
            }

            if (in_array($tok, ['instagram', 'ig', 'insta', 'reels', 'reel'], true)) {
                $platforms[] = 'instagram';

                continue;
            }

            if (in_array($tok, ['facebook', 'fb', 'meta'], true)) {
                $platforms[] = 'facebook';

                continue;
            }

            // Token tidak dikenal -> bukan perintah target yang valid
            return null;
        }

        $platforms = array_values(array_unique($platforms));
        if (! $web && empty($platforms) && ! $allSocial) {
            return null;
        }

        return [
            'web' => $web,
            'platforms' => $platforms,
            'all_social' => $allSocial,
            'raw' => trim($rawSpec),
        ];
    }

    /**
     * Petakan hasil parseSpec ke ID target website & akun media sosial aktif untuk Berita.
     *
     * @param  array{web: bool, platforms: array<int, string>, all_social: bool, raw?: string}  $spec
     * @return array{
     *   publish_internal_web: bool,
     *   website_ids: array<int, int>,
     *   social_ids: array<int, int>,
     *   platforms: array<int, string>,
     *   missing_platforms: array<int, string>,
     *   summary_label: string
     * }
     */
    public function resolveNewsTargets(array $spec): array
    {
        $publishInternalWeb = (bool) ($spec['web'] ?? false);
        $requestedPlatforms = array_values(array_unique(array_map('strtolower', (array) ($spec['platforms'] ?? []))));
        $allSocial = (bool) ($spec['all_social'] ?? false);

        $websiteIds = $publishInternalWeb
            ? NewsDistributionTarget::where('is_active', true)
                ->where('is_default_selected', true)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all()
            : [];

        $activeAccounts = SocialMediaAccount::where('is_active', true)->get();
        $socialIds = [];
        $matchedPlatforms = [];
        $missingPlatforms = [];

        if ($allSocial) {
            $socialIds = $activeAccounts->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            $matchedPlatforms = $activeAccounts->pluck('platform')->map(fn ($p) => strtolower((string) $p))->unique()->values()->all();
        } elseif (! empty($requestedPlatforms)) {
            foreach ($requestedPlatforms as $platform) {
                $found = $activeAccounts->filter(fn ($acc) => strtolower((string) $acc->platform) === $platform);
                if ($found->isEmpty()) {
                    $missingPlatforms[] = strtoupper($platform);
                } else {
                    $matchedPlatforms[] = $platform;
                    foreach ($found as $acc) {
                        $socialIds[] = (int) $acc->id;
                    }
                }
            }
            $socialIds = array_values(array_unique($socialIds));
        }

        $summary = $this->formatNewsTargetSummary($publishInternalWeb, $websiteIds, $socialIds);

        return [
            'publish_internal_web' => $publishInternalWeb,
            'website_ids' => $websiteIds,
            'social_ids' => $socialIds,
            'platforms' => array_values(array_unique($matchedPlatforms)),
            'missing_platforms' => $missingPlatforms,
            'summary_label' => $summary,
        ];
    }

    /**
     * Petakan hasil parseSpec ke daftar platform aktif untuk Promosi UMKM.
     *
     * @param  array{web: bool, platforms: array<int, string>, all_social: bool, raw?: string}  $spec
     * @return array{platforms: array<int, string>, missing_platforms: array<int, string>, summary_label: string}
     */
    public function resolveUmkmPlatforms(array $spec): array
    {
        $requested = ! empty($spec['platforms'])
            ? array_values(array_unique(array_map('strtolower', (array) $spec['platforms'])))
            : self::ALL_SOCIAL_PLATFORMS;

        $activePlatforms = SocialMediaAccount::where('is_active', true)
            ->pluck('platform')
            ->map(fn ($p) => strtolower((string) $p))
            ->unique()
            ->all();

        $selected = [];
        $missing = [];
        foreach ($requested as $platform) {
            if (! in_array($platform, self::ALL_SOCIAL_PLATFORMS, true)) {
                continue;
            }
            if (in_array($platform, $activePlatforms, true)) {
                $selected[] = $platform;
            } else {
                $missing[] = strtoupper($platform);
            }
        }

        $labels = array_map(fn ($p) => strtoupper($p), $selected);
        $summary = ! empty($labels)
            ? implode(', ', $labels).(count($labels) === 1 ? ' saja' : '')
            : 'Belum ada kanal aktif';

        return [
            'platforms' => $selected,
            'missing_platforms' => $missing,
            'summary_label' => $summary,
        ];
    }

    /**
     * Format label ringkas target Berita untuk pesan preview & konfirmasi WhatsApp.
     *
     * @param  array<int, int|string>  $websiteIds
     * @param  array<int, int|string>  $socialIds
     */
    public function formatNewsTargetSummary(bool $publishInternalWeb, array $websiteIds, array $socialIds): string
    {
        $names = [];
        if ($publishInternalWeb) {
            $names[] = 'Website Internal';
        }
        if (! empty($websiteIds)) {
            foreach (NewsDistributionTarget::whereIn('id', $websiteIds)->pluck('name') as $name) {
                $names[] = (string) $name;
            }
        }
        $socialLabels = [];
        if (! empty($socialIds)) {
            foreach (SocialMediaAccount::whereIn('id', $socialIds)->pluck('platform') as $platform) {
                $label = strtoupper((string) $platform);
                if (! in_array($label, $socialLabels, true)) {
                    $socialLabels[] = $label;
                    $names[] = $label;
                }
            }
        }

        if (empty($names)) {
            return 'Belum ada target dipilih';
        }

        if (! $publishInternalWeb && empty($websiteIds) && count($socialLabels) === 1) {
            return $socialLabels[0].' saja (khusus medsos, tanpa web)';
        }

        if (! $publishInternalWeb && empty($websiteIds)) {
            return implode(', ', $names).' (khusus medsos, tanpa web)';
        }

        return implode(', ', $names);
    }
}

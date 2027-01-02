<?php

namespace App\Services\WhatsApp;

/**
 * Centralized Layer-1 content moderation guard for WhatsApp & Website chatbots.
 *
 * Two modes:
 * - isProfane(string $text): detects vulgarities, profanity, and slurs (Indonesian, Javanese,
 *   Madurese, English, including leetspeak/spaced obfuscation). Safe to run on ALL inputs
 *   including complaint bodies without blocking legitimate crime reports.
 * - isBlockedPublicListing(string $text): strict mode for public-facing listings (UMKM, Jasa,
 *   reporter display names) — blocks both profanity AND illegal/adult/gambling/drug keywords.
 *
 * Anti-echo principle: politeWarning() NEVER repeats the offending text back to the user.
 */
class ContentModerationGuard
{
    /**
     * Explicit profanity / vulgarity stems (checked with word boundaries after leetspeak normalization).
     */
    protected const PROFANITY_REGEX = '/\b('
        // Indonesian vulgar & profanity
        .'kontol|kntol|kntl|memek|mmek|mmk|pepek|ppek|ngentot|ngentod|entot|ngewe|ngwe|'
        .'jembut|jmbut|peler|pelir|titit|tempik|toket|tetek|pentil|colmek|coli|'
        .'bangsat|bgst|bajingan|bjngn|anjing|anjng|anjg|anjir|anjrit|asu|'
        .'babi|monyet|kunyuk|kampret|brengsek|keparat|bedebah|sialan|'
        .'tolol|goblok|gblok|goblog|bodoh|bego|dungu|idiot|pekak|pekok|'
        .'pelacur|lonte|lacur|jablay|perek|sundal|sundel|bispak|bencong|banci|'
        .'tai|taik|taek|tahi|berak|mampus|modar|'
        // Javanese (Jawa Timur / Pendalungan)
        .'jancok|jancuk|jancik|dancok|dancuk|diancok|diancuk|cuk|cok|coeg|cokk|'
        .'matamu|matane|ndasmu|raimu|cangkemmu|gathel|gatel|telek|kirek|kirik|'
        .'kentu|kenthu|mbokne|mbokmu|celeng|wedhus|pejuh|silit|turuk|itil|'
        // Madurese
        .'patek|pate|pateh|pate\'|tengka|pukimak|puki|kimak|lancau|lancao|bujang|setan|'
        // English
        .'fuck|fucking|fck|shit|bitch|asshole|bastard|dick|cock|pussy|whore|slut|cunt|motherfucker'
        .')\b/iu';

    /**
     * Illegal / adult / gambling / drug keywords for public UMKM & Jasa listings only.
     * (Not applied to complaint body text so citizens can report real gambling/drug incidents.)
     */
    protected const ILLEGAL_LISTING_KEYWORDS = [
        'judi', 'judol', 'slot', 'slot gacor', 'togel', 'sbobet', 'maxwin', 'gacor',
        'pinjol', 'dana cepat ilegal', 'rentenir',
        'pijat plus', 'plus-plus', 'plus plus', 'prostitusi', 'open bo', 'bo ', 'escort', 'michat',
        'narkoba', 'narkotika', 'sabu', 'shabu', 'ganja', 'ekstasi', 'inex', 'miras', 'oplosan',
        'asusila', 'mesum', 'bugil', 'telanjang', 'porno', 'bokep', 'vcs', 'sex', 'seks',
        'senjata api', 'senpi', 'obat aborsi', 'cytotec',
    ];

    /**
     * Check if text contains profanity/vulgarity (including leetspeak like "k0nt0l", "j4ncok").
     */
    public function isProfane(string $text): bool
    {
        $trimmed = trim($text);
        if ($trimmed === '' || $trimmed === '[PHOTO_UPLOAD]') {
            return false;
        }

        $normalized = $this->normalizeLeetspeak($trimmed);
        if (preg_match(self::PROFANITY_REGEX, $normalized)) {
            return true;
        }

        // Also check collapsed repeated letters (e.g. "koonntool", "jannncoook")
        $collapsed = (string) preg_replace('/([a-z])\1{2,}/iu', '$1', $normalized);
        if ($collapsed !== $normalized && preg_match(self::PROFANITY_REGEX, $collapsed)) {
            return true;
        }

        return false;
    }

    /**
     * Strict moderation for public-facing listings (UMKM, Jasa, display names).
     */
    public function isBlockedPublicListing(string $text): bool
    {
        if ($this->isProfane($text)) {
            return true;
        }

        $lower = $this->normalizeLeetspeak($text);
        foreach (self::ILLEGAL_LISTING_KEYWORDS as $kw) {
            if (str_contains($lower, $kw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Standard firm & polite anti-echo warning message.
     */
    public function politeWarning(bool $sessionCancelled = false): string
    {
        $region = appProfile()->full_region_name ?: 'Kecamatan';
        if ($sessionCancelled) {
            return "Mohon maaf Bapak/Ibu, pesan mengandung kata atau konten yang tidak diizinkan pada layanan resmi Pemerintah {$region} sehingga proses dibatalkan.\n\nSilakan gunakan bahasa yang sopan apabila ingin mengakses layanan kembali.";
        }

        return "Mohon maaf Bapak/Ibu, pesan mengandung kata yang tidak pantas untuk layanan resmi Pemerintah {$region}.\n\nSilakan gunakan bahasa yang sopan untuk melanjutkan, atau ketik *BATAL* untuk keluar.";
    }

    /**
     * Normalize common leetspeak digits/symbols to letters before profanity regex matching.
     */
    protected function normalizeLeetspeak(string $text): string
    {
        $lower = mb_strtolower($text);
        // Replace leetspeak only when adjacent to letters so normal phone numbers/prices aren't corrupted
        $map = [
            '0' => 'o',
            '1' => 'i',
            '3' => 'e',
            '4' => 'a',
            '5' => 's',
            '7' => 't',
            '@' => 'a',
            '$' => 's',
            '!' => 'i',
        ];

        $tokens = preg_split('/\s+/u', $lower) ?: [];
        $out = [];
        foreach ($tokens as $tok) {
            if (preg_match('/[a-z]/u', $tok)) {
                $cleanTok = strtr($tok, $map);
                // Strip internal punctuation used to evade filters (e.g. "k.o.n.t.o.l" -> "kontol")
                $cleanTok = (string) preg_replace('/[\.\-\_\*]+/', '', $cleanTok);
                $out[] = $cleanTok;
            } else {
                $out[] = $tok;
            }
        }

        return implode(' ', $out);
    }
}

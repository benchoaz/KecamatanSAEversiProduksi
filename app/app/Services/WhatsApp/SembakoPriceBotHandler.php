<?php

namespace App\Services\WhatsApp;

use App\Contracts\WaBotFlowInterface;
use App\Models\WhatsappSession;
use App\Services\Economy\SembakoQueryService;
use App\Support\PhoneNormalizer;

class SembakoPriceBotHandler implements WaBotFlowInterface
{
    public function __construct(
        private SembakoQueryService $sembakoQuery
    ) {}

    public function tryHandle(string $phone, string $message, ?string $mediaInput = null): ?array
    {
        if ($mediaInput !== null && trim($mediaInput) !== '') {
            return null;
        }

        $clean = trim($message);
        if ($clean === '' || mb_strlen($clean) > 140) {
            return null;
        }

        // Jangan interupsi sesi form terpandu yang sedang berjalan (Pengaduan, UMKM, Jasa, Berita, Submenu)
        $normalizedPhone = PhoneNormalizer::toIndonesian($phone);
        $session = $normalizedPhone !== ''
            ? WhatsappSession::whereIn('phone', PhoneNormalizer::variants($phone))->first()
            : null;
        if ($session && ! empty($session->state) && $session->state !== 'MAIN_MENU') {
            return null;
        }

        $lower = mb_strtolower($clean);

        // Teruskan ke handler lain / AI bila pesan berupa perintah admin, pengaduan, promosi jualan, atau diskusi analitis
        if (preg_match('/\b(lapor|mengadu|aduan|keluhan|daftar|promosi|promo|iklan|jual|beli|toko|umkm|simpan|ingat|umumkan|hapus|banding|dibanding|lebih\s+murah|lebih\s+mahal|kenapa|mengapa)\b/u', $lower)) {
            return null;
        }

        if (! $this->isDirectSembakoLookup($lower)) {
            return null;
        }

        $reply = $this->sembakoQuery->getWhatsAppDeterministicReply($clean);
        if ($reply === null) {
            return null;
        }

        return [
            'success' => true,
            'intent' => 'sembako_price_lookup',
            'reply' => $reply,
            'state_update' => null,
        ];
    }

    protected function isDirectSembakoLookup(string $lower): bool
    {
        // 1. Kata kunci umum harga sembako / bahan pokok
        if (preg_match('/^(?:info\s+|cek\s+|daftar\s+|update\s+|berapa\s+)?(?:harga\s+)?(?:sembako|bahan\s+pokok|pangan(?:\s+pasar)?)(?:\s+(?:hari\s+ini|sekarang|terbaru|pasar|probolinggo|semampir|besuk))?[\?\!\.]*$/u', $lower)) {
            return true;
        }

        // 2. Pertanyaan langsung harga komoditas spesifik
        return (bool) preg_match(
            '/^(?:berapa\s+|info\s+|cek\s+|update\s+)?harga\s+(?:beras|gula|minyak(?:\s+goreng)?|minyakita|telur|daging|ayam|sapi|cabai|cabe|lombok|bawang|elpiji|lpg|gas\s+3\s*kg|pupuk|terigu|kedelai|ikan)\b/u',
            $lower
        );
    }
}

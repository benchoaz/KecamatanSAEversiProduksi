<?php

namespace Tests\Unit;

use App\Models\AppProfile;
use App\Services\WhatsApp\CancelIntentDetector;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CancelIntentDetectorTest extends TestCase
{
    protected CancelIntentDetector $detector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->detector = new CancelIntentDetector;
    }

    public function test_fast_path_detects_indonesian_slang_and_typos(): void
    {
        $phrases = [
            'Batal',
            'BATAL',
            '/batal',
            'Gk jadi',
            'gk jadi',
            'gajadi',
            'ga jadi',
            'gak jadi',
            'tdk jadi',
            'g jd',
            'maaf pak gk jadi deh',
            'tidak usah mas',
            'gak usah aja',
            'lain kali aja bu',
            'stop',
            'berhenti',
        ];

        foreach ($phrases as $phrase) {
            $this->assertTrue(
                $this->detector->isCancel($phrase, 'Promosi UMKM', ['use_ai' => false]),
                "Expected '{$phrase}' to be detected as cancel"
            );
        }
    }

    public function test_fast_path_detects_javanese_madurese_and_english(): void
    {
        $phrases = [
            // Javanese
            'ora sido',
            'wes gak sido mas',
            'Gk sido wed',
            'gk sido wess',
            'ra sido pak',
            'mboten sido bu',
            'ora usah wes',
            // Madurese
            "lo' dhaddi",
            'lok dhaddi pak',
            "ta' sidda",
            'tak usa mas',
            'tak dhaddi',
            // English
            'cancel',
            'nevermind',
            'nvm',
            'cancel please',
            'forget it',
        ];

        foreach ($phrases as $phrase) {
            $this->assertTrue(
                $this->detector->isCancel($phrase, 'Promosi UMKM', ['use_ai' => false]),
                "Expected '{$phrase}' to be detected as cancel"
            );
        }
    }

    public function test_simple_no_only_cancels_when_allowed(): void
    {
        foreach (['tidak', 'no', 'ora', 'mboten', "enja'"] as $word) {
            $this->assertFalse(
                $this->detector->isCancel($word, 'Langkah isi data', ['allow_simple_no' => false, 'use_ai' => false]),
                "Expected '{$word}' NOT to cancel when allow_simple_no=false"
            );
            $this->assertTrue(
                $this->detector->isCancel($word, 'Langkah konfirmasi', ['allow_simple_no' => true, 'use_ai' => false]),
                "Expected '{$word}' to cancel when allow_simple_no=true"
            );
        }
    }

    public function test_skip_words_and_valid_inputs_do_not_cancel_or_hit_ai(): void
    {
        Http::fake();

        // Photo step valid skip words
        foreach (['lewati', 'skip', 'tidak', 'belum', 'nanti'] as $word) {
            $this->assertFalse(
                $this->detector->isCancel($word, 'Langkah foto', [
                    'skip_words' => ['lewati', 'skip', 'tidak', 'belum', 'nanti'],
                ]),
                "Expected photo skip word '{$word}' NOT to cancel"
            );
        }

        // Structured inputs, numbers, affirmatives, media, and long complaints containing "dibatalkan"
        $nonCancelInputs = [
            '1',
            '2',
            'YA',
            'ok',
            'Kerupuk Bu Siti - Desa Bago',
            'Kripik Singkong - Rp 15.000',
            '15000',
            '[PHOTO_UPLOAD]',
            'https://example.com/promo',
            'Lapor pak, bantuan sosial PKH saya kemarin dibatalkan tanpa pemberitahuan oleh petugas setempat, mohon dicek kembali.',
        ];

        foreach ($nonCancelInputs as $input) {
            $this->assertFalse(
                $this->detector->isCancel($input, 'Langkah isi data'),
                "Expected valid input '{$input}' NOT to cancel"
            );
        }

        // Media attachment with caption should not call AI
        $this->assertFalse(
            $this->detector->isCancel('Foto warung saya baru buka', 'Langkah foto', ['has_media' => true])
        );

        Http::assertNothingSent();
    }

    public function test_ai_classifier_handles_unlisted_multilingual_cancel_and_continue(): void
    {
        Cache::flush();

        $profile = new AppProfile([
            'is_ai_active' => true,
            'ai_provider' => 'openai',
            'openai_api_key' => 'test-key-123',
        ]);

        $detector = new class($profile) extends CancelIntentDetector
        {
            public function __construct(private AppProfile $mockProfile) {}

            protected function classifyWithAi(string $trimmed, string $normalized, string $stepContext, bool $allowSimpleNo): bool
            {
                $raw = $this->callConfiguredProvider(
                    $this->mockProfile,
                    'test system',
                    "Context: {$stepContext}\nMessage: {$trimmed}"
                );

                return strtoupper(trim((string) preg_replace('/[^A-Za-z]/', '', $raw))) === 'CANCEL';
            }
        };

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::sequence()
                ->push(['choices' => [['message' => ['content' => 'CANCEL']]]], 200)
                ->push(['choices' => [['message' => ['content' => 'CONTINUE']]]], 200),
        ]);

        // Sundanese / arbitrary phrasing not in local list -> AI says CANCEL
        $this->assertTrue(
            $detector->isCancel('teu jadi kang', 'Promosi UMKM (UMKM_PROMO_NAMA_DESA)')
        );

        // Business name without dash -> AI says CONTINUE
        $this->assertFalse(
            $detector->isCancel('Warung Bu Siti', 'Promosi UMKM (UMKM_PROMO_NAMA_DESA)')
        );

        Http::assertSentCount(2);
    }

    public function test_fast_path_detects_multilingual_confirmations(): void
    {
        $confirmPhrases = [
            'YA',
            'ya',
            'iya pak',
            'oke deh',
            'setuju mas',
            'sudah benar bu',
            'lanjut aja',
            'nggih',
            'inggih pak',
            'monggo mas',
            'enggi',
            'enggih pak',
            'bhender',
            'yes',
            'looks good',
            'kirim sekarang',
        ];

        foreach ($confirmPhrases as $phrase) {
            $this->assertTrue(
                $this->detector->isConfirm($phrase, 'Konfirmasi pengaduan', ['use_ai' => false]),
                "Expected '{$phrase}' to be detected as confirm"
            );
        }

        // Cancel words, revisions, and long texts must NOT confirm
        $nonConfirm = [
            'batal',
            'gk jadi',
            'tidak',
            'no',
            'ora sido',
            "lo' dhaddi",
            'harganya salah harusnya 20rb',
            'lokasinya di dekat masjid al ikhlas sebelah utara',
            '[PHOTO_UPLOAD]',
        ];

        foreach ($nonConfirm as $phrase) {
            $this->assertFalse(
                $this->detector->isConfirm($phrase, 'Konfirmasi pengaduan', ['use_ai' => false]),
                "Expected '{$phrase}' NOT to be detected as confirm"
            );
        }
    }
}

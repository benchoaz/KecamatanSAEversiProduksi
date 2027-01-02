<?php

namespace Tests\Feature;

use App\Models\AppProfile;
use App\Models\Desa;
use App\Models\Umkm;
use App\Models\WhatsappSession;
use App\Services\WhatsApp\AiHandler;
use App\Services\WhatsApp\ComplaintHandler;
use App\Services\WhatsApp\ConversationalFormAssistant;
use App\Services\WhatsApp\JasaHandler;
use App\Services\WhatsApp\JasaRegistrationBotHandler;
use App\Services\WhatsApp\UmkmHandler;
use App\Services\WhatsApp\UmkmPromoRegistrationHandler;
use App\Services\WhatsApp\WebChatFormHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OutsideVillageBotHandlingTest extends TestCase
{
    use RefreshDatabase;

    private Desa $bago;

    private Desa $besukAgung;

    private Desa $sindetLami;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        AppProfile::create([
            'app_name' => 'TestSAE',
            'region_name' => 'Besuk',
            'region_level' => 'Kecamatan',
            'public_url' => 'https://example.test',
            'is_ai_active' => true,
        ]);

        $this->bago = Desa::create(['kode_desa' => '35.13.13.2001', 'nama_desa' => 'Bago', 'is_active' => true]);
        $this->besukAgung = Desa::create(['kode_desa' => '35.13.13.2009', 'nama_desa' => 'Besuk Agung', 'is_active' => true]);
        $this->sindetLami = Desa::create(['kode_desa' => '35.13.13.2004', 'nama_desa' => 'Sindet Lami', 'is_active' => true]);
    }

    public function test_wa_complaint_matches_compact_village_and_confirms_outside_village(): void
    {
        $handler = app(ComplaintHandler::class);

        $session = WhatsappSession::create([
            'phone' => '6281234567890',
            'state' => ComplaintHandler::STATE_DESA,
            'temp_data' => ['complaint_name' => 'Budi', 'complaint_privacy' => 'normal'],
        ]);

        // 1. Compact name matches Sindet Lami
        $ok = $handler->handleDesa($session, 'Sindetlami');
        $this->assertSame('complaint_desa_received', $ok['intent']);
        $this->assertSame($this->sindetLami->id, $session->fresh()->getTempValue('complaint_desa_id'));
        $this->assertSame('Desa Sindet Lami', $session->fresh()->getTempValue('complaint_desa_label'));

        // 2. Outside village triggers confirmation + HALO SAE referral
        $session->updateState(ComplaintHandler::STATE_DESA, ['complaint_name' => 'Budi', 'complaint_privacy' => 'normal']);
        $out = $handler->handleDesa($session->fresh(), 'Kraksaan');
        $this->assertSame('complaint_desa_outside', $out['intent']);
        $this->assertSame(ComplaintHandler::STATE_DESA, $out['state_update']);
        $this->assertStringContainsString('0821-3100-1001', $out['reply']);
        $this->assertStringContainsString('LANJUT UMUM', $out['reply']);

        // 3. Citizen can explicitly proceed as Umum / Kecamatan
        $cont = $handler->handleDesa($session->fresh(), 'LANJUT UMUM');
        $this->assertSame('complaint_desa_received', $cont['intent']);
        $this->assertNull($session->fresh()->getTempValue('complaint_desa_id'));
        $this->assertSame('Umum / Kecamatan', $session->fresh()->getTempValue('complaint_desa_label'));
    }

    public function test_web_chat_complaint_and_assist_handle_outside_village(): void
    {
        $web = app(WebChatFormHandler::class);
        $sessionId = 'web_test_outside_1';

        Cache::put('web_chat_form:'.$sessionId, [
            'flow' => 'complaint',
            'step' => 'ask_desa',
            'nama' => 'Siti',
            'is_anonim' => false,
            'desa_id' => null,
            'desa_label' => null,
            'uraian' => null,
            'whatsapp' => null,
            'is_sensitive' => false,
        ], now()->addMinutes(30));

        $res = $web->tryHandle($sessionId, 'Paiton');
        $this->assertNotNull($res);
        $this->assertSame('web_complaint_desa_outside', $res['intent']);
        $this->assertStringContainsString('0821-3100-1001', $res['reply']);

        // Stub ConversationalFormAssistant for UMKM assist with outside village
        $stub = $this->createStub(ConversationalFormAssistant::class);
        $stub->method('analyze')->willReturn([
            'intent' => 'PROVIDE_DATA',
            'extracted' => [
                'nama_usaha' => 'Warung Paiton Jaya',
                'desa' => 'Paiton',
                'nama_produk' => 'Bakso',
                'harga' => 15000,
            ],
            'reply_to_question' => null,
            'confidence' => 0.95,
        ]);
        $this->app->instance(ConversationalFormAssistant::class, $stub);

        $umkmRes = $web->tryHandle('web_test_umkm_1', 'Saya mau promosi warung paiton jaya di desa paiton jual bakso harga 15rb');
        $this->assertNotNull($umkmRes);
        $this->assertSame('web_umkm_outside_village', $umkmRes['intent']);
        $this->assertStringNotContainsString('/umkm-rakyat/daftar', $umkmRes['reply']);
        $this->assertStringContainsString('Bago', $umkmRes['reply']);
    }

    public function test_wa_umkm_and_jasa_registration_reject_outside_village_and_normalize_compact(): void
    {
        $umkmHandler = app(UmkmPromoRegistrationHandler::class);
        $session = WhatsappSession::create([
            'phone' => '6281234567891',
            'state' => UmkmPromoRegistrationHandler::STATE_NAMA_DESA,
            'temp_data' => [],
        ]);

        $rejectUmkm = $umkmHandler->handleState($session, 'Kerupuk Enak - Kraksaan');
        $this->assertSame('umkm_promo_desa_outside', $rejectUmkm['intent']);
        $this->assertSame(UmkmPromoRegistrationHandler::STATE_NAMA_DESA, $rejectUmkm['state_update']);
        $this->assertStringContainsString('Sindet Lami', $rejectUmkm['reply']);

        $acceptUmkm = $umkmHandler->handleState($session->fresh(), 'Sindetlami');
        $this->assertSame('umkm_promo_step2', $acceptUmkm['intent']);
        $this->assertSame('Sindet Lami', $session->fresh()->temp_data['desa'] ?? null);

        $jasaHandler = app(JasaRegistrationBotHandler::class);
        $jasaSession = WhatsappSession::create([
            'phone' => '6281234567892',
            'state' => JasaRegistrationBotHandler::STATE_NAMA_DESA,
            'temp_data' => [],
        ]);

        $rejectJasa = $jasaHandler->handleState($jasaSession, 'Pak Joko - Paiton');
        $this->assertSame('jasa_reg_desa_outside', $rejectJasa['intent']);
        $this->assertSame(JasaRegistrationBotHandler::STATE_NAMA_DESA, $rejectJasa['state_update']);

        $acceptJasa = $jasaHandler->handleState($jasaSession->fresh(), 'Besukagung');
        $this->assertSame('jasa_reg_step2', $acceptJasa['intent']);
        $this->assertSame('Besuk Agung', $jasaSession->fresh()->temp_data['service_area'] ?? null);
    }

    public function test_wa_search_handles_outside_village_and_compact_match(): void
    {
        Umkm::create([
            'nama_usaha' => 'Kerupuk Berkah',
            'nama_pemilik' => 'Bu Berkah',
            'jenis_usaha' => 'Makanan',
            'desa' => 'Besuk Agung',
            'no_wa' => '6281200001111',
            'status' => Umkm::STATUS_AKTIF,
        ]);

        $umkmHandler = app(UmkmHandler::class);
        $outUmkm = $umkmHandler->search('desa kraksaan');
        $this->assertSame('umkm_outside_village', $outUmkm['intent']);
        $this->assertStringContainsString('di luar cakupan direktori', $outUmkm['reply']);

        $foundUmkm = $umkmHandler->search('desa besukagung');
        $this->assertStringContainsString('Kerupuk Berkah', $foundUmkm['reply']);

        $jasaHandler = app(JasaHandler::class);
        $outJasa = $jasaHandler->search('tukang desa kraksaan');
        $this->assertSame('jasa_outside_village', $outJasa['intent']);
        $this->assertStringContainsString('di luar cakupan direktori', $outJasa['reply']);
    }

    public function test_ai_core_knowledge_block_always_includes_official_village_list(): void
    {
        Http::fake();
        $aiHandler = app(AiHandler::class);
        $ref = new \ReflectionMethod($aiHandler, 'getKnowledgeBlocks');
        $ref->setAccessible(true);
        $blocks = $ref->invoke($aiHandler);

        $this->assertArrayHasKey('core', $blocks);
        $this->assertStringContainsString('DAFTAR RESMI DESA WILAYAH KECAMATAN BESUK (3 DESA):', $blocks['core']);
        $this->assertStringContainsString('Bago', $blocks['core']);
        $this->assertStringContainsString('Besuk Agung', $blocks['core']);
        $this->assertStringContainsString('Sindet Lami', $blocks['core']);
    }
}

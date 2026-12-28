<?php

namespace Tests\Unit;

use App\Services\WhatsApp\ConversationalFormAssistant;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConversationalFormAssistantTest extends TestCase
{
    public function test_zero_ai_guard_blocks_external_call_for_sensitive_complaints(): void
    {
        Http::fake();

        $assistant = new ConversationalFormAssistant;
        $result = $assistant->analyze(
            ConversationalFormAssistant::FLOW_COMPLAINT,
            'Langkah 1/3 — Nama Pelapor',
            'Pak saya mau lapor dugaan pungli dan korupsi dana desa di kantor desa'
        );

        $this->assertNull($result);
        Http::assertNothingSent();
    }

    public function test_parses_and_sanitizes_umkm_multislot_json(): void
    {
        $assistant = new class extends ConversationalFormAssistant
        {
            public function exposeParse(string $flow, string $raw): ?array
            {
                return $this->parseAndValidateJson($flow, $raw);
            }
        };

        $raw = <<<'JSON'
```json
{
  "intent": "PROVIDE_DATA",
  "extracted": {
    "nama_usaha": "Kripik Pisang Bu Ani",
    "desa": "Desa Bago",
    "nama_produk": "Kripik Pisang",
    "harga": "15rb",
    "deskripsi": "Renyah manis gurih",
    "unauthorized_field": "hacked"
  },
  "reply_to_question": null,
  "confidence": 0.95
}
```
JSON;

        $parsed = $assistant->exposeParse(ConversationalFormAssistant::FLOW_UMKM, $raw);

        $this->assertNotNull($parsed);
        $this->assertSame('PROVIDE_DATA', $parsed['intent']);
        $this->assertSame('Kripik Pisang Bu Ani', $parsed['extracted']['nama_usaha']);
        $this->assertSame('Bago', $parsed['extracted']['desa']);
        $this->assertSame('Kripik Pisang', $parsed['extracted']['nama_produk']);
        $this->assertSame(15000, $parsed['extracted']['harga']);
        $this->assertSame('Renyah manis gurih', $parsed['extracted']['deskripsi']);
        $this->assertArrayNotHasKey('unauthorized_field', $parsed['extracted']);
    }

    public function test_parses_question_and_revision_intents(): void
    {
        $assistant = new class extends ConversationalFormAssistant
        {
            public function exposeParse(string $flow, string $raw): ?array
            {
                return $this->parseAndValidateJson($flow, $raw);
            }
        };

        $qRaw = '{"intent":"QUESTION","extracted":{},"reply_to_question":"Betul Bapak/Ibu, promosi UMKM **100% gratis**.","confidence":0.92}';
        $qParsed = $assistant->exposeParse(ConversationalFormAssistant::FLOW_UMKM, $qRaw);
        $this->assertSame('QUESTION', $qParsed['intent']);
        $this->assertStringContainsString('*100% gratis*', (string) $qParsed['reply_to_question']);

        $rRaw = '{"intent":"REVISE","extracted":{"harga":20000,"nama_usaha":null},"reply_to_question":null,"confidence":0.9}';
        $rParsed = $assistant->exposeParse(ConversationalFormAssistant::FLOW_UMKM, $rRaw);
        $this->assertSame('REVISE', $rParsed['intent']);
        $this->assertSame(['harga' => 20000], $rParsed['extracted']);
    }
}

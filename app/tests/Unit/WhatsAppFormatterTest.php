<?php

namespace Tests\Unit;

use App\Services\WhatsApp\WhatsAppManager;
use PHPUnit\Framework\TestCase;

class WhatsAppFormatterTest extends TestCase
{
    public function test_converts_markdown_bold_and_headings_to_whatsapp_format(): void
    {
        $input = "### Judul Berita\nIni **teks tebal** dan __miring__.";
        $out = WhatsAppManager::formatForWhatsApp($input);

        $this->assertStringContainsString('*Judul Berita*', $out);
        $this->assertStringContainsString('*teks tebal*', $out);
        $this->assertStringContainsString('_miring_', $out);
        $this->assertStringNotContainsString('**', $out);
        $this->assertStringNotContainsString('###', $out);
    }

    public function test_converts_markdown_links_and_bullets(): void
    {
        $input = "- Lihat [Portal Resmi](https://kecamatanbesuk.web.id)\n* Cek status";
        $out = WhatsAppManager::formatForWhatsApp($input);

        $this->assertStringContainsString('• Lihat Portal Resmi: https://kecamatanbesuk.web.id', $out);
        $this->assertStringContainsString('• Cek status', $out);
    }

    public function test_removes_unbalanced_asterisks_on_same_line(): void
    {
        $input = 'Harga *Rp 15.000 belum ditutup';
        $out = WhatsAppManager::formatForWhatsApp($input);

        $this->assertSame('Harga Rp 15.000 belum ditutup', $out);
    }
}

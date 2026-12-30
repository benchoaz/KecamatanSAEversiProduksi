<?php

namespace Tests\Unit;

use App\Models\DocumentScreening;
use App\Services\DocumentForensics\DocumentAuditPipelineService;
use App\Services\DocumentForensics\DocumentPreprocessorService;
use App\Services\DocumentForensics\ForensicClientService;
use App\Services\DocumentScreeningService;
use Tests\TestCase;

class DocumentAuditForgeryDetectionTest extends TestCase
{
    private function makeService(): DocumentAuditPipelineService
    {
        $screening = new DocumentScreeningService;
        $preprocessor = new DocumentPreprocessorService($screening);
        $client = new ForensicClientService;

        return new DocumentAuditPipelineService($screening, $preprocessor, $client);
    }

    public function test_simulated_pdf_kk_with_tte_claim_and_mixed_fonts_is_strong_indication(): void
    {
        $svc = $this->makeService();
        $screening = new DocumentScreeningService;
        $noKkCheck = $screening->validateNoKkStructure('3513162604100001');

        $res = $svc->applyDeterministicRules(
            [
                'metadata' => [
                    'suspicious_software_detected' => false,
                    'matched_editors' => [],
                    'utility_tools_detected' => [],
                    'producer_missing' => true,
                    'pyhanko_signature' => [
                        'checked' => true,
                        'engine' => 'pyhanko',
                        'has_signature' => false,
                        'signature_count' => 0,
                        'intact' => null,
                        'modified_after_signing' => false,
                        'trust_chain_verified' => false,
                        'signers' => [],
                        'summary' => 'Tidak ditemukan tanda tangan digital kriptografis (PAdES/CMS) pada file PDF.',
                    ],
                    'pdf_incremental_updates' => [
                        'checked' => true,
                        'has_incremental_updates' => true,
                        'eof_count' => 2,
                        'has_prev' => false,
                        'summary' => 'PDF terdeteksi disimpan ulang secara bertahap (2x %%EOF).',
                    ],
                    'pdf_structure' => [
                        'checked' => true,
                        'has_text_layer' => true,
                        'font_count' => 5,
                        'fonts_sample' => ['ArialMT', 'Arial-BoldMT', 'OCRAExtended', 'Helvetica', 'Helvetica-Bold'],
                        'anomalous_fonts' => [],
                        'non_embedded_fonts' => ['Helvetica', 'Helvetica-Bold'],
                        'mixed_embedding' => true,
                        'non_official_markers' => ['SIMULASI', 'BUKAN DOKUMEN RESMI'],
                        'tte_claim_text' => true,
                        'suspicious_font_detected' => false,
                        'summary' => 'Teks PDF memuat penanda dokumen tidak resmi: SIMULASI, BUKAN DOKUMEN RESMI.',
                    ],
                ],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => ['provided' => false, 'valid' => null],
                'nik_validation' => ['provided' => false, 'valid' => null],
                'nik_mismatch' => false,
                'no_kk_validation' => $noKkCheck,
                'qr_verification' => ['qr_status' => 'valid_official'],
            ],
            ['available' => true, 'anomaly_score' => null],
            [
                'jenis_dokumen' => 'Kartu Keluarga',
                'kecamatan' => 'PAJARAKAN',
            ],
            ['skor_visual' => 25, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'dokumen_pdf'
        );

        $this->assertSame(DocumentScreening::STATUS_STRONG_INDICATION, $res['status']);
        $this->assertLessThanOrEqual(25, $res['skor_kewajaran']);

        $markerItem = collect($res['kelengkapan_bukti'])->firstWhere('key', 'non_official_marker');
        $this->assertNotNull($markerItem);
        $this->assertSame('indikasi', $markerItem['status']);

        $structItem = collect($res['kelengkapan_bukti'])->firstWhere('key', 'pdf_structure');
        $this->assertSame('indikasi', $structItem['status']);

        $this->assertStringNotContainsString('format resmi TTE', $res['rekomendasi_petugas']);
    }

    public function test_pdf_tte_claim_without_signature_is_capped_at_needs_review(): void
    {
        $svc = $this->makeService();
        $screening = new DocumentScreeningService;
        $noKkCheck = $screening->validateNoKkStructure('3513162604100001');

        $res = $svc->applyDeterministicRules(
            [
                'metadata' => [
                    'suspicious_software_detected' => false,
                    'matched_editors' => [],
                    'utility_tools_detected' => [],
                    'pyhanko_signature' => [
                        'checked' => true,
                        'engine' => 'pyhanko',
                        'has_signature' => false,
                        'signature_count' => 0,
                        'intact' => null,
                        'modified_after_signing' => false,
                        'trust_chain_verified' => false,
                        'signers' => [],
                        'summary' => 'Tidak ditemukan tanda tangan digital kriptografis (PAdES/CMS) pada file PDF.',
                    ],
                    'pdf_structure' => [
                        'checked' => true,
                        'has_text_layer' => true,
                        'font_count' => 3,
                        'fonts_sample' => ['ArialMT'],
                        'anomalous_fonts' => [],
                        'non_embedded_fonts' => [],
                        'mixed_embedding' => false,
                        'non_official_markers' => [],
                        'tte_claim_text' => true,
                        'suspicious_font_detected' => false,
                        'summary' => 'PDF memiliki lapisan teks vektor (3 jenis font).',
                    ],
                ],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => ['provided' => false, 'valid' => null],
                'nik_validation' => ['provided' => false, 'valid' => null],
                'nik_mismatch' => false,
                'no_kk_validation' => $noKkCheck,
                'qr_verification' => ['qr_status' => 'valid_official'],
            ],
            ['available' => true, 'anomaly_score' => null],
            [
                'jenis_dokumen' => 'Kartu Keluarga',
                'kecamatan' => 'PAJARAKAN',
            ],
            ['skor_visual' => 24, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'dokumen_pdf'
        );

        $this->assertLessThanOrEqual(60, $res['skor_kewajaran']);
        $this->assertSame(DocumentScreening::STATUS_NEEDS_REVIEW, $res['status']);
        $this->assertStringNotContainsString('format resmi TTE', $res['rekomendasi_petugas']);
    }

    public function test_image_with_ai_detected_specimen_watermark_is_strong_indication(): void
    {
        $svc = $this->makeService();
        $screening = new DocumentScreeningService;
        $nikCheck = $screening->validateNikStructure('3513164909080001');

        $res = $svc->applyDeterministicRules(
            [
                'metadata' => [
                    'suspicious_software_detected' => false,
                    'matched_editors' => [],
                    'utility_tools_detected' => [],
                ],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => $nikCheck,
                'nik_validation' => $nikCheck,
                'nik_mismatch' => false,
                'no_kk_validation' => ['provided' => false, 'valid' => null],
                'qr_verification' => ['qr_status' => 'not_detected'],
            ],
            ['available' => true, 'anomaly_score' => 0.05],
            [
                'jenis_dokumen' => 'KTP-el',
                'tanggal_lahir' => '09-09-2008',
                'jenis_kelamin' => 'PEREMPUAN',
                'kecamatan' => 'PAJARAKAN',
            ],
            [
                'skor_visual' => 20,
                'kualitas_gambar' => 'jelas',
                'watermark_tidak_resmi' => true,
                'teks_watermark' => 'SPECIMEN',
                'temuan_auditor' => [],
            ],
            null,
            'berwarna'
        );

        $this->assertSame(DocumentScreening::STATUS_STRONG_INDICATION, $res['status']);
        $this->assertLessThanOrEqual(25, $res['skor_kewajaran']);

        $markerItem = collect($res['kelengkapan_bukti'])->firstWhere('key', 'non_official_marker');
        $this->assertNotNull($markerItem);
        $this->assertSame('indikasi', $markerItem['status']);
        $this->assertStringContainsString('SPECIMEN', $markerItem['detail']);
    }
}

<?php

namespace Tests\Unit;

use App\Models\DocumentScreening;
use App\Services\DocumentForensics\DocumentAuditPipelineService;
use App\Services\DocumentForensics\DocumentPreprocessorService;
use App\Services\DocumentForensics\ForensicClientService;
use App\Services\DocumentScreeningService;
use Tests\TestCase;

class DocumentAuditToolkitIntegrationTest extends TestCase
{
    private function makeService(): DocumentAuditPipelineService
    {
        $screening = new DocumentScreeningService;
        $preprocessor = new DocumentPreprocessorService($screening);
        $client = new ForensicClientService;

        return new DocumentAuditPipelineService($screening, $preprocessor, $client);
    }

    public function test_photocopy_document_never_receives_asli_status_even_with_perfect_scores_and_positive_ai3(): void
    {
        $svc = $this->makeService();
        $screening = new DocumentScreeningService;
        $nikCheck = $screening->validateNikStructure('3513164909080001');

        $res = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
                'nik_petugas' => $nikCheck,
                'nik_ocr' => $nikCheck,
                'nik_validation' => $nikCheck,
                'nik_mismatch' => false,
                'no_kk_validation' => ['provided' => false, 'valid' => null],
                'qr_verification' => ['qr_status' => 'not_detected'],
            ],
            [
                'available' => true,
                'anomaly_score' => 0.0,
                'toolkit' => [
                    'available' => true,
                    'elapsed_ms' => 420,
                    'flags' => [],
                    'ela_toolkit' => ['status' => 'not_applicable', 'flagged' => false, 'details' => []],
                    'jpeg_ghost' => ['status' => 'not_applicable', 'flagged' => false, 'details' => []],
                    'noise_map' => ['status' => 'ok', 'flagged' => false, 'details' => []],
                    'metadata_c2pa' => ['status' => 'ok', 'flagged' => false, 'details' => []],
                    'ink_tipex' => ['status' => 'ok', 'flagged' => false, 'tipex_suspected' => false, 'ink_anomaly_suspected' => false],
                ],
            ],
            [
                'jenis_dokumen' => 'KTP-el',
                'tanggal_lahir' => '09-09-2008',
                'jenis_kelamin' => 'PEREMPUAN',
                'status_perkawinan' => 'BELUM KAWIN',
                'tanggal_terbit' => '15-10-2025',
                'kecamatan' => 'BESUK',
            ],
            ['skor_visual' => 25, 'kualitas_gambar' => 'baik', 'temuan_auditor' => []],
            ['penyesuaian_skor' => 10, 'catatan_konsensus' => 'Visual terlihat rapi.'],
            'fotokopi'
        );

        $this->assertNotSame(DocumentScreening::STATUS_NO_INDICATION, $res['status']);
        $this->assertSame(DocumentScreening::STATUS_NEEDS_REVIEW, $res['status']);
        $this->assertLessThanOrEqual(69, $res['skor_kewajaran']);
    }

    public function test_toolkit_tipex_and_jpeg_ghost_signals_cap_score_and_populate_evidence_matrix(): void
    {
        $svc = $this->makeService();
        $screening = new DocumentScreeningService;
        $nikCheck = $screening->validateNikStructure('3513164909080001');

        $res = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
                'nik_petugas' => $nikCheck,
                'nik_ocr' => $nikCheck,
                'nik_validation' => $nikCheck,
                'nik_mismatch' => false,
                'no_kk_validation' => ['provided' => false, 'valid' => null],
                'qr_verification' => ['qr_status' => 'not_detected'],
            ],
            [
                'available' => true,
                'anomaly_score' => 0.12,
                'toolkit' => [
                    'available' => true,
                    'elapsed_ms' => 1280,
                    'flags' => ['JPEG_GHOST_SPLICE_DETECTED', 'TIPEX_PATCH_DETECTED'],
                    'ela_toolkit' => ['status' => 'ok', 'flagged' => false, 'details' => ['max_ratio' => 1.4]],
                    'jpeg_ghost' => [
                        'status' => 'ok',
                        'flagged' => true,
                        'details' => ['ghost_q' => 65, 'region_pct' => 4.2],
                    ],
                    'noise_map' => ['status' => 'ok', 'flagged' => false, 'details' => ['region_pct' => 0.0]],
                    'metadata_c2pa' => [
                        'status' => 'ok',
                        'flagged' => false,
                        'details' => ['thumbnail_mismatch' => false, 'c2pa' => ['present' => false, 'tampered' => false]],
                    ],
                    'ink_tipex' => [
                        'status' => 'ok',
                        'flagged' => true,
                        'tipex_suspected' => true,
                        'tipex_patch_count' => 2,
                        'tipex_max_contrast_l' => 15.4,
                        'ink_color_mismatch' => false,
                        'ink_density_mismatch' => false,
                        'findings' => ['Terdeteksi 2 bercak putih rata menyerupai tip-ex/selotip koreksi.'],
                    ],
                ],
            ],
            [
                'jenis_dokumen' => 'Surat Keterangan Lahir',
                'tanggal_lahir' => '09-09-2008',
                'jenis_kelamin' => 'PEREMPUAN',
                'kecamatan' => 'BESUK',
            ],
            ['skor_visual' => 22, 'kualitas_gambar' => 'baik', 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $this->assertLessThanOrEqual(65, $res['skor_kewajaran']);
        $this->assertNotSame(DocumentScreening::STATUS_NO_INDICATION, $res['status']);
        $this->assertTrue($res['hasil_cek_teknis']['forensik_piksel']['toolkit']['available']);
        $this->assertTrue($res['hasil_cek_teknis']['forensik_piksel']['toolkit']['jpeg_ghost_flagged']);
        $this->assertTrue($res['hasil_cek_teknis']['forensik_piksel']['toolkit']['tipex_suspected']);

        $evidenceByKey = collect($res['kelengkapan_bukti'])->keyBy('key');
        $this->assertSame('indikasi', $evidenceByKey['jpeg_ghost']['status']);
        $this->assertSame('indikasi', $evidenceByKey['ink_tipex']['status']);
        $this->assertSame('ok', $evidenceByKey['noise_map']['status']);
    }

    public function test_toolkit_unavailable_gracefully_falls_back_without_penalties(): void
    {
        $svc = $this->makeService();
        $screening = new DocumentScreeningService;
        $nikCheck = $screening->validateNikStructure('3513164909080001');

        $res = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
                'nik_petugas' => $nikCheck,
                'nik_ocr' => $nikCheck,
                'nik_validation' => $nikCheck,
                'nik_mismatch' => false,
                'no_kk_validation' => ['provided' => false, 'valid' => null],
                'qr_verification' => ['qr_status' => 'not_detected'],
            ],
            [
                'available' => true,
                'anomaly_score' => 0.05,
                'toolkit' => ['available' => false, 'error' => 'timeout'],
            ],
            [
                'jenis_dokumen' => 'KTP-el',
                'tanggal_lahir' => '09-09-2008',
                'jenis_kelamin' => 'PEREMPUAN',
                'status_perkawinan' => 'BELUM KAWIN',
                'tanggal_terbit' => '15-10-2025',
                'kecamatan' => 'BESUK',
            ],
            ['skor_visual' => 23, 'kualitas_gambar' => 'baik', 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $this->assertSame(DocumentScreening::STATUS_NO_INDICATION, $res['status']);
        $this->assertFalse($res['hasil_cek_teknis']['forensik_piksel']['toolkit']['available']);
    }

    public function test_scanned_photocopy_pdf_preserves_fotokopi_mode_and_hits_hard_cap(): void
    {
        $svc = $this->makeService();

        $mode = $svc->resolveDocumentPhysicalMode(
            [
                'is_pdf' => true,
                'metadata' => [
                    'has_text_layer' => false,
                    'pdf_embedded_image_extracted' => true,
                ],
            ],
            [
                'mode' => ['mode_fisik' => 'fotokopi'],
                'qr' => ['qr_status' => 'not_detected'],
            ],
            ['jenis_dokumen' => 'KTP-el'],
            ['tipe_dokumen_fisik' => 'fotokopi']
        );

        $this->assertSame('fotokopi', $mode);

        // Digital PDF with text layer and no photocopy indicator remains dokumen_pdf
        $digitalMode = $svc->resolveDocumentPhysicalMode(
            [
                'is_pdf' => true,
                'metadata' => [
                    'has_text_layer' => true,
                    'pdf_embedded_image_extracted' => false,
                ],
            ],
            [
                'mode' => ['mode_fisik' => 'fotokopi'],
                'qr' => ['qr_status' => 'not_detected'],
            ],
            ['jenis_dokumen' => 'Surat Keterangan'],
            ['tipe_dokumen_fisik' => 'dokumen_pdf']
        );

        $this->assertSame('dokumen_pdf', $digitalMode);
    }

    public function test_warm_lit_photo_of_photocopy_detected_by_ai_resolves_to_fotokopi_not_berwarna(): void
    {
        $svc = $this->makeService();

        // Warm-lit phone photo of B&W KTP photocopy: OpenCV sees 'berwarna' due to yellow lamp, AI sees 'fotokopi'
        $ktpMode = $svc->resolveDocumentPhysicalMode(
            ['is_pdf' => false, 'metadata' => []],
            [
                'mode' => ['mode_fisik' => 'berwarna'],
                'qr' => ['qr_status' => 'not_detected'],
            ],
            ['jenis_dokumen' => 'KTP-el'],
            ['tipe_dokumen_fisik' => 'fotokopi']
        );

        $this->assertSame('fotokopi', $ktpMode);

        // Printed KK HVS with valid official Dukcapil TTE QR still resolves to 'hvs_tte'
        $kkHvsMode = $svc->resolveDocumentPhysicalMode(
            ['is_pdf' => false, 'metadata' => []],
            [
                'mode' => ['mode_fisik' => 'berwarna'],
                'qr' => ['qr_status' => 'valid_official'],
            ],
            ['jenis_dokumen' => 'Kartu Keluarga'],
            ['tipe_dokumen_fisik' => 'fotokopi']
        );

        $this->assertSame('hvs_tte', $kkHvsMode);
    }
}

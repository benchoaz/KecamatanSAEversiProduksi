<?php

namespace Tests\Unit;

use App\Models\DocumentScreening;
use App\Services\DocumentForensics\DocumentAuditPipelineService;
use App\Services\DocumentForensics\DocumentPreprocessorService;
use App\Services\DocumentForensics\ForensicClientService;
use App\Services\DocumentScreeningService;
use Tests\TestCase;

class DocumentAuditAdvisoryRulesTest extends TestCase
{
    private function makeService(): DocumentAuditPipelineService
    {
        $screening = new DocumentScreeningService();
        $preprocessor = new DocumentPreprocessorService($screening);
        $client = new ForensicClientService();

        return new DocumentAuditPipelineService($screening, $preprocessor, $client);
    }

    public function test_clean_ktp_with_camscanner_and_consistent_nik_gets_high_score_and_domicile_note(): void
    {
        $svc = $this->makeService();
        $screening = new DocumentScreeningService();
        $nikCheck = $screening->validateNikStructure('3513164909080001');

        $res = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => ['camscanner']],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => $nikCheck,
                'nik_validation' => $nikCheck,
                'nik_mismatch' => false,
                'qr_verification' => ['qr_status' => 'not_detected'],
            ],
            ['available' => true, 'anomaly_score' => 0.02],
            [
                'jenis_dokumen' => 'KTP-el',
                'tanggal_lahir' => '09-09-2008',
                'jenis_kelamin' => 'PEREMPUAN',
                'status_perkawinan' => 'BELUM KAWIN',
                'tanggal_terbit' => '15-10-2025',
                'kecamatan' => 'PAJARAKAN',
            ],
            ['skor_visual' => 23, 'kualitas_gambar' => 'sedang', 'watermark_pemindai' => true, 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $this->assertSame(DocumentScreening::STATUS_NO_INDICATION, $res['status']);
        $this->assertGreaterThanOrEqual(85, $res['skor_kewajaran']);
        $this->assertCount(4, $res['skor_breakdown']);
        $this->assertStringContainsString('PAJARAKAN', $res['rekomendasi_petugas']);
    }

    public function test_nik_dob_mismatch_drops_score_to_needs_review_or_strong_indication(): void
    {
        $svc = $this->makeService();
        $screening = new DocumentScreeningService();
        $nikCheck = $screening->validateNikStructure('3513164909080001'); // 09-09-08

        $res = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => $nikCheck,
                'nik_validation' => $nikCheck,
                'nik_mismatch' => false,
                'qr_verification' => ['qr_status' => 'not_detected'],
            ],
            ['available' => true, 'anomaly_score' => 0.1],
            [
                'jenis_dokumen' => 'KTP-el',
                'tanggal_lahir' => '01-01-1999', // mismatch!
                'jenis_kelamin' => 'PEREMPUAN',
            ],
            ['skor_visual' => 22, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $this->assertSame(DocumentScreening::STATUS_NEEDS_REVIEW, $res['status']);
        $this->assertLessThan(80, $res['skor_kewajaran']);
    }

    public function test_opencv_offline_prevents_no_indication_status(): void
    {
        $svc = $this->makeService();
        $res = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => ['provided' => false, 'valid' => null],
                'nik_validation' => ['provided' => false, 'valid' => null],
                'nik_mismatch' => false,
                'qr_verification' => ['qr_status' => 'not_checked'],
            ],
            ['available' => false, 'anomaly_score' => null],
            ['jenis_dokumen' => 'Kartu Keluarga'],
            ['skor_visual' => 24, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $this->assertSame(DocumentScreening::STATUS_NEEDS_REVIEW, $res['status']);
        $this->assertLessThanOrEqual(74, $res['skor_kewajaran']);
    }

    public function test_photocopy_cannot_be_cleared_as_no_indication(): void
    {
        $svc = $this->makeService();
        $res = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => ['provided' => false, 'valid' => null],
                'nik_validation' => ['provided' => false, 'valid' => null],
                'nik_mismatch' => false,
                'qr_verification' => ['qr_status' => 'not_detected'],
            ],
            ['available' => true, 'anomaly_score' => 0.05],
            ['jenis_dokumen' => 'Kartu Keluarga'],
            ['skor_visual' => 22, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'fotokopi'
        );

        $this->assertSame(DocumentScreening::STATUS_NEEDS_REVIEW, $res['status']);
        $this->assertLessThanOrEqual(69, $res['skor_kewajaran']);
    }
}

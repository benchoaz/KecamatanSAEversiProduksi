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

    public function test_ocr_nik_failure_does_not_force_strong_indication(): void
    {
        $svc = $this->makeService();
        $res = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => ['provided' => true, 'valid' => false, 'message' => 'Panjang NIK tidak 16 digit'],
                'nik_validation' => ['provided' => true, 'valid' => false, 'message' => 'Panjang NIK tidak 16 digit'],
                'nik_mismatch' => false,
                'qr_verification' => ['qr_status' => 'not_detected'],
            ],
            ['available' => true, 'anomaly_score' => 0.1],
            ['jenis_dokumen' => 'KTP-el'],
            ['tingkat_indikasi' => 'TIDAK_ADA_INDIKASI', 'skor_risiko' => 10, 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $this->assertSame(DocumentScreening::STATUS_NEEDS_REVIEW, $res['status']);
        $this->assertLessThan(75, $res['skor_risiko']);
        $this->assertNotEmpty($res['disclaimer']);
    }

    public function test_officer_nik_mismatch_with_ocr_raises_risk_to_needs_review(): void
    {
        $svc = $this->makeService();
        $res = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
                'nik_petugas' => ['provided' => true, 'valid' => true],
                'nik_ocr' => ['provided' => true, 'valid' => true],
                'nik_validation' => ['provided' => true, 'valid' => true],
                'nik_mismatch' => true,
                'qr_verification' => ['qr_status' => 'not_detected'],
            ],
            ['available' => true, 'anomaly_score' => 0.1],
            ['jenis_dokumen' => 'KTP-el'],
            ['tingkat_indikasi' => 'TIDAK_ADA_INDIKASI', 'skor_risiko' => 15, 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $this->assertSame(DocumentScreening::STATUS_NEEDS_REVIEW, $res['status']);
        $this->assertGreaterThanOrEqual(65, $res['skor_risiko']);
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
            ['tingkat_indikasi' => 'TIDAK_ADA_INDIKASI', 'skor_risiko' => 5, 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $this->assertSame(DocumentScreening::STATUS_NEEDS_REVIEW, $res['status']);
        $this->assertGreaterThanOrEqual(30, $res['skor_risiko']);
    }

    public function test_blurry_qr_is_ignored_for_ktp_el(): void
    {
        $svc = $this->makeService();
        $res = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => ['provided' => false, 'valid' => null],
                'nik_validation' => ['provided' => false, 'valid' => null],
                'nik_mismatch' => false,
                'qr_verification' => ['qr_status' => 'qr_blurry_unreadable'],
            ],
            ['available' => true, 'anomaly_score' => 0.1],
            ['jenis_dokumen' => 'KTP-el'],
            ['tingkat_indikasi' => 'TIDAK_ADA_INDIKASI', 'skor_risiko' => 10, 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $this->assertSame(DocumentScreening::STATUS_NO_INDICATION, $res['status']);
        $this->assertSame(10, $res['skor_risiko']);
    }

    public function test_utility_pdf_tools_do_not_trigger_high_risk_penalty(): void
    {
        $svc = $this->makeService();
        $res = $svc->applyDeterministicRules(
            [
                'metadata' => [
                    'suspicious_software_detected' => false,
                    'matched_editors' => [],
                    'utility_tools_detected' => ['ilovepdf'],
                ],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => ['provided' => false, 'valid' => null],
                'nik_validation' => ['provided' => false, 'valid' => null],
                'nik_mismatch' => false,
                'qr_verification' => ['qr_status' => 'valid_official'],
            ],
            ['available' => true, 'anomaly_score' => null, 'ela_skipped_reason' => 'PDF'],
            ['jenis_dokumen' => 'Kartu Keluarga'],
            ['tingkat_indikasi' => 'TIDAK_ADA_INDIKASI', 'skor_risiko' => 10, 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $this->assertSame(DocumentScreening::STATUS_NO_INDICATION, $res['status']);
        $this->assertSame(10, $res['skor_risiko']);
    }
}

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
                'no_kk_validation' => ['provided' => false, 'valid' => null],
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

    public function test_siak_pdf_kk_with_official_qr_and_valid_no_kk_scores_high(): void
    {
        $svc = $this->makeService();
        $screening = new DocumentScreeningService();
        $noKkCheck = $screening->validateNoKkStructure('3513161510200001');

        $this->assertTrue($noKkCheck['valid']);
        $this->assertSame('Pajarakan', $noKkCheck['kecamatan_name']);

        $res = $svc->applyDeterministicRules(
            [
                'metadata' => [
                    'suspicious_software_detected' => false,
                    'matched_editors' => [],
                    'utility_tools_detected' => [],
                    'pdf_signature' => [
                        'checked' => true,
                        'has_signature' => true,
                        'signature_count' => 1,
                        'modified_after_signing' => false,
                        'signers' => ['BSrE'],
                        'summary' => 'Terdeteksi 1 tanda tangan digital PDF utuh (BSrE).',
                    ],
                ],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => ['provided' => false, 'valid' => null],
                'nik_validation' => ['provided' => false, 'valid' => null],
                'nik_mismatch' => false,
                'no_kk_validation' => $noKkCheck,
                'qr_verification' => ['qr_status' => 'valid_official'],
            ],
            ['available' => true, 'anomaly_score' => null, 'ela_skipped_reason' => 'PDF digital'],
            [
                'jenis_dokumen' => 'Kartu Keluarga',
                'no_kk' => '3513161510200001',
                'kecamatan' => 'PAJARAKAN',
            ],
            ['skor_visual' => 23, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'digital_tte'
        );

        $this->assertSame(DocumentScreening::STATUS_NO_INDICATION, $res['status']);
        $this->assertGreaterThanOrEqual(90, $res['skor_kewajaran']);
        $this->assertStringContainsString('Permendagri 109/2019', $res['rekomendasi_petugas']);
    }

    public function test_nik_and_no_kk_reject_zero_serial_and_invalid_province_and_plus40_on_kk(): void
    {
        $screening = new DocumentScreeningService();

        $zeroSerial = $screening->validateNikStructure('3513130101900000');
        $this->assertFalse($zeroSerial['valid']);

        $badProvince = $screening->validateNikStructure('9913130101900001');
        $this->assertFalse($badProvince['valid']);

        // No. KK must NOT allow +40 day offset (49 is invalid for No. KK)
        $badKk = $screening->validateNoKkStructure('3513134909200001');
        $this->assertFalse($badKk['valid']);

        $goodKk = $screening->validateNoKkStructure('3513130909200001');
        $this->assertTrue($goodKk['valid']);
        $this->assertSame('Besuk', $goodKk['kecamatan_name']);
    }

    public function test_indonesian_month_name_date_cross_checks_with_nik(): void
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
                'no_kk_validation' => ['provided' => false, 'valid' => null],
                'qr_verification' => ['qr_status' => 'not_detected'],
            ],
            ['available' => true, 'anomaly_score' => 0.05],
            [
                'jenis_dokumen' => 'Akta Kelahiran',
                'tanggal_lahir' => '09 September 2008',
                'jenis_kelamin' => 'Perempuan',
            ],
            ['skor_visual' => 23, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'hvs_tte'
        );

        $this->assertSame('match', $res['hasil_cek_teknis']['konsistensi_internal']['dob_status']);
        $this->assertSame('match', $res['hasil_cek_teknis']['konsistensi_internal']['gender_status']);
        $this->assertSame(DocumentScreening::STATUS_NO_INDICATION, $res['status']);
    }

    public function test_modified_pdf_signature_penalizes_forensic_score(): void
    {
        $svc = $this->makeService();
        $res = $svc->applyDeterministicRules(
            [
                'metadata' => [
                    'suspicious_software_detected' => false,
                    'matched_editors' => [],
                    'utility_tools_detected' => [],
                    'pdf_signature' => [
                        'checked' => true,
                        'has_signature' => true,
                        'signature_count' => 1,
                        'modified_after_signing' => true,
                        'signers' => ['BSrE'],
                        'summary' => 'Tanda tangan digital PDF (1) terdeteksi RUSAK / file dimodifikasi setelah ditandatangani.',
                    ],
                ],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => ['provided' => false, 'valid' => null],
                'nik_validation' => ['provided' => false, 'valid' => null],
                'nik_mismatch' => false,
                'no_kk_validation' => ['provided' => true, 'valid' => true],
                'qr_verification' => ['qr_status' => 'valid_official'],
            ],
            ['available' => true, 'anomaly_score' => null],
            ['jenis_dokumen' => 'Kartu Keluarga'],
            ['skor_visual' => 22, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'digital_tte'
        );

        $this->assertSame(DocumentScreening::STATUS_NEEDS_REVIEW, $res['status']);
        $this->assertLessThan(80, $res['skor_kewajaran']);
    }

    public function test_handwritten_skl_with_ink_overwrite_and_tipex_triggers_warning(): void
    {
        $svc = $this->makeService();
        $res = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => ['provided' => false, 'valid' => null],
                'nik_validation' => ['provided' => false, 'valid' => null],
                'nik_mismatch' => false,
                'no_kk_validation' => ['provided' => false, 'valid' => null],
                'qr_verification' => ['qr_status' => 'not_detected'],
            ],
            ['available' => true, 'anomaly_score' => 0.08],
            ['jenis_dokumen' => 'Surat Keterangan Lahir'],
            [
                'skor_visual' => 14,
                'kualitas_gambar' => 'jelas',
                'indikasi_edit_teks' => [
                    'dokumen_tulisan_tangan' => true,
                    'timpaan_tinta' => true,
                    'bekas_tipex_kerokan' => true,
                    'beda_tinta_atau_gaya' => false,
                    'pola_latar_terputus' => false,
                    'ada_paraf_koreksi' => false,
                    'area_terindikasi' => ['Tanggal Lahir'],
                ],
                'temuan_auditor' => [],
            ],
            null,
            'berwarna'
        );

        $this->assertLessThanOrEqual(65, $res['skor_kewajaran']);
        $this->assertNotSame(DocumentScreening::STATUS_NO_INDICATION, $res['status']);
        $this->assertStringContainsString('cahaya miring', $res['rekomendasi_petugas']);
    }

    public function test_ijazah_validates_nisn_birth_year_and_no_missing_nik_penalty(): void
    {
        $screening = new DocumentScreeningService();
        $nisnOk = $screening->validateNisnStructure('0081234567', 2008);
        $this->assertTrue($nisnOk['valid']);
        $this->assertTrue($nisnOk['birth_year_match']);

        $nisnBad = $screening->validateNisnStructure('0051234567', 2008);
        $this->assertFalse($nisnBad['birth_year_match']);

        $svc = $this->makeService();
        $res = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => ['provided' => false, 'valid' => null],
                'nik_validation' => ['provided' => false, 'valid' => null],
                'nik_mismatch' => false,
                'no_kk_validation' => ['provided' => false, 'valid' => null],
                'nisn_validation' => $nisnOk,
                'qr_verification' => ['qr_status' => 'not_detected'],
            ],
            ['available' => true, 'anomaly_score' => 0.04],
            [
                'jenis_dokumen' => 'Ijazah',
                'nisn' => '0081234567',
                'tanggal_lahir' => '09 September 2008',
                'instansi_penerbit' => 'SMA Negeri 1 Besuk',
            ],
            ['skor_visual' => 23, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $this->assertSame(DocumentScreening::STATUS_NO_INDICATION, $res['status']);
        $this->assertGreaterThanOrEqual(90, $res['skor_kewajaran']);
        $this->assertNotEmpty($res['external_verify_links']);
    }

    public function test_parent_nik_input_on_skl_does_not_trigger_dob_mismatch(): void
    {
        $screening = new DocumentScreeningService();
        $parentNik = $screening->validateNikStructure('3513134505900001'); // Mother born 05-05-1990
        $parentNik['source'] = 'petugas';

        $svc = $this->makeService();
        $res = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
                'nik_petugas' => $parentNik,
                'nik_ocr' => ['provided' => false, 'valid' => null],
                'nik_validation' => $parentNik,
                'nik_mismatch' => false,
                'no_kk_validation' => ['provided' => false, 'valid' => null],
                'nisn_validation' => ['provided' => false, 'valid' => null],
                'qr_verification' => ['qr_status' => 'not_detected'],
            ],
            ['available' => true, 'anomaly_score' => 0.05],
            [
                'jenis_dokumen' => 'Surat Keterangan Lahir',
                'tanggal_lahir' => '20-12-2026', // Baby's DOB
                'jenis_kelamin' => 'Laki-laki',  // Baby's gender
            ],
            ['skor_visual' => 23, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $this->assertSame('skipped', $res['hasil_cek_teknis']['konsistensi_internal']['dob_status']);
        $this->assertSame('skipped', $res['hasil_cek_teknis']['konsistensi_internal']['gender_status']);
        $this->assertSame(DocumentScreening::STATUS_NO_INDICATION, $res['status']);
    }
}

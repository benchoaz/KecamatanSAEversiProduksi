<?php

namespace Tests\Unit;

use App\Models\DocumentScreening;
use App\Services\DocumentForensics\CrossDocumentMatchService;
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

    public function test_ktp_age_at_issue_is_integer_not_carbon3_float(): void
    {
        $svc = $this->makeService();
        $screening = new DocumentScreeningService();
        $nikCheck = $screening->validateNikStructure('3513131001900001'); // 10-01-1990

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
            ['available' => true, 'anomaly_score' => 0.04],
            [
                'jenis_dokumen' => 'KTP-el',
                'tanggal_lahir' => '10-01-1990',
                'tanggal_terbit' => '29-07-2021',
                'jenis_kelamin' => 'LAKI-LAKI',
            ],
            ['skor_visual' => 22, 'kualitas_gambar' => 'sedang', 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $note = (string) ($res['hasil_cek_teknis']['konsistensi_internal']['age_issue_note'] ?? '');
        $this->assertStringContainsString('31 tahun', $note);
        $this->assertStringNotContainsString('.', $note);
        // Subjective "sedang" should no longer drop completeness score below 15
        $completeness = collect($res['skor_breakdown'])->firstWhere('key', 'completeness');
        $this->assertSame(15, $completeness['score']);
    }

    public function test_cross_document_matcher_detects_mismatch_and_skips_masked_numbers(): void
    {
        $matcher = new CrossDocumentMatchService();

        $res = $matcher->compare(
            [
                'jenis_dokumen' => 'KTP-el',
                'nik' => '3513131001900001',
                'no_kk' => '3513130101200001',
                'nama' => 'BUDI SANTOSO',
                'tanggal_lahir' => '10-01-1990',
                'jenis_kelamin' => 'LAKI-LAKI',
            ],
            [
                [
                    'filename' => 'ijazah.jpg',
                    'jenis_dokumen' => 'Ijazah',
                    'extraction' => [
                        'jenis_dokumen' => 'Ijazah',
                        'nik' => '351313xxxx0001', // masked -> must be skipped, not mismatched
                        'no_kk' => '3513130101200002', // different No. KK
                        'nama' => 'BUDI SANTOSO',
                        'tanggal_lahir' => '10 Januari 1990',
                        'jenis_kelamin' => 'Laki-laki',
                    ],
                ],
            ]
        );

        $this->assertTrue($res['checked']);
        $this->assertTrue($res['has_mismatch']);
        $this->assertCount(1, $res['mismatches']);
        $this->assertStringContainsString('No. KK BERBEDA', $res['mismatches'][0]);
        $this->assertGreaterThanOrEqual(2, count($res['matches']));
    }

    public function test_pdf_incremental_update_detection_and_penalties(): void
    {
        $screening = new DocumentScreeningService();
        $preprocessor = new DocumentPreprocessorService($screening);

        $tmpSingle = tempnam(sys_get_temp_dir(), 'pdf_s_');
        $tmpMulti = tempnam(sys_get_temp_dir(), 'pdf_m_');
        file_put_contents($tmpSingle, "%PDF-1.4\n1 0 obj <<>> endobj\ntrailer <<>>\nstartxref\n9\n%%EOF\n");
        file_put_contents($tmpMulti, "%PDF-1.4\n1 0 obj <<>> endobj\ntrailer <<>>\n%%EOF\ntrailer << /Prev 12 >>\n%%EOF\n");

        try {
            $clean = $preprocessor->detectPdfIncrementalUpdates($tmpSingle);
            $this->assertTrue($clean['checked']);
            $this->assertFalse($clean['has_incremental_updates']);

            $dirty = $preprocessor->detectPdfIncrementalUpdates($tmpMulti);
            $this->assertTrue($dirty['checked']);
            $this->assertTrue($dirty['has_incremental_updates']);
            $this->assertSame(2, $dirty['eof_count']);
            $this->assertTrue($dirty['has_prev']);

            $svc = $this->makeService();
            $res = $svc->applyDeterministicRules(
                [
                    'metadata' => [
                        'suspicious_software_detected' => false,
                        'matched_editors' => [],
                        'utility_tools_detected' => [],
                        'pdf_signature' => ['checked' => true, 'has_signature' => false, 'signature_count' => 0, 'modified_after_signing' => false, 'signers' => [], 'summary' => 'Tidak ada signature.'],
                        'pdf_incremental_updates' => $dirty,
                        'pdf_structure' => ['checked' => true, 'has_text_layer' => true, 'font_count' => 2, 'fonts_sample' => ['CanvaSans'], 'anomalous_fonts' => ['CanvaSans'], 'suspicious_font_detected' => true, 'summary' => 'Font tidak lazim: CanvaSans.'],
                    ],
                    'nik_petugas' => ['provided' => false, 'valid' => null],
                    'nik_ocr' => ['provided' => false, 'valid' => null],
                    'nik_validation' => ['provided' => false, 'valid' => null],
                    'nik_mismatch' => false,
                    'no_kk_validation' => ['provided' => true, 'valid' => true],
                    'qr_verification' => ['qr_status' => 'not_detected'],
                ],
                ['available' => true, 'anomaly_score' => null],
                ['jenis_dokumen' => 'Kartu Keluarga'],
                ['skor_visual' => 22, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
                null,
                'dokumen_pdf'
            );

            $forensicBreakdown = collect($res['skor_breakdown'])->firstWhere('key', 'forensic');
            $this->assertLessThanOrEqual(9, $forensicBreakdown['score']); // 25 - 8 (incremental) - 8 (font)
            $incItem = collect($res['kelengkapan_bukti'])->firstWhere('key', 'pdf_incremental');
            $this->assertSame('indikasi', $incItem['status']);
            $structItem = collect($res['kelengkapan_bukti'])->firstWhere('key', 'pdf_structure');
            $this->assertSame('indikasi', $structItem['status']);
        } finally {
            @unlink($tmpSingle);
            @unlink($tmpMulti);
        }
    }

    public function test_pyhanko_signature_takes_precedence_and_handles_intact_and_tampered(): void
    {
        $svc = $this->makeService();

        $intact = $svc->applyDeterministicRules(
            [
                'metadata' => [
                    'suspicious_software_detected' => false,
                    'matched_editors' => [],
                    'utility_tools_detected' => [],
                    'pyhanko_signature' => [
                        'checked' => true,
                        'engine' => 'pyhanko',
                        'has_signature' => true,
                        'signature_count' => 1,
                        'intact' => true,
                        'modified_after_signing' => false,
                        'trust_chain_verified' => false,
                        'signers' => ['CN=BSrE BSSN'],
                        'summary' => 'Terdeteksi 1 tanda tangan digital PDF utuh secara kriptografis (CN=BSrE BSSN).',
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
            ['skor_visual' => 23, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'digital_tte'
        );

        $sigItem = collect($intact['kelengkapan_bukti'])->firstWhere('key', 'pdf_signature');
        $this->assertSame('Tanda Tangan Digital PDF (pyHanko)', $sigItem['label']);
        $this->assertSame('ok', $sigItem['status']);
        $this->assertStringNotContainsString('mode -nocert', $sigItem['detail']);
        $this->assertSame(DocumentScreening::STATUS_NO_INDICATION, $intact['status']);

        $tampered = $svc->applyDeterministicRules(
            [
                'metadata' => [
                    'suspicious_software_detected' => false,
                    'matched_editors' => [],
                    'utility_tools_detected' => [],
                    'pyhanko_signature' => [
                        'checked' => true,
                        'engine' => 'pyhanko',
                        'has_signature' => true,
                        'signature_count' => 1,
                        'intact' => false,
                        'modified_after_signing' => true,
                        'trust_chain_verified' => false,
                        'signers' => ['CN=BSrE BSSN'],
                        'summary' => 'Tanda tangan digital PDF (1) terdeteksi RUSAK / file dimodifikasi.',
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
            ['skor_visual' => 23, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'digital_tte'
        );

        $sigItemTampered = collect($tampered['kelengkapan_bukti'])->firstWhere('key', 'pdf_signature');
        $this->assertSame('indikasi', $sigItemTampered['status']);
        $this->assertLessThan(80, $tampered['skor_kewajaran']);
    }

    public function test_orb_copy_move_suspected_penalizes_forensic_score_and_records_evidence(): void
    {
        $svc = $this->makeService();
        $res = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => ['provided' => false, 'valid' => null],
                'nik_validation' => ['provided' => false, 'valid' => null],
                'nik_mismatch' => false,
                'no_kk_validation' => ['provided' => true, 'valid' => true],
                'qr_verification' => ['qr_status' => 'not_detected'],
            ],
            [
                'available' => true,
                'anomaly_score' => 0.12,
                'metrics' => [
                    'copy_move_score' => 0.6,
                    'copy_move_matches' => 22,
                    'copy_move_clusters' => 1,
                    'copy_move_best_cluster' => 14,
                    'copy_move_suspected' => true,
                ],
            ],
            ['jenis_dokumen' => 'KTP-el'],
            ['skor_visual' => 22, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $forensicBreakdown = collect($res['skor_breakdown'])->firstWhere('key', 'forensic');
        $this->assertSame(11, $forensicBreakdown['score']); // 25 - 14
        $cmItem = collect($res['kelengkapan_bukti'])->firstWhere('key', 'copy_move');
        $this->assertSame('indikasi', $cmItem['status']);
        $this->assertStringContainsString('14 titik', $cmItem['detail']);
    }

    public function test_cross_document_matcher_uses_nama_lengkap_and_zero_pii_hashes(): void
    {
        $matcher = new CrossDocumentMatchService();

        $nikHashA = DocumentAuditPipelineService::hashSensitiveIdentifier('3513130909900001');
        $nikHashB = DocumentAuditPipelineService::hashSensitiveIdentifier('3513130909900002');
        $kkHash = DocumentAuditPipelineService::hashSensitiveIdentifier('3513131510200001');

        $this->assertNotNull($nikHashA);
        $this->assertSame(64, strlen($nikHashA));
        $this->assertNull(DocumentAuditPipelineService::hashSensitiveIdentifier('3513********0001'));
        $this->assertNull(DocumentAuditPipelineService::hashSensitiveIdentifier('12345'));

        // Match case with masked raw NIK/No. KK + nama_lengkap key
        // (KTP-el vs KK checks No. KK hash; KTP-el vs Ijazah checks same-subject NIK hash + nama_lengkap)
        $matchRes = $matcher->compare(
            [
                'jenis_dokumen' => 'KTP-el',
                'nik' => '3513********0001',
                'no_kk' => '3513********0001',
                'nik_hash' => $nikHashA,
                'no_kk_hash' => $kkHash,
                'nama_lengkap' => 'BUDI SANTOSO',
            ],
            [
                [
                    'filename' => 'kk.pdf',
                    'jenis_dokumen' => 'Kartu Keluarga',
                    'extraction' => [
                        'jenis_dokumen' => 'Kartu Keluarga',
                        'no_kk' => '3513********0001',
                        'no_kk_hash' => $kkHash,
                    ],
                ],
                [
                    'filename' => 'ijazah.jpg',
                    'jenis_dokumen' => 'Ijazah',
                    'extraction' => [
                        'jenis_dokumen' => 'Ijazah',
                        'nik' => '3513********0001',
                        'nik_hash' => $nikHashA,
                        'nama_lengkap' => 'BUDI SANTOSO',
                    ],
                ],
            ]
        );

        $this->assertTrue($matchRes['checked']);
        $this->assertFalse($matchRes['has_mismatch']);
        $this->assertNotEmpty(array_filter($matchRes['matches'], fn ($m) => str_contains($m, 'No. KK cocok')));
        $this->assertNotEmpty(array_filter($matchRes['matches'], fn ($m) => str_contains($m, 'NIK cocok')));
        $this->assertNotEmpty(array_filter($matchRes['matches'], fn ($m) => str_contains($m, 'Nama cocok')));

        // Mismatch case with different nik_hash and nama_lengkap
        $mismatchRes = $matcher->compare(
            [
                'jenis_dokumen' => 'KTP-el',
                'nik' => '3513********0001',
                'nik_hash' => $nikHashA,
                'nama_lengkap' => 'BUDI SANTOSO',
            ],
            [
                [
                    'filename' => 'ijazah.jpg',
                    'jenis_dokumen' => 'Ijazah',
                    'extraction' => [
                        'jenis_dokumen' => 'Ijazah',
                        'nik' => '3513********0002',
                        'nik_hash' => $nikHashB,
                        'nama_lengkap' => 'SITI AMINAH',
                    ],
                ],
            ]
        );

        $this->assertTrue($mismatchRes['checked']);
        $this->assertTrue($mismatchRes['has_mismatch']);
        $this->assertNotEmpty(array_filter($mismatchRes['mismatches'], fn ($m) => str_contains($m, 'NIK BERBEDA')));
        $this->assertNotEmpty(array_filter($mismatchRes['mismatches'], fn ($m) => str_contains($m, 'Nama tampak BERBEDA')));
    }
}

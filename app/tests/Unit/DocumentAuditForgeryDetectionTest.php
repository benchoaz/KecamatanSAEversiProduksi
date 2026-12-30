<?php

namespace Tests\Unit;

use App\Models\DocumentScreening;
use App\Services\DocumentForensics\CrossDocumentMatchService;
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

    public function test_unverified_source_never_says_layanan_dapat_dilanjutkan_while_trusted_bsre_does(): void
    {
        $svc = $this->makeService();
        $screening = new DocumentScreeningService;
        $noKkCheck = $screening->validateNoKkStructure('3513161510200001');

        // 1. Clean-looking photo/HVS without cryptographic BSrE trust chain
        $unverified = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => ['provided' => false, 'valid' => null],
                'nik_validation' => ['provided' => false, 'valid' => null],
                'nik_mismatch' => false,
                'no_kk_validation' => $noKkCheck,
                'qr_verification' => ['qr_status' => 'valid_official'],
            ],
            ['available' => true, 'anomaly_score' => 0.03],
            ['jenis_dokumen' => 'Kartu Keluarga', 'kecamatan' => 'PAJARAKAN', 'tanggal_terbit' => '15-10-2020'],
            ['skor_visual' => 24, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'hvs_tte'
        );

        $this->assertFalse($unverified['verifikasi_sumber']['crypto_trusted']);
        $this->assertStringContainsString('BELUM terverifikasi', $unverified['rekomendasi_petugas']);
        $this->assertStringNotContainsString('Layanan dapat dilanjutkan', $unverified['rekomendasi_petugas']);

        // 2. Genuine SIAK PDF with intact pyHanko signature & trusted BSrE CA chain
        $verified = $svc->applyDeterministicRules(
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
                        'trust_chain_verified' => true,
                        'signers' => ['CN=BSrE BSSN'],
                        'summary' => 'Terdeteksi 1 tanda tangan digital PDF utuh & rantai sertifikat X.509 terpercaya.',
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
            ['jenis_dokumen' => 'Kartu Keluarga', 'kecamatan' => 'PAJARAKAN', 'tanggal_terbit' => '15-10-2020'],
            ['skor_visual' => 24, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'digital_tte'
        );

        $this->assertTrue($verified['verifikasi_sumber']['crypto_trusted']);
        $this->assertStringContainsString('Layanan dapat dilanjutkan', $verified['rekomendasi_petugas']);
        $this->assertStringContainsString('Terverifikasi TTE BSrE', $verified['status_label']);
    }

    public function test_no_kk_region_mismatch_and_chronology_mismatch_penalize_data_score(): void
    {
        $svc = $this->makeService();
        $screening = new DocumentScreeningService;
        // 351316 = Pajarakan, created 15-10-2025
        $noKkCheck = $screening->validateNoKkStructure('3513161510250001');

        $res = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => ['provided' => false, 'valid' => null],
                'nik_validation' => ['provided' => false, 'valid' => null],
                'nik_mismatch' => false,
                'no_kk_validation' => $noKkCheck,
                'qr_verification' => ['qr_status' => 'not_detected'],
            ],
            ['available' => true, 'anomaly_score' => 0.04],
            [
                'jenis_dokumen' => 'Kartu Keluarga',
                'kecamatan' => 'BESUK',
                'tanggal_terbit' => '10-01-2020', // earlier than No. KK date 15-10-2025
            ],
            ['skor_visual' => 23, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $this->assertSame('mismatch', $res['hasil_cek_teknis']['konsistensi_internal']['kk_region_status']);
        $this->assertSame('mismatch', $res['hasil_cek_teknis']['konsistensi_internal']['kk_date_status']);
        $dataBreakdown = collect($res['skor_breakdown'])->firstWhere('key', 'data');
        $this->assertSame(12, $dataBreakdown['score']); // 35 - 8 - 15
    }

    public function test_history_nik_name_swap_caps_score_as_strong_indication(): void
    {
        $svc = $this->makeService();
        $screening = new DocumentScreeningService;
        $nikCheck = $screening->validateNikStructure('3513130909900001');

        $res = $svc->applyDeterministicRules(
            [
                'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => $nikCheck,
                'nik_validation' => $nikCheck,
                'nik_mismatch' => false,
                'no_kk_validation' => ['provided' => false, 'valid' => null],
                'qr_verification' => ['qr_status' => 'not_detected'],
                'history_name_check' => [
                    'checked' => true,
                    'has_mismatch' => true,
                    'matched_count' => 0,
                    'summary' => 'NIK ini pernah tercatat pada audit 10/12/2026 atas nama berbeda (B*** S*****, kemiripan 18%)',
                ],
            ],
            ['available' => true, 'anomaly_score' => 0.03],
            [
                'jenis_dokumen' => 'KTP-el',
                'nama_lengkap' => 'BENDOT WIJAYA',
                'tanggal_lahir' => '09-09-1990',
                'jenis_kelamin' => 'LAKI-LAKI',
                'kecamatan' => 'BESUK',
            ],
            ['skor_visual' => 24, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $this->assertSame(DocumentScreening::STATUS_STRONG_INDICATION, $res['status']);
        $this->assertLessThanOrEqual(49, $res['skor_kewajaran']);
        $histItem = collect($res['kelengkapan_bukti'])->firstWhere('key', 'history_name_check');
        $this->assertNotNull($histItem);
        $this->assertSame('indikasi', $histItem['status']);
    }

    public function test_buku_nikah_provides_simkah_link_kua_photo_warning_and_physical_checklist(): void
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
            ['available' => true, 'anomaly_score' => 0.12],
            [
                'jenis_dokumen' => 'Buku Nikah',
                'tanggal_lahir' => '10-05-2010',
                'tanggal_peristiwa' => '15-08-2024', // age 14 at marriage
            ],
            [
                'skor_visual' => 22,
                'kualitas_gambar' => 'jelas',
                'indikasi_edit_teks' => [
                    'dokumen_tulisan_tangan' => true,
                    'pasfoto_tidak_tertimpa_stempel' => true,
                    'ada_paraf_koreksi' => false,
                    'area_terindikasi' => ['pasfoto pengantin'],
                ],
                'temuan_auditor' => [],
            ],
            null,
            'berwarna'
        );

        $pusakaLink = collect($res['external_verify_links'])->firstWhere('url', 'https://pusaka-v3.kemenag.go.id/layanan-pengecekan-nikah/cek-akta');
        $simkahLink = collect($res['external_verify_links'])->firstWhere('url', 'https://simkah.kemenag.go.id/#cek');
        $this->assertNotNull($pusakaLink);
        $this->assertNotNull($simkahLink);
        $this->assertSame('invalid', $res['hasil_cek_teknis']['konsistensi_internal']['chronology_status']);
        $this->assertStringContainsString('stempel KUA', (string) ($res['indikasi_edit_teks']['peringatan_khusus'] ?? ''));
        $this->assertLessThanOrEqual(60, $res['skor_kewajaran']);
        $this->assertNotEmpty($res['panduan_cek_fisik']['langkah'] ?? []);
        $this->assertStringContainsString('Buku Nikah', (string) ($res['panduan_cek_fisik']['judul'] ?? ''));
    }

    public function test_surat_kematian_and_skl_chronology_and_checklists(): void
    {
        $svc = $this->makeService();
        $baseLayer0 = [
            'metadata' => ['suspicious_software_detected' => false, 'matched_editors' => [], 'utility_tools_detected' => []],
            'nik_petugas' => ['provided' => false, 'valid' => null],
            'nik_ocr' => ['provided' => false, 'valid' => null],
            'nik_validation' => ['provided' => false, 'valid' => null],
            'nik_mismatch' => false,
            'no_kk_validation' => ['provided' => false, 'valid' => null],
            'qr_verification' => ['qr_status' => 'not_detected'],
        ];

        $deathRes = $svc->applyDeterministicRules(
            $baseLayer0,
            ['available' => true, 'anomaly_score' => 0.05],
            [
                'jenis_dokumen' => 'Surat Keterangan Kematian',
                'tanggal_lahir' => '10-05-1980',
                'tanggal_peristiwa' => '10-05-1975', // death before birth
            ],
            ['skor_visual' => 23, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $this->assertSame('invalid', $deathRes['hasil_cek_teknis']['konsistensi_internal']['chronology_status']);
        $deathDataBreakdown = collect($deathRes['skor_breakdown'])->firstWhere('key', 'data');
        $this->assertSame(15, $deathDataBreakdown['score']); // 35 - 20 (no NIK penalty for SKM)
        $this->assertStringContainsString('Kematian', (string) ($deathRes['panduan_cek_fisik']['judul'] ?? ''));

        $sklRes = $svc->applyDeterministicRules(
            $baseLayer0,
            ['available' => true, 'anomaly_score' => 0.05],
            [
                'jenis_dokumen' => 'Surat Keterangan Lahir',
                'tanggal_lahir' => '20-08-2025',
                'tanggal_terbit' => '10-08-2025', // issued before birth
            ],
            ['skor_visual' => 23, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'berwarna'
        );

        $this->assertSame('invalid', $sklRes['hasil_cek_teknis']['konsistensi_internal']['chronology_status']);
        $sklDataBreakdown = collect($sklRes['skor_breakdown'])->firstWhere('key', 'data');
        $this->assertSame(20, $sklDataBreakdown['score']); // 35 - 15
        $this->assertStringContainsString('SKL', (string) ($sklRes['panduan_cek_fisik']['judul'] ?? ''));
    }

    public function test_pdf_foreign_font_inserted_name_without_watermark_is_pinpointed_and_flagged(): void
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
                        'has_signature' => false,
                        'modified_after_signing' => false,
                        'trust_chain_verified' => false,
                    ],
                    'pdf_structure' => [
                        'checked' => true,
                        'has_text_layer' => true,
                        'font_count' => 5,
                        'non_embedded_fonts' => ['Helvetica'],
                        'mixed_embedding' => true,
                        'foreign_font_snippets' => ['BENDOT WIJAYA'],
                        'non_official_markers' => [],
                        'tte_claim_text' => false,
                        'suspicious_font_detected' => false,
                        'summary' => 'Terdeteksi teks berfont sisipan/asing (Helvetica): "BENDOT WIJAYA".',
                    ],
                ],
                'nik_petugas' => ['provided' => false, 'valid' => null],
                'nik_ocr' => ['provided' => false, 'valid' => null],
                'nik_validation' => ['provided' => false, 'valid' => null],
                'nik_mismatch' => false,
                'no_kk_validation' => $noKkCheck,
                'qr_verification' => ['qr_status' => 'not_detected'],
            ],
            ['available' => true, 'anomaly_score' => null],
            ['jenis_dokumen' => 'Kartu Keluarga', 'kecamatan' => 'PAJARAKAN', 'tanggal_terbit' => '15-10-2025'],
            ['skor_visual' => 24, 'kualitas_gambar' => 'jelas', 'temuan_auditor' => []],
            null,
            'dokumen_pdf'
        );

        $this->assertLessThanOrEqual(60, $res['skor_kewajaran']);
        $this->assertSame(DocumentScreening::STATUS_NEEDS_REVIEW, $res['status']);
        $joined = implode(' ', $res['temuan_auditor']);
        $this->assertStringContainsString('BENDOT WIJAYA', $joined);
        $this->assertStringContainsString('Helvetica', $joined);
    }

    public function test_bundle_consistency_detects_kk_member_name_swap_parent_mismatch_and_chronology(): void
    {
        $matcher = new CrossDocumentMatchService;
        $wifeNikHash = DocumentAuditPipelineService::hashSensitiveIdentifier('3513165805900002', 16);

        $bundle = $matcher->analyzeBundle([
            [
                'id' => 1,
                'jenis_dokumen' => 'Kartu Keluarga',
                'skor' => 85,
                'extraction' => [
                    'jenis_dokumen' => 'Kartu Keluarga',
                    'nama_lengkap' => 'BUDI SANTOSO',
                    'anggota_keluarga' => [
                        ['nama' => 'BUDI SANTOSO', 'tanggal_lahir' => '19-05-1982', 'jenis_kelamin' => 'LAKI-LAKI', 'hubungan' => 'KEPALA KELUARGA'],
                        ['nama' => 'SULISKA NINGSIH', 'nik_hash' => $wifeNikHash, 'tanggal_lahir' => '18-05-1990', 'jenis_kelamin' => 'PEREMPUAN', 'hubungan' => 'ISTRI'],
                    ],
                ],
            ],
            [
                'id' => 2,
                'jenis_dokumen' => 'KTP-el',
                'skor' => 88,
                'extraction' => [
                    'jenis_dokumen' => 'KTP-el',
                    'nama_lengkap' => 'SITI AMINAH', // same NIK hash as wife in KK, different name!
                    'nik_hash' => $wifeNikHash,
                    'tanggal_lahir' => '18-05-1990',
                    'jenis_kelamin' => 'PEREMPUAN',
                ],
            ],
            [
                'id' => 3,
                'jenis_dokumen' => 'Surat Keterangan Lahir',
                'skor' => 82,
                'extraction' => [
                    'jenis_dokumen' => 'Surat Keterangan Lahir',
                    'nama_lengkap' => 'BAYI BARU',
                    'tanggal_lahir' => '01-01-2020',
                    'nama_ayah' => 'JOKO WIDODO', // does not match BUDI SANTOSO in KK
                    'nama_ibu' => 'SULISKA NINGSIH',
                ],
            ],
            [
                'id' => 4,
                'jenis_dokumen' => 'Buku Nikah',
                'skor' => 80,
                'extraction' => [
                    'jenis_dokumen' => 'Buku Nikah',
                    'nama_lengkap' => 'BUDI SANTOSO',
                    'nama_pasangan' => 'SULISKA NINGSIH',
                    'tanggal_peristiwa' => '10-05-2022', // marriage date after child birth date 01-01-2020
                ],
            ],
        ]);

        $this->assertTrue($bundle['checked']);
        $this->assertSame('tidak_konsisten', $bundle['status']);
        $this->assertSame(4, $bundle['documents_count']);
        $mismatchJoined = implode(' | ', $bundle['mismatches']);
        $this->assertStringContainsString('NAMA BERBEDA', $mismatchJoined);
        $this->assertStringContainsString('Nama Ayah', $mismatchJoined);
        $notesJoined = implode(' | ', $bundle['notes']);
        $this->assertStringContainsString('lebih awal dari tanggal akad nikah', $notesJoined);
    }

    public function test_bundle_consistency_passes_cleanly_for_consistent_documents(): void
    {
        $matcher = new CrossDocumentMatchService;
        $nikHash = DocumentAuditPipelineService::hashSensitiveIdentifier('3513131504950001', 16);

        $bundle = $matcher->analyzeBundle([
            [
                'id' => 10,
                'jenis_dokumen' => 'KTP-el',
                'skor' => 92,
                'extraction' => [
                    'jenis_dokumen' => 'KTP-el',
                    'nama_lengkap' => 'AHMAD FAUZI',
                    'nik_hash' => $nikHash,
                    'tanggal_lahir' => '15-04-1995',
                    'jenis_kelamin' => 'LAKI-LAKI',
                ],
            ],
            [
                'id' => 11,
                'jenis_dokumen' => 'Ijazah',
                'skor' => 90,
                'extraction' => [
                    'jenis_dokumen' => 'Ijazah',
                    'nama_lengkap' => 'AHMAD FAUZI',
                    'tanggal_lahir' => '15-04-1995',
                ],
            ],
        ]);

        $this->assertTrue($bundle['checked']);
        $this->assertSame('konsisten', $bundle['status']);
        $this->assertEmpty($bundle['mismatches']);
        $this->assertNotEmpty($bundle['matches']);
    }
}

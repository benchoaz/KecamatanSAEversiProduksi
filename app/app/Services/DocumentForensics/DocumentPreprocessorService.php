<?php

namespace App\Services\DocumentForensics;

use App\Services\DocumentScreeningService;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class DocumentPreprocessorService
{
    private const HIGH_RISK_EDITORS = [
        'photoshop', 'adobe photoshop', 'canva', 'coreldraw', 'corel',
        'gimp', 'inkscape', 'picsart', 'pixellab', 'snapseed', 'lightroom',
        'paint.net', 'pdfescape', 'foxit phantom', 'nitro pdf',
        'wondershare', 'pdfeditor', 'camscanner mod',
    ];

    private const UTILITY_EDITORS = [
        'ilovepdf', 'smallpdf', 'sejda', 'camscanner',
    ];

    public function __construct(protected DocumentScreeningService $screeningService) {}

    /**
     * Prepare uploaded JPG/PNG/WebP/PDF for Layer 1 & Cloud AI.
     * For PDF: extracts metadata with pdfinfo and renders up to 2 pages as lossless PNG 200 DPI via pdftoppm.
     *
     * @return array{
     *   mime: string,
     *   is_pdf: bool,
     *   primary_image_path: string,
     *   primary_image_mime: string,
     *   page_paths: array<int, string>,
     *   temp_files: array<int, string>,
     *   metadata: array<string, mixed>,
     *   nik_check: array<string, mixed>
     * }
     */
    public function prepare(string $absolutePath, string $mime, ?string $inputNik = null, int $pdfPage = 1): array
    {
        if (! is_file($absolutePath)) {
            throw new RuntimeException('File dokumen tidak ditemukan untuk pra-pemrosesan.');
        }

        $isPdf = ($mime === 'application/pdf');
        $tempFiles = [];
        $pagePaths = [];
        $analyzedPage = 1;
        $forensicImagePath = null;
        $forensicSourceMime = $mime;

        if ($isPdf) {
            $metadata = $this->extractPdfMetadata($absolutePath);
            $totalPages = max(1, (int) ($metadata['pages'] ?? 1));
            $analyzedPage = max(1, min($totalPages, $pdfPage));
            $rendered = $this->renderPdfToPng($absolutePath, $analyzedPage, 180);
            if (empty($rendered)) {
                throw new RuntimeException('Gagal mengonversi halaman PDF ke gambar PNG. Pastikan pdftoppm tersedia di server atau unggah foto JPG/PNG.');
            }
            $tempFiles = $rendered;
            $pagePaths = $rendered;
            $primaryImagePath = $rendered[0];
            $primaryImageMime = 'image/png';
            $forensicImagePath = $primaryImagePath;

            // For image-only scanned PDFs (no vector text layer), extract embedded raster via pdfimages
            // so OpenCV can run real pixel/photocopy/QR checks on the scanned image instead of skipping PDF.
            $hasTextLayer = (bool) ($metadata['pdf_structure']['has_text_layer'] ?? false);
            if (! $hasTextLayer) {
                $embedded = $this->extractPdfEmbeddedImage($absolutePath, $analyzedPage);
                if ($embedded !== null) {
                    $forensicImagePath = $embedded['path'];
                    $forensicSourceMime = $embedded['mime'];
                    if ($embedded['is_temp']) {
                        $tempFiles[] = $embedded['path'];
                    }
                    $metadata['pdf_embedded_image_extracted'] = true;
                }
            }
        } else {
            $metadata = $this->extractImageMetadata($absolutePath, $mime);
            $pagePaths = [$absolutePath];
            $primaryImagePath = $absolutePath;
            $primaryImageMime = $mime;
            $forensicImagePath = $primaryImagePath;
        }

        // Create a compact resized JPEG specifically for Cloud AI (1536px preserves handwriting & guilloche detail while staying token-efficient)
        $aiPayload = $this->createAiPayloadImage($primaryImagePath, $primaryImageMime, 1536);
        if ($aiPayload['is_temp']) {
            $tempFiles[] = $aiPayload['path'];
        }

        $nikCheck = $this->screeningService->validateNikStructure($inputNik);

        return [
            'mime' => $mime,
            'is_pdf' => $isPdf,
            'pdf_page_analyzed' => $analyzedPage,
            'primary_image_path' => $primaryImagePath,
            'primary_image_mime' => $primaryImageMime,
            'forensic_image_path' => $forensicImagePath,
            'forensic_source_mime' => $forensicSourceMime,
            'ai_image_path' => $aiPayload['path'],
            'ai_image_mime' => $aiPayload['mime'],
            'page_paths' => $pagePaths,
            'temp_files' => $tempFiles,
            'metadata' => $metadata,
            'nik_check' => $nikCheck,
        ];
    }

    /**
     * Audit EXIF & file metadata on JPEG/PNG/WebP images.
     *
     * @return array<string, mixed>
     */
    public function extractImageMetadata(string $path, string $mime): array
    {
        $info = [
            'source_type' => 'image',
            'mime' => $mime,
            'size_bytes' => @filesize($path) ?: 0,
            'software' => null,
            'make' => null,
            'model' => null,
            'datetime_original' => null,
            'suspicious_software_detected' => false,
            'matched_editors' => [],
            'utility_tools_detected' => [],
            'pdf_signature' => null,
            'pdf_structure' => null,
            'notes' => [],
        ];

        $imgSize = @getimagesize($path);
        if ($imgSize) {
            $info['width'] = $imgSize[0] ?? null;
            $info['height'] = $imgSize[1] ?? null;
        }

        if (function_exists('exif_read_data') && in_array($mime, ['image/jpeg', 'image/tiff'], true)) {
            $exif = @exif_read_data($path, 'IFD0,EXIF', true);
            if (is_array($exif)) {
                $software = trim((string) ($exif['IFD0']['Software'] ?? $exif['EXIF']['Software'] ?? ''));
                $make = trim((string) ($exif['IFD0']['Make'] ?? ''));
                $model = trim((string) ($exif['IFD0']['Model'] ?? ''));
                $dt = trim((string) ($exif['EXIF']['DateTimeOriginal'] ?? $exif['IFD0']['DateTime'] ?? ''));

                $info['software'] = $software !== '' ? mb_substr($software, 0, 150) : null;
                $info['make'] = $make !== '' ? mb_substr($make, 0, 100) : null;
                $info['model'] = $model !== '' ? mb_substr($model, 0, 100) : null;
                $info['datetime_original'] = $dt !== '' ? $dt : null;

                if ($software !== '') {
                    $matched = $this->findEditorsByTier($software);
                    if (! empty($matched['high_risk'])) {
                        $info['suspicious_software_detected'] = true;
                        $info['matched_editors'] = $matched['high_risk'];
                        $info['notes'][] = 'EXIF Software menunjukkan jejak aplikasi pengedit: '.implode(', ', $matched['high_risk']).'.';
                    }
                    if (! empty($matched['utility'])) {
                        $info['utility_tools_detected'] = $matched['utility'];
                        $info['notes'][] = 'EXIF Software mencatat alat utilitas/pemindai: '.implode(', ', $matched['utility']).' (informasional).';
                    }
                }
            } else {
                $info['notes'][] = 'EXIF kamera tidak ditemukan (wajar jika dikirim lewat WhatsApp/kompresi media sosial).';
            }
        } else {
            $info['notes'][] = 'Format gambar tidak membawa metadata EXIF kamera lengkap.';
        }

        // Parse PNG tEXt/iTXt chunks instead of scanning raw binary bytes
        if ($mime === 'image/png') {
            $pngText = $this->extractPngTextChunks($path);
            if ($pngText !== '') {
                $matched = $this->findEditorsByTier($pngText);
                if (! empty($matched['high_risk'])) {
                    $info['suspicious_software_detected'] = true;
                    $info['matched_editors'] = $matched['high_risk'];
                    $info['notes'][] = 'Metadata chunk PNG mengandung jejak software pengedit: '.implode(', ', $matched['high_risk']).'.';
                }
                if (! empty($matched['utility'])) {
                    $info['utility_tools_detected'] = $matched['utility'];
                    $info['notes'][] = 'Metadata chunk PNG mencatat alat utilitas: '.implode(', ', $matched['utility']).'.';
                }
            }
        }

        $exifTool = $this->extractExifToolMetadata($path);
        $info['exiftool'] = $exifTool;
        if (! empty($exifTool['matched_editors'])) {
            $info['suspicious_software_detected'] = true;
            $info['matched_editors'] = array_values(array_unique(array_merge($info['matched_editors'], $exifTool['matched_editors'])));
            $info['notes'][] = 'ExifTool/XMP menemukan jejak pengedit: '.implode(', ', $exifTool['matched_editors']).'.';
        }
        if (! empty($exifTool['utility_tools'])) {
            $info['utility_tools_detected'] = array_values(array_unique(array_merge($info['utility_tools_detected'], $exifTool['utility_tools'])));
        }

        return $info;
    }

    /**
     * Extract PDF Producer, Creator, Author, CreationDate, ModDate via pdfinfo (poppler-utils).
     *
     * @return array<string, mixed>
     */
    public function extractPdfMetadata(string $path): array
    {
        $info = [
            'source_type' => 'pdf',
            'mime' => 'application/pdf',
            'size_bytes' => @filesize($path) ?: 0,
            'producer' => null,
            'creator' => null,
            'author' => null,
            'producer_missing' => false,
            'creation_date' => null,
            'mod_date' => null,
            'pages' => null,
            'suspicious_software_detected' => false,
            'matched_editors' => [],
            'utility_tools_detected' => [],
            'pdf_signature' => null,
            'pdf_structure' => null,
            'notes' => [],
        ];

        if (! function_exists('exec')) {
            $info['notes'][] = 'Fungsi exec tidak aktif; metadata PDF tidak dapat dibaca.';

            return $info;
        }

        $output = [];
        $code = 1;
        @exec('pdfinfo '.escapeshellarg($path).' 2>/dev/null', $output, $code);

        if ($code === 0 && ! empty($output)) {
            $map = [];
            foreach ($output as $line) {
                if (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    $map[strtolower(trim($k))] = trim($v);
                }
            }

            $info['producer'] = $map['producer'] ?? null;
            $info['creator'] = $map['creator'] ?? null;
            $info['author'] = $map['author'] ?? null;
            $info['producer_missing'] = ($info['producer'] === null && $info['creator'] === null);
            $info['creation_date'] = $map['creationdate'] ?? null;
            $info['mod_date'] = $map['moddate'] ?? null;
            $info['pages'] = isset($map['pages']) ? (int) $map['pages'] : null;

            $combined = implode(' ', array_filter([$info['producer'], $info['creator'], $info['author']]));
            $matched = $this->findEditorsByTier($combined);
            if (! empty($matched['high_risk'])) {
                $info['suspicious_software_detected'] = true;
                $info['matched_editors'] = $matched['high_risk'];
                $info['notes'][] = 'Metadata PDF (Producer/Creator) mengandung jejak pengedit: '.implode(', ', $matched['high_risk']).'.';
            }
            if (! empty($matched['utility'])) {
                $info['utility_tools_detected'] = $matched['utility'];
                $info['notes'][] = 'Metadata PDF menunjukkan alat kompres/gabung PDF: '.implode(', ', $matched['utility']).' (sering dipakai wajar, tidak otomatis mencurigakan).';
            }

            if (! empty($info['creation_date']) && ! empty($info['mod_date']) && $info['creation_date'] !== $info['mod_date']) {
                $info['notes'][] = 'Tanggal modifikasi PDF (ModDate) berbeda dari tanggal pembuatan (CreationDate) — perlu dicek apakah pernah diedit ulang.';
            }
        } else {
            $info['notes'][] = 'pdfinfo tidak tersedia atau file PDF tidak memiliki metadata terbaca.';
        }

        $info['pdf_signature'] = $this->extractPdfSignature($path);
        $info['pdf_structure'] = $this->extractPdfStructure($path);
        $info['pdf_incremental_updates'] = $this->detectPdfIncrementalUpdates($path);

        $exifTool = $this->extractExifToolMetadata($path);
        $info['exiftool'] = $exifTool;
        if (! empty($exifTool['matched_editors'])) {
            $info['suspicious_software_detected'] = true;
            $info['matched_editors'] = array_values(array_unique(array_merge($info['matched_editors'], $exifTool['matched_editors'])));
            $info['notes'][] = 'ExifTool/XMP PDF menemukan jejak pengedit: '.implode(', ', $exifTool['matched_editors']).'.';
        }
        if (! empty($exifTool['utility_tools'])) {
            $info['utility_tools_detected'] = array_values(array_unique(array_merge($info['utility_tools_detected'], $exifTool['utility_tools'])));
        }

        return $info;
    }

    /**
     * Detect PDF incremental updates (%%EOF > 1 or /Prev trailer marker) using pure PHP (zero RAM/binary).
     *
     * @return array{checked: bool, eof_count: int, has_prev: bool, has_incremental_updates: bool, summary: string}
     */
    public function detectPdfIncrementalUpdates(string $path): array
    {
        $size = @filesize($path);
        if (! is_file($path) || $size === false || $size <= 0 || $size > 12 * 1024 * 1024) {
            return [
                'checked' => false,
                'eof_count' => 0,
                'has_prev' => false,
                'has_incremental_updates' => false,
                'summary' => 'Pemeriksaan incremental update PDF dilewati.',
            ];
        }

        $bytes = @file_get_contents($path);
        if ($bytes === false || $bytes === '') {
            return [
                'checked' => false,
                'eof_count' => 0,
                'has_prev' => false,
                'has_incremental_updates' => false,
                'summary' => 'File PDF tidak dapat dibaca untuk pemeriksaan incremental update.',
            ];
        }

        $eofCount = preg_match_all('/%%EOF\b/', $bytes) ?: 0;
        $hasPrev = (bool) preg_match('/\/Prev\s+\d+\b/', $bytes);
        $hasIncremental = $eofCount > 1 || $hasPrev;

        $summary = $hasIncremental
            ? "PDF memiliki {$eofCount} penanda %%EOF".($hasPrev ? ' dan /Prev' : '').' (indikasi file pernah disimpan ulang bertahap).'
            : 'Struktur PDF tunggal (1 penanda %%EOF, tanpa incremental update).';

        return [
            'checked' => true,
            'eof_count' => $eofCount,
            'has_prev' => $hasPrev,
            'has_incremental_updates' => $hasIncremental,
            'summary' => $summary,
        ];
    }

    /**
     * Optional ExifTool CLI scan for XMP edit history (Photoshop/Canva/Lightroom), WebP & PDF metadata.
     * Gracefully falls back when the exiftool binary is not installed.
     *
     * @return array{available: bool, matched_editors: array<int, string>, utility_tools: array<int, string>, tags: array<string, mixed>}
     */
    public function extractExifToolMetadata(string $path): array
    {
        $default = [
            'available' => false,
            'matched_editors' => [],
            'utility_tools' => [],
            'tags' => [],
        ];

        if (! function_exists('exec')) {
            return $default;
        }

        $cmd = 'exiftool -j -n -G1 -XMP:CreatorTool -XMP:HistorySoftwareAgent -XMP:HistoryAction '
            .'-EXIF:Software -IFD0:Software -PDF:Producer -PDF:Creator -PDF:Author -PNG:Software '
            .escapeshellarg($path).' 2>/dev/null';
        $output = [];
        $code = 1;
        @exec($cmd, $output, $code);

        if ($code !== 0 || empty($output)) {
            return $default;
        }

        $decoded = json_decode(implode("\n", $output), true);
        if (! is_array($decoded) || empty($decoded[0]) || ! is_array($decoded[0])) {
            return $default;
        }

        $tags = $decoded[0];
        unset($tags['SourceFile']);
        $flattened = [];
        foreach ($tags as $val) {
            if (is_array($val)) {
                $flattened[] = implode(' ', array_map('strval', $val));
            } elseif (is_scalar($val)) {
                $flattened[] = (string) $val;
            }
        }
        $haystack = implode(' ', $flattened);
        $matched = $this->findEditorsByTier($haystack);

        return [
            'available' => true,
            'matched_editors' => $matched['high_risk'],
            'utility_tools' => $matched['utility'],
            'tags' => $tags,
        ];
    }

    /**
     * Extract the largest embedded raster image from an image-only scanned PDF page using Poppler pdfimages.
     *
     * @return array{path: string, mime: string, is_temp: bool}|null
     */
    public function extractPdfEmbeddedImage(string $pdfPath, int $page = 1): ?array
    {
        if (! function_exists('exec')) {
            return null;
        }

        $tmpDir = storage_path('app/private/forensics_tmp');
        if (! is_dir($tmpDir)) {
            @mkdir($tmpDir, 0700, true);
        }

        $targetPage = max(1, min(10, $page));
        $prefix = $tmpDir.DIRECTORY_SEPARATOR.'pimg_'.bin2hex(random_bytes(8));
        $cmd = sprintf(
            'pdfimages -png -f %d -l %d %s %s 2>/dev/null',
            $targetPage,
            $targetPage,
            escapeshellarg($pdfPath),
            escapeshellarg($prefix)
        );

        $output = [];
        $code = 1;
        @exec($cmd, $output, $code);
        if ($code !== 0) {
            return null;
        }

        $files = glob($prefix.'*.png') ?: [];
        if (empty($files)) {
            return null;
        }

        // Pick the largest extracted image (the actual page scan rather than tiny icons/stamps)
        $bestPath = null;
        $bestSize = 0;
        foreach ($files as $f) {
            $sz = @filesize($f) ?: 0;
            if ($sz > $bestSize) {
                $bestSize = $sz;
                $bestPath = $f;
            }
        }

        // Delete non-selected extracted images immediately
        foreach ($files as $f) {
            if ($f !== $bestPath && is_file($f)) {
                @unlink($f);
            }
        }

        if ($bestPath === null || $bestSize < 5000) {
            if ($bestPath && is_file($bestPath)) {
                @unlink($bestPath);
            }

            return null;
        }

        $imgInfo = @getimagesize($bestPath);
        if ($imgInfo === false || ($imgInfo[0] ?? 0) < 300 || ($imgInfo[1] ?? 0) < 300) {
            @unlink($bestPath);

            return null;
        }

        return [
            'path' => $bestPath,
            'mime' => 'image/png',
            'is_temp' => true,
        ];
    }

    /**
     * Inspect PDF font inventory (pdffonts), text layer (pdftotext), and foreign-font text spans (pdftohtml -xml)
     * to spot inserted fonts, swapped names/text in non-embedded fonts, or image-only PDFs.
     *
     * @return array{checked: bool, has_text_layer: bool, font_count: int, fonts_sample: array<int, string>, anomalous_fonts: array<int, string>, non_embedded_fonts: array<int, string>, mixed_embedding: bool, foreign_font_snippets: array<int, string>, non_official_markers: array<int, string>, tte_claim_text: bool, suspicious_font_detected: bool, summary: string}
     */
    public function extractPdfStructure(string $path): array
    {
        $default = [
            'checked' => false,
            'has_text_layer' => false,
            'font_count' => 0,
            'fonts_sample' => [],
            'anomalous_fonts' => [],
            'non_embedded_fonts' => [],
            'mixed_embedding' => false,
            'foreign_font_snippets' => [],
            'non_official_markers' => [],
            'tte_claim_text' => false,
            'suspicious_font_detected' => false,
            'summary' => 'Pemeriksaan struktur font/teks PDF tidak tersedia.',
        ];

        if (! function_exists('exec')) {
            return $default;
        }

        $fontOut = [];
        $fontCode = 1;
        @exec('pdffonts '.escapeshellarg($path).' 2>/dev/null', $fontOut, $fontCode);

        $textOut = [];
        $textCode = 1;
        @exec('pdftotext -f 1 -l 1 '.escapeshellarg($path).' - 2>/dev/null', $textOut, $textCode);

        if ($fontCode !== 0 && $textCode !== 0) {
            return $default;
        }

        $fonts = [];
        $anomalousFonts = [];
        $embeddedFonts = [];
        $nonEmbeddedFonts = [];
        $suspiciousFontKeywords = ['canva', 'picsart', 'pixellab', 'comic sans', 'lobster', 'pacifico', 'impact'];

        if ($fontCode === 0 && count($fontOut) > 2) {
            foreach (array_slice($fontOut, 2) as $line) {
                $trimmed = trim($line);
                if ($trimmed === '') {
                    continue;
                }
                $parts = preg_split('/\s+/', $trimmed);
                if (! empty($parts[0])) {
                    $name = preg_replace('/^[A-Z]{6}\+/', '', $parts[0]) ?: $parts[0];
                    $fonts[] = $name;

                    if (preg_match('/\s(yes|no)\s+(yes|no)\s+(yes|no)\s+\d+\s+\d+\s*$/', $trimmed, $embMatch)) {
                        if ($embMatch[1] === 'yes') {
                            $embeddedFonts[] = $name;
                        } else {
                            $nonEmbeddedFonts[] = $name;
                        }
                    }

                    $lowerName = strtolower($name);
                    foreach ($suspiciousFontKeywords as $kw) {
                        if (str_contains($lowerName, $kw)) {
                            $anomalousFonts[] = $name;
                            break;
                        }
                    }
                }
            }
        }
        $uniqueFonts = array_values(array_unique($fonts));
        $anomalousFonts = array_values(array_unique($anomalousFonts));
        $embeddedFonts = array_values(array_unique($embeddedFonts));
        $nonEmbeddedFonts = array_values(array_unique($nonEmbeddedFonts));
        $mixedEmbedding = ! empty($embeddedFonts) && ! empty($nonEmbeddedFonts);

        $rawText = trim(implode("\n", $textOut));
        $hasText = mb_strlen($rawText) >= 20;

        $norm = mb_strtoupper((string) preg_replace('/\s+/', ' ', $rawText));
        $markerPatterns = [
            'SIMULASI' => '/\bSIMULASI\b/u',
            'SPECIMEN' => '/\bSPECIMEN\b/u',
            'SPESIMEN' => '/\bSPESIMEN\b/u',
            'SAMPLE' => '/\bSAMPLE\b/u',
            'CONTOH DOKUMEN' => '/\bCONTOH\s+DOKUMEN\b/u',
            'BUKAN DOKUMEN RESMI' => '/\bBUKAN\s+DOKUMEN\s+RESMI\b/u',
            'TIDAK SAH' => '/\bTIDAK\s+SAH\b/u',
            'TEST SCREENING' => '/\bTEST\s+SCREENING\b/u',
            'DOKUMEN UJI' => '/\bDOKUMEN\s+UJI\b/u',
            'DRAFT' => '/\bDRAFT\b/u',
            'WATERMARK' => '/\bWATERMARK\b/u',
        ];
        $nonOfficialMarkers = [];
        foreach ($markerPatterns as $label => $pattern) {
            if (preg_match($pattern, $norm)) {
                $nonOfficialMarkers[] = $label;
            }
        }
        $nonOfficialMarkers = array_values(array_unique($nonOfficialMarkers));
        $tteClaimText = (bool) preg_match('/DITANDATANGANI SECARA ELEKTRONIK|SERTIFIKAT ELEKTRONIK|BSRE|BALAI SERTIFIKASI ELEKTRONIK/u', $norm);

        $suspiciousFontDetected = ! empty($anomalousFonts) || ($hasText && count($uniqueFonts) >= 8);
        $foreignFontSnippets = $mixedEmbedding
            ? $this->extractForeignFontSnippets($path, $nonEmbeddedFonts)
            : [];

        $summaryParts = [];
        if (! empty($nonOfficialMarkers)) {
            $summaryParts[] = 'Teks PDF memuat penanda dokumen tidak resmi: '.implode(', ', $nonOfficialMarkers).'.';
        }
        if (! empty($foreignFontSnippets)) {
            $fontList = implode(', ', array_slice($nonEmbeddedFonts, 0, 3));
            $snippetList = implode('", "', array_slice($foreignFontSnippets, 0, 4));
            $summaryParts[] = "Terdeteksi teks berfont sisipan/asing ({$fontList}): \"{$snippetList}\".";
        }
        if (! empty($anomalousFonts)) {
            $summaryParts[] = 'Terdeteksi font tidak lazim pada dokumen resmi: '.implode(', ', array_slice($anomalousFonts, 0, 4)).'.';
        } elseif ($hasText && count($uniqueFonts) >= 8) {
            $summaryParts[] = 'PDF menggunakan banyak variasi font ('.count($uniqueFonts).' jenis) — perlu cek apakah ada sisipan teks.';
        }

        if (! empty($summaryParts)) {
            $summary = implode(' ', $summaryParts);
        } else {
            $summary = $hasText
                ? 'PDF memiliki lapisan teks vektor ('.count($uniqueFonts).' jenis font).'
                : 'PDF berupa gambar hasil scan tanpa lapisan teks vektor.';
        }

        return [
            'checked' => true,
            'has_text_layer' => $hasText,
            'font_count' => count($uniqueFonts),
            'fonts_sample' => array_slice($uniqueFonts, 0, 8),
            'anomalous_fonts' => $anomalousFonts,
            'non_embedded_fonts' => $nonEmbeddedFonts,
            'mixed_embedding' => $mixedEmbedding,
            'foreign_font_snippets' => $foreignFontSnippets,
            'non_official_markers' => $nonOfficialMarkers,
            'tte_claim_text' => $tteClaimText,
            'suspicious_font_detected' => $suspiciousFontDetected,
            'summary' => $summary,
        ];
    }

    /**
     * Pinpoint exact text spans rendered in non-embedded/foreign fonts using pdftohtml -xml (poppler-utils).
     * Zero AI tokens, deterministic, masks 16-digit NIK/No. KK for Zero-PII safety.
     *
     * @param  array<int, string>  $nonEmbeddedFonts
     * @return array<int, string>
     */
    protected function extractForeignFontSnippets(string $path, array $nonEmbeddedFonts): array
    {
        if (empty($nonEmbeddedFonts) || ! function_exists('exec')) {
            return [];
        }

        $xmlOut = [];
        $xmlCode = 1;
        @exec('pdftohtml -xml -i -f 1 -l 1 -stdout '.escapeshellarg($path).' 2>/dev/null', $xmlOut, $xmlCode);
        if ($xmlCode !== 0 || empty($xmlOut)) {
            return [];
        }

        $xmlRaw = implode("\n", $xmlOut);
        $targetBases = [];
        foreach ($nonEmbeddedFonts as $f) {
            $clean = strtolower((string) preg_replace('/^[A-Z]{6}\+/', '', trim($f)));
            $base = strtolower((string) preg_replace('/-(bold|italic|oblique|regular|mt|psmt).*$/i', '', $clean));
            if ($clean !== '') {
                $targetBases[$clean] = true;
            }
            if ($base !== '') {
                $targetBases[$base] = true;
            }
        }

        $foreignFontIds = [];
        if (preg_match_all('/<fontspec\s+[^>]*id="([^"]+)"[^>]*family="([^"]+)"[^>]*\/?>/i', $xmlRaw, $specMatches, PREG_SET_ORDER)) {
            foreach ($specMatches as $m) {
                $fid = (string) $m[1];
                $fam = strtolower((string) preg_replace('/^[A-Z]{6}\+/', '', trim((string) $m[2])));
                $famBase = strtolower((string) preg_replace('/-(bold|italic|oblique|regular|mt|psmt).*$/i', '', $fam));
                if (isset($targetBases[$fam]) || isset($targetBases[$famBase])) {
                    $foreignFontIds[$fid] = true;
                }
            }
        }

        if (empty($foreignFontIds)) {
            return [];
        }

        $snippets = [];
        if (preg_match_all('/<text\s+[^>]*font="([^"]+)"[^>]*>(.*?)<\/text>/is', $xmlRaw, $textMatches, PREG_SET_ORDER)) {
            foreach ($textMatches as $tm) {
                if (! isset($foreignFontIds[(string) $tm[1]])) {
                    continue;
                }
                $txt = html_entity_decode(strip_tags((string) $tm[2]), ENT_QUOTES | ENT_XML1, 'UTF-8');
                $txt = trim((string) preg_replace('/\s+/', ' ', $txt));
                if (mb_strlen($txt) < 3 || preg_match('/^[\-\.\,\:\;\/]+$/', $txt)) {
                    continue;
                }
                // Mask any 16-digit NIK / No. KK before storing/displaying
                $txt = (string) preg_replace('/\b(\d{4})\d{8}(\d{4})\b/', '$1********$2', $txt);
                $txt = mb_substr($txt, 0, 60);
                if (! in_array($txt, $snippets, true)) {
                    $snippets[] = $txt;
                    if (count($snippets) >= 6) {
                        break;
                    }
                }
            }
        }

        return $snippets;
    }

    /**
     * Zero-token pre-check for Dukcapil result PDFs before sending to applicant:
     * checks BSrE signature integrity (pdfsig) and whether applicant name/NIK appears in PDF text (pdftotext).
     *
     * @return array{warnings: array<int, string>, signature_ok: ?bool, recipient_matched: ?bool}
     */
    public function verifyDukcapilResultPdf(string $absolutePath, ?string $applicantName, ?string $applicantNik = null): array
    {
        $warnings = [];
        $sig = $this->extractPdfSignature($absolutePath);
        $signatureOk = null;

        if ($sig['checked']) {
            if ($sig['modified_after_signing']) {
                $signatureOk = false;
                $warnings[] = 'Tanda tangan digital PDF terdeteksi rusak / berubah setelah ditandatangani.';
            } elseif ($sig['has_signature']) {
                $signatureOk = true;
            }
        }

        $recipientMatched = null;
        if (function_exists('exec')) {
            $out = [];
            $code = 1;
            @exec('pdftotext -f 1 -l 2 '.escapeshellarg($absolutePath).' - 2>/dev/null', $out, $code);
            $text = strtolower(trim(implode(' ', $out)));

            if ($code === 0 && mb_strlen($text) >= 20) {
                $matched = false;
                $nikDigits = preg_replace('/\D/', '', (string) $applicantNik);
                if (strlen($nikDigits) === 16 && str_contains($text, $nikDigits)) {
                    $matched = true;
                }

                if (! $matched && ! empty($applicantName)) {
                    $tokens = array_values(array_filter(
                        preg_split('/\s+/', strtolower(trim($applicantName))) ?: [],
                        static fn ($t) => mb_strlen($t) >= 3
                    ));
                    if (! empty($tokens)) {
                        $hits = 0;
                        foreach ($tokens as $tok) {
                            if (str_contains($text, $tok)) {
                                $hits++;
                            }
                        }
                        $matched = $hits >= min(2, count($tokens));
                    }
                }

                $recipientMatched = $matched;
                if (! $matched && (! empty($applicantName) || strlen($nikDigits) === 16)) {
                    $warnings[] = 'Nama/NIK pemohon pada tiket tidak terbaca di dalam teks PDF yang diunggah — mohon pastikan tidak salah unggah berkas warga lain.';
                }
            }
        }

        return [
            'warnings' => $warnings,
            'signature_ok' => $signatureOk,
            'recipient_matched' => $recipientMatched,
        ];
    }

    /**
     * Inspect embedded cryptographic PDF signatures (e.g. BSrE / TTE SIAK) using poppler's pdfsig.
     *
     * @return array{checked: bool, has_signature: bool, signature_count: int, modified_after_signing: bool, signers: array<int, string>, summary: string}
     */
    public function extractPdfSignature(string $path): array
    {
        $default = [
            'checked' => false,
            'has_signature' => false,
            'signature_count' => 0,
            'modified_after_signing' => false,
            'signers' => [],
            'summary' => 'Pemeriksaan tanda tangan digital PDF tidak tersedia.',
        ];

        if (! function_exists('exec')) {
            return $default;
        }

        $output = [];
        $code = 1;
        @exec('pdfsig -nocert '.escapeshellarg($path).' 2>&1', $output, $code);
        $joined = implode("\n", $output);

        if ($joined === '' || str_contains(strtolower($joined), 'not found') || str_contains(strtolower($joined), 'is not recognized')) {
            return $default;
        }

        if (str_contains(strtolower($joined), 'does not contain any signatures')) {
            return [
                'checked' => true,
                'has_signature' => false,
                'signature_count' => 0,
                'modified_after_signing' => false,
                'signers' => [],
                'summary' => 'PDF tidak memiliki tanda tangan digital tertanam (embedded signature).',
            ];
        }

        $sigCount = preg_match_all('/^Signature #\d+:/m', $joined) ?: 0;
        $signers = [];
        if (preg_match_all('/Signer Certificate Common Name:\s*(.+)$/m', $joined, $m)) {
            foreach ($m[1] as $name) {
                $clean = trim($name);
                if ($clean !== '' && ! in_array($clean, $signers, true)) {
                    $signers[] = mb_substr($clean, 0, 120);
                }
            }
        }

        $modified = str_contains($joined, 'Signature Validation: Digest Mismatch')
            || str_contains(strtolower($joined), 'modified after signing')
            || str_contains($joined, 'Signature is Invalid');

        $summary = $sigCount > 0
            ? ($modified
                ? "Tanda tangan digital PDF ({$sigCount}) terdeteksi RUSAK / file dimodifikasi setelah ditandatangani."
                : "Terdeteksi {$sigCount} tanda tangan digital PDF utuh".(! empty($signers) ? ' ('.implode(', ', $signers).')' : '').'.')
            : 'PDF tidak memiliki tanda tangan digital tertanam.';

        return [
            'checked' => true,
            'has_signature' => $sigCount > 0,
            'signature_count' => $sigCount,
            'modified_after_signing' => $modified,
            'signers' => $signers,
            'summary' => $summary,
        ];
    }

    /**
     * Render a specific PDF page ($page, 1-indexed) as lossless PNG at given DPI using pdftoppm.
     *
     * @return array<int, string>
     */
    public function renderPdfToPng(string $pdfPath, int $page = 1, int $dpi = 180): array
    {
        if (! function_exists('exec')) {
            return [];
        }

        $tmpDir = storage_path('app/private/forensics_tmp');
        if (! is_dir($tmpDir)) {
            @mkdir($tmpDir, 0700, true);
        }

        $targetPage = max(1, min(10, $page));
        $prefix = $tmpDir.DIRECTORY_SEPARATOR.'pdf_'.bin2hex(random_bytes(8));
        $cmd = sprintf(
            'pdftoppm -png -r %d -f %d -l %d %s %s 2>/dev/null',
            max(120, min(300, $dpi)),
            $targetPage,
            $targetPage,
            escapeshellarg($pdfPath),
            escapeshellarg($prefix)
        );

        $output = [];
        $code = 1;
        @exec($cmd, $output, $code);

        if ($code !== 0) {
            Log::warning('[DocForensics] pdftoppm returned non-zero', ['code' => $code]);

            return [];
        }

        $files = glob($prefix.'*.png') ?: [];
        sort($files);

        return $files;
    }

    public function cleanupTempFiles(array $paths): void
    {
        foreach ($paths as $p) {
            if (is_string($p) && is_file($p)) {
                @unlink($p);
            }
        }
    }

    /**
     * Create a token-friendly resized JPEG copy for Cloud AI without altering the original file.
     *
     * @return array{path: string, mime: string, is_temp: bool}
     */
    public function createAiPayloadImage(string $imagePath, string $mime, int $maxDim = 1280): array
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            return ['path' => $imagePath, 'mime' => $mime, 'is_temp' => false];
        }

        $bytes = @file_get_contents($imagePath);
        if ($bytes === false || $bytes === '') {
            return ['path' => $imagePath, 'mime' => $mime, 'is_temp' => false];
        }

        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return ['path' => $imagePath, 'mime' => $mime, 'is_temp' => false];
        }

        // Apply EXIF Orientation for phone camera JPEGs (PHP GD ignores EXIF orientation by default)
        $wasRotated = false;
        if ($mime === 'image/jpeg' && function_exists('exif_read_data') && function_exists('imagerotate')) {
            $exif = @exif_read_data($imagePath);
            $orientation = (int) ($exif['Orientation'] ?? 1);
            $angle = match ($orientation) {
                3 => 180,
                6 => -90,
                8 => 90,
                default => 0,
            };
            if ($angle !== 0) {
                $rotated = @imagerotate($src, $angle, 0);
                if ($rotated) {
                    imagedestroy($src);
                    $src = $rotated;
                    $wasRotated = true;
                }
            }
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $longest = max($w, $h);

        // Already small upright JPEG -> no need to recompress
        if (! $wasRotated && $mime === 'image/jpeg' && $longest <= $maxDim && strlen($bytes) <= 450 * 1024) {
            imagedestroy($src);

            return ['path' => $imagePath, 'mime' => $mime, 'is_temp' => false];
        }

        $scale = $longest > $maxDim ? ($maxDim / $longest) : 1.0;
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $nw, $nh, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);

        $tmpDir = storage_path('app/private/forensics_tmp');
        if (! is_dir($tmpDir)) {
            @mkdir($tmpDir, 0700, true);
        }

        $outPath = $tmpDir.DIRECTORY_SEPARATOR.'ai_'.bin2hex(random_bytes(8)).'.jpg';
        $ok = @imagejpeg($dst, $outPath, 82);
        imagedestroy($dst);

        if (! $ok || ! is_file($outPath)) {
            return ['path' => $imagePath, 'mime' => $mime, 'is_temp' => false];
        }

        return ['path' => $outPath, 'mime' => 'image/jpeg', 'is_temp' => true];
    }

    /**
     * Parse PNG tEXt / iTXt metadata chunks safely without scanning compressed pixel data.
     */
    protected function extractPngTextChunks(string $path): string
    {
        $fp = @fopen($path, 'rb');
        if (! $fp) {
            return '';
        }

        try {
            $sig = fread($fp, 8);
            if ($sig !== "\x89PNG\r\n\x1a\n") {
                return '';
            }

            $texts = [];
            $chunksRead = 0;
            while (! feof($fp) && $chunksRead < 64) {
                $header = fread($fp, 8);
                if (strlen($header) < 8) {
                    break;
                }
                $unpacked = unpack('Nlen/a4type', $header);
                $len = (int) ($unpacked['len'] ?? 0);
                $type = (string) ($unpacked['type'] ?? '');
                $chunksRead++;

                if ($type === 'IEND') {
                    break;
                }

                if (in_array($type, ['tEXt', 'iTXt'], true) && $len > 0 && $len <= 65536) {
                    $data = fread($fp, $len);
                    if ($data !== false) {
                        $texts[] = str_replace("\0", ' ', $data);
                    }
                    fseek($fp, 4, SEEK_CUR); // skip CRC
                } else {
                    if ($len < 0 || $len > 50_000_000) {
                        break;
                    }
                    fseek($fp, $len + 4, SEEK_CUR);
                }
            }

            return implode(' ', $texts);
        } finally {
            fclose($fp);
        }
    }

    /**
     * @return array{high_risk: array<int, string>, utility: array<int, string>}
     */
    protected function findEditorsByTier(string $haystack): array
    {
        $lower = strtolower($haystack);
        $highRisk = [];
        $utility = [];

        foreach (self::HIGH_RISK_EDITORS as $editor) {
            if (str_contains($lower, $editor)) {
                $highRisk[] = $editor;
            }
        }
        foreach (self::UTILITY_EDITORS as $tool) {
            if (str_contains($lower, $tool)) {
                $utility[] = $tool;
            }
        }

        return [
            'high_risk' => array_values(array_unique($highRisk)),
            'utility' => array_values(array_unique($utility)),
        ];
    }
}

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
        } else {
            $metadata = $this->extractImageMetadata($absolutePath, $mime);
            $pagePaths = [$absolutePath];
            $primaryImagePath = $absolutePath;
            $primaryImageMime = $mime;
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

        return $info;
    }

    /**
     * Inspect PDF font inventory (pdffonts) and text layer (pdftotext) to spot inserted fonts or image-only PDFs.
     *
     * @return array{checked: bool, has_text_layer: bool, font_count: int, fonts_sample: array<int, string>, summary: string}
     */
    public function extractPdfStructure(string $path): array
    {
        $default = [
            'checked' => false,
            'has_text_layer' => false,
            'font_count' => 0,
            'fonts_sample' => [],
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
                }
            }
        }
        $uniqueFonts = array_values(array_unique($fonts));
        $rawText = trim(implode("\n", $textOut));
        $hasText = mb_strlen($rawText) >= 20;

        $summary = $hasText
            ? 'PDF memiliki lapisan teks vektor ('.count($uniqueFonts).' jenis font).'
            : 'PDF berupa gambar hasil scan tanpa lapisan teks vektor.';

        return [
            'checked' => true,
            'has_text_layer' => $hasText,
            'font_count' => count($uniqueFonts),
            'fonts_sample' => array_slice($uniqueFonts, 0, 8),
            'summary' => $summary,
        ];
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

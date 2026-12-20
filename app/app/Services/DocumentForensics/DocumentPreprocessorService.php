<?php

namespace App\Services\DocumentForensics;

use App\Services\DocumentScreeningService;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class DocumentPreprocessorService
{
    private const SUSPICIOUS_EDITORS = [
        'photoshop', 'adobe photoshop', 'canva', 'coreldraw', 'corel', 'ilovepdf',
        'gimp', 'inkscape', 'picsart', 'pixellab', 'snapseed', 'lightroom',
        'paint.net', 'sejda', 'pdfescape', 'smallpdf', 'foxit phantom',
        'nitro pdf', 'wondershare', 'pdfeditor', 'camscanner mod',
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
    public function prepare(string $absolutePath, string $mime, ?string $inputNik = null): array
    {
        if (! is_file($absolutePath)) {
            throw new RuntimeException('File dokumen tidak ditemukan untuk pra-pemrosesan.');
        }

        $isPdf = ($mime === 'application/pdf');
        $tempFiles = [];
        $pagePaths = [];

        if ($isPdf) {
            $metadata = $this->extractPdfMetadata($absolutePath);
            $rendered = $this->renderPdfToPng($absolutePath, 2, 200);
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

        $nikCheck = $this->screeningService->validateNikStructure($inputNik);

        return [
            'mime' => $mime,
            'is_pdf' => $isPdf,
            'primary_image_path' => $primaryImagePath,
            'primary_image_mime' => $primaryImageMime,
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
                    $matched = $this->findSuspiciousEditors($software);
                    if (! empty($matched)) {
                        $info['suspicious_software_detected'] = true;
                        $info['matched_editors'] = $matched;
                        $info['notes'][] = 'EXIF Software menunjukkan jejak aplikasi pengedit: '.implode(', ', $matched).'.';
                    }
                }
            } else {
                $info['notes'][] = 'EXIF kamera tidak ditemukan (wajar jika dikirim lewat WhatsApp/kompresi media sosial).';
            }
        } else {
            $info['notes'][] = 'Format gambar tidak membawa metadata EXIF kamera lengkap.';
        }

        // Light PNG tEXt/Software scan without heavy parsers
        if ($mime === 'image/png') {
            $head = @file_get_contents($path, false, null, 0, 65536) ?: '';
            $matched = $this->findSuspiciousEditors($head);
            if (! empty($matched)) {
                $info['suspicious_software_detected'] = true;
                $info['matched_editors'] = $matched;
                $info['notes'][] = 'Header PNG mengandung jejak software pengedit: '.implode(', ', $matched).'.';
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
            $matched = $this->findSuspiciousEditors($combined);
            if (! empty($matched)) {
                $info['suspicious_software_detected'] = true;
                $info['matched_editors'] = $matched;
                $info['notes'][] = 'Metadata PDF (Producer/Creator) mengandung jejak pengedit: '.implode(', ', $matched).'.';
            }

            if (! empty($info['creation_date']) && ! empty($info['mod_date']) && $info['creation_date'] !== $info['mod_date']) {
                $info['notes'][] = 'Tanggal modifikasi PDF (ModDate) berbeda dari tanggal pembuatan (CreationDate) — perlu dicek apakah pernah diedit ulang.';
            }
        } else {
            $info['notes'][] = 'pdfinfo tidak tersedia atau file PDF tidak memiliki metadata terbaca.';
        }

        return $info;
    }

    /**
     * Render up to $maxPages PDF pages as lossless PNG at 200 DPI using pdftoppm.
     *
     * @return array<int, string>
     */
    public function renderPdfToPng(string $pdfPath, int $maxPages = 2, int $dpi = 200): array
    {
        if (! function_exists('exec')) {
            return [];
        }

        $tmpDir = storage_path('app/private/forensics_tmp');
        if (! is_dir($tmpDir)) {
            @mkdir($tmpDir, 0700, true);
        }

        $prefix = $tmpDir.DIRECTORY_SEPARATOR.'pdf_'.bin2hex(random_bytes(8));
        $cmd = sprintf(
            'pdftoppm -png -r %d -f 1 -l %d %s %s 2>/dev/null',
            max(120, min(300, $dpi)),
            max(1, min(3, $maxPages)),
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
     * @return array<int, string>
     */
    protected function findSuspiciousEditors(string $haystack): array
    {
        $lower = strtolower($haystack);
        $hits = [];
        foreach (self::SUSPICIOUS_EDITORS as $editor) {
            if (str_contains($lower, $editor)) {
                $hits[] = $editor;
            }
        }

        return array_values(array_unique($hits));
    }
}

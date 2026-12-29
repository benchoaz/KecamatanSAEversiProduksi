<?php

namespace App\Services\DocumentForensics;

use Carbon\Carbon;

/**
 * Zero-RAM pure-PHP cross-document matching service.
 * Compares extracted fields across multiple documents belonging to the same service ticket
 * (e.g. KTP <-> KK, KK <-> Akta/SKL, KTP <-> Ijazah).
 */
class CrossDocumentMatchService
{
    /**
     * @param  array<string, mixed>  $currentExtraction
     * @param  array<int, array{id?: int|null, filename?: string|null, jenis_dokumen?: string|null, extraction: array<string, mixed>}>  $siblings
     * @return array{
     *   checked: bool,
     *   compared_count: int,
     *   has_mismatch: bool,
     *   matches: array<int, string>,
     *   mismatches: array<int, string>,
     *   notes: array<int, string>,
     *   summary: string
     * }
     */
    public function compare(array $currentExtraction, array $siblings): array
    {
        if (empty($siblings)) {
            return [
                'checked' => false,
                'compared_count' => 0,
                'has_mismatch' => false,
                'matches' => [],
                'mismatches' => [],
                'notes' => [],
                'summary' => 'Tidak ada dokumen pembanding pada tiket layanan yang sama.',
            ];
        }

        $matches = [];
        $mismatches = [];
        $notes = [];
        $comparedCount = 0;

        $curType = strtolower(trim((string) ($currentExtraction['jenis_dokumen'] ?? 'dokumen')));
        $curNoKkHash = $this->cleanHash($currentExtraction['no_kk_hash'] ?? null);
        $curNoKk = $this->cleanUnmaskedDigits($currentExtraction['no_kk'] ?? null, 16);
        $curNikHash = $this->cleanHash($currentExtraction['nik_hash'] ?? null);
        $curNik = $this->cleanUnmaskedDigits($currentExtraction['nik'] ?? null, 16);
        $curName = $this->normalizeName($currentExtraction['nama_lengkap'] ?? $currentExtraction['nama'] ?? null);
        $curDob = $this->parseDate($currentExtraction['tanggal_lahir'] ?? null);
        $curGender = $this->normalizeGender($currentExtraction['jenis_kelamin'] ?? null);
        $curKec = $this->normalizeText($currentExtraction['kecamatan'] ?? null);

        foreach ($siblings as $sib) {
            $sibExt = is_array($sib['extraction'] ?? null) ? $sib['extraction'] : [];
            if (empty($sibExt)) {
                continue;
            }

            $sibType = strtolower(trim((string) ($sib['jenis_dokumen'] ?? ($sibExt['jenis_dokumen'] ?? 'dokumen lain'))));
            $sibLabel = $this->shortLabel($sibType, $sib['filename'] ?? null);
            $comparedCount++;

            // 1. No. KK exact match (KTP/KK/Akta/SKL) — Zero-PII hash preferred, unmasked digits fallback
            $sibNoKkHash = $this->cleanHash($sibExt['no_kk_hash'] ?? null);
            $sibNoKk = $this->cleanUnmaskedDigits($sibExt['no_kk'] ?? null, 16);
            if ($curNoKkHash !== null && $sibNoKkHash !== null) {
                if (hash_equals($curNoKkHash, $sibNoKkHash)) {
                    $matches[] = "No. KK cocok dengan {$sibLabel}.";
                } else {
                    $mismatches[] = "No. KK BERBEDA dengan {$sibLabel} — pastikan tidak ada perbedaan KK lama/baru atau berkas tertukar.";
                }
            } elseif ($curNoKk !== null && $sibNoKk !== null) {
                if ($curNoKk === $sibNoKk) {
                    $matches[] = "No. KK cocok dengan {$sibLabel}.";
                } else {
                    $mismatches[] = "No. KK BERBEDA dengan {$sibLabel} — pastikan tidak ada perbedaan KK lama/baru atau berkas tertukar.";
                }
            }

            // Determine whether both documents likely describe the same person
            // (Skip direct NIK/Name/DOB mismatch penalties when comparing e.g. KK/Akta/SKL vs parent's KTP)
            $isDifferentSubjectPair = $this->isLikelyDifferentSubject($curType, $sibType);

            $sibNikHash = $this->cleanHash($sibExt['nik_hash'] ?? null);
            $sibNik = $this->cleanUnmaskedDigits($sibExt['nik'] ?? null, 16);
            $sibName = $this->normalizeName($sibExt['nama_lengkap'] ?? $sibExt['nama'] ?? null);
            $sibDob = $this->parseDate($sibExt['tanggal_lahir'] ?? null);
            $sibGender = $this->normalizeGender($sibExt['jenis_kelamin'] ?? null);
            $sibKec = $this->normalizeText($sibExt['kecamatan'] ?? null);

            // 2. NIK exact match (when same subject; Zero-PII hash preferred, unmasked digits fallback)
            if (! $isDifferentSubjectPair) {
                if ($curNikHash !== null && $sibNikHash !== null) {
                    if (hash_equals($curNikHash, $sibNikHash)) {
                        $matches[] = "NIK cocok dengan {$sibLabel}.";
                    } else {
                        $mismatches[] = "NIK BERBEDA dengan {$sibLabel} — periksa apakah dokumen milik orang berbeda atau ada salah ketik/OCR.";
                    }
                } elseif ($curNik !== null && $sibNik !== null) {
                    if ($curNik === $sibNik) {
                        $matches[] = "NIK cocok dengan {$sibLabel}.";
                    } else {
                        $mismatches[] = "NIK BERBEDA dengan {$sibLabel} — periksa apakah dokumen milik orang berbeda atau ada salah ketik/OCR.";
                    }
                }
            }

            // 3. Name fuzzy match (only when both names exist and same subject)
            if (! $isDifferentSubjectPair && $curName !== '' && $sibName !== '') {
                $similarity = $this->nameSimilarity($curName, $sibName);
                if ($similarity >= 85.0) {
                    $matches[] = "Nama cocok dengan {$sibLabel} (kemiripan ".round($similarity).'%).';
                } elseif ($similarity < 65.0) {
                    $mismatches[] = "Nama tampak BERBEDA dengan {$sibLabel} (kemiripan ".round($similarity).'%) — cocokkan manual.';
                } else {
                    $notes[] = "Ejaan nama sedikit berbeda dengan {$sibLabel} (kemiripan ".round($similarity).'%) — cek variasi ejaan/gelar.';
                }
            }

            // 4. Date of Birth match (when same subject)
            if (! $isDifferentSubjectPair && $curDob !== null && $sibDob !== null) {
                if ($curDob === $sibDob) {
                    $matches[] = "Tanggal lahir cocok dengan {$sibLabel}.";
                } else {
                    $mismatches[] = "Tanggal lahir BERBEDA dengan {$sibLabel} ({$curDob} vs {$sibDob}).";
                }
            }

            // 5. Gender match (when same subject)
            if (! $isDifferentSubjectPair && $curGender !== null && $sibGender !== null) {
                if ($curGender === $sibGender) {
                    $matches[] = "Jenis kelamin cocok dengan {$sibLabel}.";
                } else {
                    $mismatches[] = "Jenis kelamin BERBEDA dengan {$sibLabel}.";
                }
            }

            // 6. Kecamatan domicile note (informational only)
            if ($curKec !== '' && $sibKec !== '' && $curKec !== $sibKec) {
                $notes[] = "Kecamatan berbeda dengan {$sibLabel} ({$curKec} vs {$sibKec}) — cek apakah ada perpindahan domisili.";
            }
        }

        $matches = array_values(array_unique($matches));
        $mismatches = array_values(array_unique($mismatches));
        $notes = array_values(array_unique($notes));
        $hasMismatch = ! empty($mismatches);

        if ($comparedCount === 0) {
            return [
                'checked' => false,
                'compared_count' => 0,
                'has_mismatch' => false,
                'matches' => [],
                'mismatches' => [],
                'notes' => [],
                'summary' => 'Tidak ada data ekstraksi pembanding yang siap dicocokkan.',
            ];
        }

        if ($hasMismatch) {
            $summary = 'Terdeteksi '.count($mismatches).' perbedaan lintas dokumen dari '.$comparedCount.' berkas pembanding.';
        } elseif (! empty($matches)) {
            $summary = count($matches).' atribut cocok lintas dokumen ('.$comparedCount.' berkas pembanding).';
        } else {
            $summary = 'Sudah dibandingkan dengan '.$comparedCount.' berkas lain (tidak cukup atribut terbuka untuk cocok silang otomatis).';
        }

        return [
            'checked' => true,
            'compared_count' => $comparedCount,
            'has_mismatch' => $hasMismatch,
            'matches' => $matches,
            'mismatches' => $mismatches,
            'notes' => $notes,
            'summary' => $summary,
        ];
    }

    protected function cleanHash(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }
        $h = strtolower(trim($raw));

        return (strlen($h) === 64 && ctype_xdigit($h)) ? $h : null;
    }

    protected function cleanUnmaskedDigits(mixed $raw, int $expectedLength): ?string
    {
        $str = trim((string) $raw);
        if ($str === '' || str_contains($str, 'x') || str_contains($str, 'X') || str_contains($str, '*')) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $str) ?? '';

        return strlen($digits) === $expectedLength ? $digits : null;
    }

    protected function normalizeName(mixed $raw): string
    {
        $s = strtoupper(trim((string) $raw));
        if ($s === '') {
            return '';
        }
        $s = preg_replace('/[^A-Z\s]/', ' ', $s) ?? '';
        $s = preg_replace('/\s+/', ' ', $s) ?? '';

        return trim($s);
    }

    protected function normalizeText(mixed $raw): string
    {
        $s = strtoupper(trim((string) $raw));
        if ($s === '') {
            return '';
        }
        $s = preg_replace('/^(KEC\.?|KECAMATAN)\s+/i', '', $s) ?? $s;
        $s = preg_replace('/\s+/', ' ', $s) ?? '';

        return trim($s);
    }

    protected function normalizeGender(mixed $raw): ?string
    {
        $s = strtolower(trim((string) $raw));
        if ($s === '') {
            return null;
        }
        if (str_contains($s, 'perempuan') || str_contains($s, 'wanita') || $s === 'p') {
            return 'P';
        }
        if (str_contains($s, 'laki') || str_contains($s, 'pria') || $s === 'l') {
            return 'L';
        }

        return null;
    }

    protected function parseDate(mixed $raw): ?string
    {
        $s = trim((string) $raw);
        if ($s === '') {
            return null;
        }

        if (preg_match('/(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})/', $s, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = (int) $m[3];
            if (checkdate($mo, $d, $y)) {
                return Carbon::createFromDate($y, $mo, $d)->format('Y-m-d');
            }
        }

        if (preg_match('/(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})/', $s, $m)) {
            $y = (int) $m[1];
            $mo = (int) $m[2];
            $d = (int) $m[3];
            if (checkdate($mo, $d, $y)) {
                return Carbon::createFromDate($y, $mo, $d)->format('Y-m-d');
            }
        }

        $months = [
            'januari' => 1, 'jan' => 1,
            'februari' => 2, 'pebruari' => 2, 'feb' => 2,
            'maret' => 3, 'mar' => 3,
            'april' => 4, 'apr' => 4,
            'mei' => 5,
            'juni' => 6, 'jun' => 6,
            'juli' => 7, 'jul' => 7,
            'agustus' => 8, 'agu' => 8, 'agt' => 8,
            'september' => 9, 'sep' => 9,
            'oktober' => 10, 'okt' => 10,
            'november' => 11, 'nopember' => 11, 'nov' => 11, 'nop' => 11,
            'desember' => 12, 'des' => 12,
        ];
        if (preg_match('/(\d{1,2})\s+([a-zA-Z]+)\s+(\d{4})/', $s, $m)) {
            $d = (int) $m[1];
            $moKey = strtolower($m[2]);
            $y = (int) $m[3];
            if (isset($months[$moKey]) && checkdate($months[$moKey], $d, $y)) {
                return Carbon::createFromDate($y, $months[$moKey], $d)->format('Y-m-d');
            }
        }

        return null;
    }

    protected function nameSimilarity(string $a, string $b): float
    {
        if ($a === $b) {
            return 100.0;
        }
        $percent = 0.0;
        similar_text($a, $b, $percent);

        $tokensA = array_values(array_filter(explode(' ', $a), static fn ($t) => strlen($t) >= 2));
        $tokensB = array_values(array_filter(explode(' ', $b), static fn ($t) => strlen($t) >= 2));
        if (! empty($tokensA) && ! empty($tokensB)) {
            $common = count(array_intersect($tokensA, $tokensB));
            $tokenScore = ($common / min(count($tokensA), count($tokensB))) * 100.0;
            // If all tokens of the shorter name appear in the longer name (e.g. abbreviated middle name), reward it
            $percent = max($percent, $tokenScore * 0.9);
        }

        return min(100.0, max(0.0, $percent));
    }

    protected function isLikelyDifferentSubject(string $typeA, string $typeB): bool
    {
        $childDocs = ['akta kelahiran', 'surat keterangan lahir', 'skl'];
        $parentDocs = ['buku nikah', 'akta perkawinan'];

        $aIsChild = $this->containsAny($typeA, $childDocs);
        $bIsChild = $this->containsAny($typeB, $childDocs);
        $aIsParent = $this->containsAny($typeA, $parentDocs) || str_contains($typeA, 'kartu keluarga');
        $bIsParent = $this->containsAny($typeB, $parentDocs) || str_contains($typeB, 'kartu keluarga');

        if (($aIsChild && $bIsParent) || ($bIsChild && $aIsParent)) {
            return true;
        }

        // KTP vs KK often compares applicant vs head of household name
        if ((str_contains($typeA, 'ktp') && str_contains($typeB, 'keluarga'))
            || (str_contains($typeB, 'ktp') && str_contains($typeA, 'keluarga'))) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<int, string>  $needles
     */
    protected function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $n) {
            if (str_contains($haystack, $n)) {
                return true;
            }
        }

        return false;
    }

    protected function shortLabel(string $type, ?string $filename): string
    {
        $clean = trim($type);
        if ($clean !== '' && $clean !== 'dokumen lain') {
            return ucwords($clean);
        }

        return $filename ? mb_substr($filename, 0, 32) : 'dokumen lain';
    }
}

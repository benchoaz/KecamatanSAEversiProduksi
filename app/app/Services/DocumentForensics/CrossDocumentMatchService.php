<?php

namespace App\Services\DocumentForensics;

use App\Models\DocumentScreening;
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

            // 1b. KK Anggota Keluarga vs Individual Document (KTP-el, Ijazah, Akta, Surat Pindah, Surat Kematian, dll.)
            $curIsKk = str_contains($curType, 'keluarga');
            $sibIsKk = str_contains($sibType, 'keluarga');
            if ($curIsKk !== $sibIsKk) {
                $kkExt = $curIsKk ? $currentExtraction : $sibExt;
                $indExt = $curIsKk ? $sibExt : $currentExtraction;
                $kkLabel = $curIsKk ? $this->shortLabel($curType, null) : $sibLabel;
                $indLabel = $curIsKk ? $sibLabel : $this->shortLabel($curType, null);
                $this->compareKkMembersWithIndividual($kkExt, $indExt, $kkLabel, $indLabel, $matches, $mismatches, $notes);
            }

            // 1c. Parent-Child relation (Nama Ayah/Ibu pada SKL/Akta/Ijazah vs KK / Buku Nikah)
            $this->compareParentChildNames($curType, $currentExtraction, $sibType, $sibExt, $sibLabel, $matches, $mismatches, $notes);

            // 1d. Cross-Document Chronology (Tgl Lahir Anak vs Tgl Nikah; Tgl Kematian vs Tgl Lahir)
            $this->compareCrossDocumentChronology($curType, $currentExtraction, $sibType, $sibExt, $sibLabel, $matches, $mismatches, $notes);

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

    /**
     * General-purpose multi-document bundle consistency analysis for any service application
     * (KK Baru, Tambah Anak, Rekom Nikah, Akta Kelahiran/Kematian, Pindah Domisili, Perubahan Data, dll.).
     *
     * @param  array<int, array{id?: int|null, filename?: string|null, jenis_dokumen?: string|null, status_final?: string|null, skor?: int|null, extraction: array<string, mixed>}>  $documents
     * @return array{
     *   checked: bool,
     *   status: string,
     *   documents_count: int,
     *   mismatches: array<int, string>,
     *   matches: array<int, string>,
     *   notes: array<int, string>,
     *   documents: array<int, array<string, mixed>>,
     *   summary: string
     * }
     */
    public function analyzeBundle(array $documents): array
    {
        $validDocs = array_values(array_filter($documents, static fn ($d) => is_array($d['extraction'] ?? null) && ! empty($d['extraction'])));
        $count = count($validDocs);

        if ($count < 2) {
            return [
                'checked' => false,
                'status' => 'konsisten',
                'documents_count' => $count,
                'mismatches' => [],
                'matches' => [],
                'notes' => [],
                'documents' => $this->summarizeBundleDocuments($validDocs),
                'summary' => 'Minimal 2 dokumen yang sudah diaudit diperlukan untuk perbandingan lintas dokumen.',
            ];
        }

        $allMatches = [];
        $allMismatches = [];
        $allNotes = [];

        for ($i = 0; $i < $count; $i++) {
            $docA = $validDocs[$i];
            $labelA = $this->shortLabel((string) ($docA['jenis_dokumen'] ?? ($docA['extraction']['jenis_dokumen'] ?? '')), $docA['filename'] ?? null);
            $rest = array_slice($validDocs, $i + 1);
            if (empty($rest)) {
                continue;
            }
            $pairRes = $this->compare($docA['extraction'], $rest);
            foreach ($pairRes['mismatches'] as $mm) {
                $allMismatches[] = "[{$labelA}] {$mm}";
            }
            foreach ($pairRes['matches'] as $m) {
                $allMatches[] = "[{$labelA}] {$m}";
            }
            foreach ($pairRes['notes'] as $n) {
                $allNotes[] = "[{$labelA}] {$n}";
            }
        }

        $allMismatches = array_values(array_unique($allMismatches));
        $allMatches = array_values(array_unique($allMatches));
        $allNotes = array_values(array_unique($allNotes));

        $status = ! empty($allMismatches)
            ? 'tidak_konsisten'
            : (! empty($allNotes) ? 'perlu_cek' : 'konsisten');

        if (! empty($allMismatches)) {
            $summary = 'Terdeteksi '.count($allMismatches).' ketidakkonsistenan antar-dokumen dari '.$count.' berkas syarat — wajib diperiksa petugas sebelum memproses layanan.';
        } elseif (! empty($allMatches)) {
            $summary = 'Data antar-dokumen konsisten ('.count($allMatches).' kecocokan ditemukan dari '.$count.' berkas syarat).';
        } else {
            $summary = $count.' berkas telah dibandingkan; tidak ditemukan bentrok data otomatis (tetap cocokkan fisik & sumber).';
        }

        return [
            'checked' => true,
            'status' => $status,
            'documents_count' => $count,
            'mismatches' => $allMismatches,
            'matches' => $allMatches,
            'notes' => $allNotes,
            'documents' => $this->summarizeBundleDocuments($validDocs),
            'summary' => $summary,
        ];
    }

    /**
     * Convenience helper for Eloquent Collection / iterable of DocumentScreening models.
     * Deduplicates by attachment_id (keeps latest screening per attachment) when present.
     *
     * @param  iterable<int, DocumentScreening>  $screenings
     * @return array<string, mixed>
     */
    public function analyzeScreenings(iterable $screenings): array
    {
        $byKey = [];
        foreach ($screenings as $scr) {
            if (! is_array($scr->ekstraksi_json) || empty($scr->ekstraksi_json)) {
                continue;
            }
            $dedupeKey = $scr->attachment_id ? 'att_'.$scr->attachment_id : 'scr_'.$scr->id;
            $existing = $byKey[$dedupeKey] ?? null;
            if ($existing === null || (int) $scr->id > (int) ($existing['id'] ?? 0)) {
                $byKey[$dedupeKey] = [
                    'id' => $scr->id,
                    'filename' => $scr->original_filename,
                    'jenis_dokumen' => $scr->jenis_dokumen ?: ($scr->ekstraksi_json['jenis_dokumen'] ?? null),
                    'status_final' => $scr->status_final,
                    'skor' => $scr->skor,
                    'extraction' => $scr->ekstraksi_json,
                ];
            }
        }

        return $this->analyzeBundle(array_values($byKey));
    }

    /**
     * @param  array<int, array<string, mixed>>  $docs
     * @return array<int, array<string, mixed>>
     */
    protected function summarizeBundleDocuments(array $docs): array
    {
        return array_map(static function (array $d): array {
            $ext = is_array($d['extraction'] ?? null) ? $d['extraction'] : [];

            return [
                'id' => $d['id'] ?? null,
                'filename' => $d['filename'] ?? null,
                'jenis_dokumen' => $d['jenis_dokumen'] ?? ($ext['jenis_dokumen'] ?? 'Dokumen'),
                'status_final' => $d['status_final'] ?? null,
                'skor' => $d['skor'] ?? null,
                'nama_lengkap' => $ext['nama_lengkap'] ?? null,
                'tanggal_lahir' => $ext['tanggal_lahir'] ?? null,
                'tanggal_peristiwa' => $ext['tanggal_peristiwa'] ?? null,
                'nama_ayah' => $ext['nama_ayah'] ?? null,
                'nama_ibu' => $ext['nama_ibu'] ?? null,
                'anggota_count' => is_array($ext['anggota_keluarga'] ?? null) ? count($ext['anggota_keluarga']) : 0,
            ];
        }, $docs);
    }

    /**
     * Compare KK family member list (anggota_keluarga) against an individual document (KTP-el, Ijazah, Akta, Surat Kematian, dll.).
     */
    protected function compareKkMembersWithIndividual(
        array $kkExt,
        array $indExt,
        string $kkLabel,
        string $indLabel,
        array &$matches,
        array &$mismatches,
        array &$notes
    ): void {
        $members = is_array($kkExt['anggota_keluarga'] ?? null) ? $kkExt['anggota_keluarga'] : [];
        if (empty($members)) {
            return;
        }

        $indType = strtolower(trim((string) ($indExt['jenis_dokumen'] ?? '')));
        if ($this->containsAny($indType, ['keterangan lahir', 'skl'])) {
            return; // Newborn on SKL is not yet in KK
        }

        $indNikHash = $this->cleanHash($indExt['nik_hash'] ?? null);
        $indName = $this->normalizeName($indExt['nama_lengkap'] ?? $indExt['nama'] ?? null);
        $indDob = $this->parseDate($indExt['tanggal_lahir'] ?? null);
        $indGender = $this->normalizeGender($indExt['jenis_kelamin'] ?? null);

        if ($indNikHash === null && $indName === '') {
            return;
        }

        $matchedMember = null;
        $matchedBy = null;
        $bestSim = 0.0;

        foreach ($members as $m) {
            if (! is_array($m)) {
                continue;
            }
            $mNikHash = $this->cleanHash($m['nik_hash'] ?? null);
            $mName = $this->normalizeName($m['nama'] ?? null);

            if ($indNikHash !== null && $mNikHash !== null && hash_equals($indNikHash, $mNikHash)) {
                $matchedMember = $m;
                $matchedBy = 'nik';
                break;
            }

            if ($indName !== '' && $mName !== '') {
                $sim = $this->nameSimilarity($indName, $mName);
                if ($sim >= 75.0 && $sim > $bestSim) {
                    $bestSim = $sim;
                    $matchedMember = $m;
                    $matchedBy = 'name';
                }
            }
        }

        if ($matchedMember === null) {
            if ($indName !== '') {
                $notes[] = "Nama pada {$indLabel} tidak ditemukan dalam daftar anggota {$kkLabel} (wajar bila sedang mengurus pindah masuk / KK baru, namun wajib dicek petugas).";
            }

            return;
        }

        $mName = $this->normalizeName($matchedMember['nama'] ?? null);
        $mNikHash = $this->cleanHash($matchedMember['nik_hash'] ?? null);
        $mDob = $this->parseDate($matchedMember['tanggal_lahir'] ?? null);
        $mGender = $this->normalizeGender($matchedMember['jenis_kelamin'] ?? null);

        if ($matchedBy === 'nik') {
            $matches[] = "NIK pada {$indLabel} cocok dengan anggota di {$kkLabel}.";
            if ($indName !== '' && $mName !== '') {
                $sim = $this->nameSimilarity($indName, $mName);
                if ($sim < 65.0) {
                    $mismatches[] = "NIK pada {$indLabel} cocok dengan anggota {$kkLabel}, tetapi NAMA BERBEDA ({$indName} vs {$mName}) — indikasi kuat penggantian nama / berkas tidak sinkron.";
                } elseif ($sim >= 85.0) {
                    $matches[] = "Nama pada {$indLabel} cocok dengan daftar anggota {$kkLabel}.";
                }
            }
        } else {
            $matches[] = "Nama pada {$indLabel} ditemukan di daftar anggota {$kkLabel} (kemiripan ".round($bestSim).'%).';
            if ($indNikHash !== null && $mNikHash !== null && ! hash_equals($indNikHash, $mNikHash)) {
                $mismatches[] = "Nama pada {$indLabel} cocok dengan anggota {$kkLabel}, tetapi NIK BERBEDA — wajib cocokkan di SIAK.";
            }
        }

        if ($indDob !== null && $mDob !== null) {
            if ($indDob === $mDob) {
                $matches[] = "Tanggal lahir pada {$indLabel} cocok dengan daftar anggota {$kkLabel}.";
            } else {
                $mismatches[] = "Tanggal lahir pada {$indLabel} ({$indDob}) BERBEDA dengan daftar anggota {$kkLabel} ({$mDob}).";
            }
        }

        if ($indGender !== null && $mGender !== null && $indGender !== $mGender) {
            $mismatches[] = "Jenis kelamin pada {$indLabel} BERBEDA dengan daftar anggota {$kkLabel}.";
        }
    }

    /**
     * Compare parent names (nama_ayah / nama_ibu) on child/student docs (SKL, Akta Kelahiran, Ijazah)
     * against parent names on KK (anggota_keluarga / nama_lengkap) or Buku Nikah (nama_lengkap & nama_pasangan).
     */
    protected function compareParentChildNames(
        string $typeA,
        array $extA,
        string $typeB,
        array $extB,
        string $labelB,
        array &$matches,
        array &$mismatches,
        array &$notes
    ): void {
        $childDocTypes = ['keterangan lahir', 'skl', 'akta kelahiran', 'ijazah'];
        $parentDocTypes = ['keluarga', 'buku nikah', 'surat nikah', 'akta nikah', 'akta perkawinan'];

        $aIsChild = $this->containsAny($typeA, $childDocTypes);
        $bIsParent = $this->containsAny($typeB, $parentDocTypes);
        $bIsChild = $this->containsAny($typeB, $childDocTypes);
        $aIsParent = $this->containsAny($typeA, $parentDocTypes);

        if ($aIsChild && $bIsParent) {
            $childExt = $extA;
            $parentExt = $extB;
            $childLbl = $this->shortLabel($typeA, null);
            $parentLbl = $labelB;
        } elseif ($bIsChild && $aIsParent) {
            $childExt = $extB;
            $parentExt = $extA;
            $childLbl = $labelB;
            $parentLbl = $this->shortLabel($typeA, null);
        } else {
            return;
        }

        $father = $this->normalizeName($childExt['nama_ayah'] ?? null);
        $mother = $this->normalizeName($childExt['nama_ibu'] ?? null);
        if ($father === '' && $mother === '') {
            return;
        }

        $parentPool = [];
        foreach (['nama_lengkap', 'nama', 'nama_pasangan', 'nama_ayah', 'nama_ibu'] as $k) {
            $n = $this->normalizeName($parentExt[$k] ?? null);
            if ($n !== '') {
                $parentPool[] = $n;
            }
        }
        if (is_array($parentExt['anggota_keluarga'] ?? null)) {
            foreach ($parentExt['anggota_keluarga'] as $m) {
                $n = $this->normalizeName(is_array($m) ? ($m['nama'] ?? null) : null);
                if ($n !== '') {
                    $parentPool[] = $n;
                }
            }
        }
        $parentPool = array_values(array_unique($parentPool));
        if (empty($parentPool)) {
            return;
        }

        foreach (['Ayah' => $father, 'Ibu' => $mother] as $role => $pName) {
            if ($pName === '') {
                continue;
            }
            $best = 0.0;
            foreach ($parentPool as $cand) {
                $best = max($best, $this->nameSimilarity($pName, $cand));
            }
            if ($best >= 80.0) {
                $matches[] = "Nama {$role} pada {$childLbl} cocok dengan {$parentLbl} (kemiripan ".round($best).'%).';
            } elseif ($best < 60.0) {
                $mismatches[] = "Nama {$role} pada {$childLbl} ({$pName}) TIDAK cocok dengan nama orang tua/pasangan di {$parentLbl} — wajib periksa kesesuaian berkas.";
            } else {
                $notes[] = "Ejaan Nama {$role} pada {$childLbl} sedikit berbeda dengan {$parentLbl} (kemiripan ".round($best).'%).';
            }
        }
    }

    /**
     * Cross-document event chronology:
     * - Child DOB (SKL / Akta Kelahiran) vs Marriage Date (Buku Nikah)
     * - Death Date (Surat/Akta Kematian) vs DOB (KTP-el / KK)
     */
    protected function compareCrossDocumentChronology(
        string $typeA,
        array $extA,
        string $typeB,
        array $extB,
        string $labelB,
        array &$matches,
        array &$mismatches,
        array &$notes
    ): void {
        $childTypes = ['keterangan lahir', 'skl', 'akta kelahiran'];
        $marriageTypes = ['buku nikah', 'surat nikah', 'akta nikah', 'akta perkawinan'];

        $aIsChild = $this->containsAny($typeA, $childTypes);
        $bIsMarriage = $this->containsAny($typeB, $marriageTypes);
        $bIsChild = $this->containsAny($typeB, $childTypes);
        $aIsMarriage = $this->containsAny($typeA, $marriageTypes);

        if (($aIsChild && $bIsMarriage) || ($bIsChild && $aIsMarriage)) {
            $childDob = $this->parseDate(($aIsChild ? $extA : $extB)['tanggal_lahir'] ?? null);
            $marExt = $aIsMarriage ? $extA : $extB;
            $marDate = $this->parseDate($marExt['tanggal_peristiwa'] ?? ($marExt['tanggal_terbit'] ?? null));
            if ($childDob !== null && $marDate !== null) {
                if ($childDob < $marDate) {
                    $notes[] = "Tanggal lahir anak ({$childDob}) lebih awal dari tanggal akad nikah pada {$labelB} ({$marDate}) — pastikan keaslian tanggal nikah / status pencatatan anak.";
                } else {
                    $matches[] = "Kronologi tanggal lahir anak ({$childDob}) konsisten sesudah tanggal nikah ({$marDate}).";
                }
            }
        }

        $aIsDeath = str_contains($typeA, 'kematian');
        $bIsDeath = str_contains($typeB, 'kematian');
        if ($aIsDeath !== $bIsDeath) {
            $deathExt = $aIsDeath ? $extA : $extB;
            $otherExt = $aIsDeath ? $extB : $extA;
            $deathDate = $this->parseDate($deathExt['tanggal_peristiwa'] ?? ($deathExt['tanggal_terbit'] ?? null));
            $otherDob = $this->parseDate($otherExt['tanggal_lahir'] ?? null);
            if ($deathDate !== null && $otherDob !== null && $deathDate < $otherDob) {
                $mismatches[] = "Tanggal kematian ({$deathDate}) lebih awal dari tanggal lahir pada {$labelB} ({$otherDob}) — indikasi kuat kejanggalan tanggal.";
            }
        }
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

<?php

namespace App\Services\WhatsApp;

use App\Contracts\WaBotFlowInterface;
use App\Models\Agenda;
use App\Models\AiTrustedNumber;
use App\Models\WhatsappSession;
use App\Services\Agenda\AgendaCommandService;
use App\Services\Agenda\AgendaScheduleService;

/**
 * Menangani:
 * 1. Mode panduan terstruktur admin untuk `#agenda tambah` (4 langkah + konfirmasi YA/BATAL)
 * 2. Pertanyaan deterministik warga mengenai Info & Agenda Hari Ini (Zero-PII)
 */
class AgendaBotHandler implements WaBotFlowInterface
{
    public const STATE_TITLE = 'AGENDA_WIZARD_TITLE';

    public const STATE_DATETIME = 'AGENDA_WIZARD_DATETIME';

    public const STATE_LOCATION = 'AGENDA_WIZARD_LOCATION';

    public const STATE_VISIBILITY = 'AGENDA_WIZARD_VISIBILITY';

    public const STATE_CONFIRM = 'AGENDA_WIZARD_CONFIRM';

    public function __construct(
        protected AgendaScheduleService $scheduleService,
        protected AgendaCommandService $commandService
    ) {}

    public function tryHandle(string $phone, string $message, ?string $mediaInput = null): ?array
    {
        $trimmed = trim($message);
        if ($trimmed === '') {
            return null;
        }

        $session = WhatsappSession::where('phone', $phone)->first();
        $activeWizardStates = [
            self::STATE_TITLE,
            self::STATE_DATETIME,
            self::STATE_LOCATION,
            self::STATE_VISIBILITY,
            self::STATE_CONFIRM,
        ];

        // 1. Lanjutkan sesi panduan #agenda tambah admin
        if ($session && in_array($session->state, $activeWizardStates, true)) {
            return $this->handleWizardStep($phone, $trimmed, $session);
        }

        // 2. Mulai wizard panduan bila admin mengetik "#agenda tambah" tanpa argumen
        if (preg_match('/^[#\/]agenda\s+tambah$/iu', $trimmed)) {
            $trusted = AiTrustedNumber::findActiveByPhone($phone);
            if (! $trusted || ! $this->hasAgendaScope($trusted)) {
                return null;
            }
            if (! $trusted->canExecuteMutation()) {
                return [
                    'success' => false,
                    'intent' => 'agenda_wizard_unlinked',
                    'reply' => 'Akses ditolak: nomor WA Anda belum ditautkan ke akun pengguna aktif di Dashboard.',
                    'state_update' => null,
                ];
            }

            $session = $session ?? WhatsappSession::getOrCreate($phone);
            $session->updateState(self::STATE_TITLE, ['draft' => []]);

            return [
                'success' => true,
                'intent' => 'agenda_wizard_start',
                'reply' => "*TAMBAH AGENDA (MODE PANDUAN — 4 LANGKAH)*\nKetik *BATAL* kapan saja untuk berhenti.\n\n(1/4) Apa *Judul Kegiatan* agenda tersebut?\nContoh: Rapat Koordinasi Kepala Desa",
                'state_update' => self::STATE_TITLE,
            ];
        }

        // 3. Pertanyaan deterministik warga mengenai Info & Agenda Hari Ini (Zero-PII)
        if ($this->scheduleService->isPublicAgendaQuery($trimmed)) {
            return [
                'success' => true,
                'intent' => 'public_agenda_lookup',
                'reply' => $this->scheduleService->getDeterministicPublicReply($trimmed, 'whatsapp'),
                'state_update' => null,
            ];
        }

        return null;
    }

    protected function handleWizardStep(string $phone, string $message, WhatsappSession $session): array
    {
        $trusted = AiTrustedNumber::findActiveByPhone($phone);
        if (! $trusted || ! $trusted->canExecuteMutation()) {
            $session->clear();

            return [
                'success' => false,
                'intent' => 'agenda_wizard_denied',
                'reply' => 'Akses nomor petugas tidak aktif. Sesi tambah agenda dibatalkan.',
                'state_update' => null,
            ];
        }

        if (app(CancelIntentDetector::class)->isCancel($message, 'Wizard tambah agenda admin', ['allow_simple_no' => $session->state === self::STATE_CONFIRM])) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'agenda_wizard_cancelled',
                'reply' => 'Penambahan agenda dibatalkan.',
                'state_update' => null,
            ];
        }

        $data = is_array($session->temp_data) ? $session->temp_data : [];
        $draft = is_array($data['draft'] ?? null) ? $data['draft'] : [];

        if ($session->state === self::STATE_TITLE) {
            if (mb_strlen($message) < 3) {
                return [
                    'success' => false,
                    'intent' => 'agenda_wizard_title_retry',
                    'reply' => 'Judul kegiatan terlalu pendek. Silakan tulis minimal 3 karakter (atau ketik *BATAL*).',
                    'state_update' => self::STATE_TITLE,
                ];
            }

            $draft['title'] = mb_substr($message, 0, 180);
            $session->updateState(self::STATE_DATETIME, ['draft' => $draft]);

            return [
                'success' => true,
                'intent' => 'agenda_wizard_datetime',
                'reply' => "(2/4) Kapan *Tanggal & Jam* pelaksanaannya?\nContoh: *besok 09.00-12.00* atau *15 Jan 2027 08.30*",
                'state_update' => self::STATE_DATETIME,
            ];
        }

        if ($session->state === self::STATE_DATETIME) {
            $parsed = $this->commandService->parseNaturalAgendaInput($message.' '.$draft['title']);
            if (! ($parsed['valid'] ?? false)) {
                return [
                    'success' => false,
                    'intent' => 'agenda_wizard_datetime_retry',
                    'reply' => ($parsed['error'] ?? 'Format tanggal/jam belum terbaca.')."\nContoh: *besok 09.00-12.00* atau *2027-01-15 08.00-11.00*",
                    'state_update' => self::STATE_DATETIME,
                ];
            }

            $draft['agenda_date'] = $parsed['draft']['agenda_date'];
            $draft['start_time'] = $parsed['draft']['start_time'];
            $draft['end_time'] = $parsed['draft']['end_time'];
            $draft['category'] = $parsed['draft']['category'];
            $session->updateState(self::STATE_LOCATION, ['draft' => $draft]);

            return [
                'success' => true,
                'intent' => 'agenda_wizard_location',
                'reply' => "(3/4) Di mana *Lokasi* kegiatan?\nTulis nama lokasi (sebut *Pendopo* atau *Lapangan* bila ingin otomatis mengunci jadwal fasilitas).",
                'state_update' => self::STATE_LOCATION,
            ];
        }

        if ($session->state === self::STATE_LOCATION) {
            $loc = mb_substr($message, 0, 180);
            $draft['location'] = $loc;
            $lowerLoc = mb_strtolower($loc);
            $draft['facility_slug'] = str_contains($lowerLoc, 'pendopo') || str_contains($lowerLoc, 'aula')
                ? 'aula-pendopo-kantor'
                : (str_contains($lowerLoc, 'lapangan') ? 'lapangan-kecamatan' : null);
            $draft['blocks_facility_slot'] = $draft['facility_slug'] !== null;

            $session->updateState(self::STATE_VISIBILITY, ['draft' => $draft]);

            return [
                'success' => true,
                'intent' => 'agenda_wizard_visibility',
                'reply' => "(4/4) Apakah agenda ini tampil untuk *PUBLIK*?\n1. Ya, tampil di Beranda, WA & WebChat\n2. Internal Dashboard saja\n\nBalas angka *1* atau *2*.",
                'state_update' => self::STATE_VISIBILITY,
            ];
        }

        if ($session->state === self::STATE_VISIBILITY) {
            $lower = mb_strtolower($message);
            $draft['is_public'] = ! in_array($lower, ['2', 'internal', 'tidak', 'privat'], true);

            $conflicts = $this->commandService->detectFacilityConflicts($draft);
            if ($conflicts !== []) {
                $session->clear();

                return [
                    'success' => false,
                    'intent' => 'agenda_wizard_conflict',
                    'reply' => $this->commandService->formatConflictRejection($draft, $conflicts),
                    'state_update' => null,
                ];
            }

            $session->updateState(self::STATE_CONFIRM, ['draft' => $draft]);

            return [
                'success' => true,
                'intent' => 'agenda_wizard_confirm',
                'reply' => $this->commandService->formatConfirmationPreview($draft),
                'state_update' => self::STATE_CONFIRM,
            ];
        }

        // STATE_CONFIRM
        if (in_array(mb_strtolower($message), ['ya', 'ok', 'setuju', 'lanjut'], true)) {
            $res = $this->commandService->executeCreate($draft, $trusted->user()->first(), Agenda::SOURCE_WHATSAPP);
            $session->clear();

            return [
                'success' => $res['success'],
                'intent' => 'agenda_wizard_saved',
                'reply' => $res['message'],
                'state_update' => null,
            ];
        }

        return [
            'success' => true,
            'intent' => 'agenda_wizard_confirm_reminder',
            'reply' => 'Balas *YA* untuk menyimpan agenda, atau *BATAL* untuk membatalkan.',
            'state_update' => self::STATE_CONFIRM,
        ];
    }

    public function hasAgendaScope(AiTrustedNumber $trusted): bool
    {
        if ($trusted->role === AiTrustedNumber::ROLE_SUPER_ADMIN) {
            return true;
        }

        foreach ([
            AiTrustedNumber::SCOPE_CAMAT,
            AiTrustedNumber::SCOPE_HUMAS_BERITA,
            AiTrustedNumber::SCOPE_PEMERINTAHAN,
            AiTrustedNumber::SCOPE_KESRA,
            AiTrustedNumber::SCOPE_PELAYANAN_CAPIL,
        ] as $scope) {
            if ($trusted->hasScope($scope)) {
                return true;
            }
        }

        return false;
    }
}

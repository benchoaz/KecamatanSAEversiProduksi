<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\Agenda;
use App\Services\Agenda\AgendaCommandService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class WebChatOperatorController extends Controller
{
    public const CONFIRM_TTL_SECONDS = 300;

    public function __construct(
        protected AgendaCommandService $agendaCommandService
    ) {}

    /**
     * Session-authenticated & CSRF-protected WebChat endpoint strictly for logged-in operators.
     */
    public function ask(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $this->canManageAgenda($user)) {
            return response()->json([
                'success' => false,
                'reply' => 'Akses ditolak: akun Anda tidak memiliki izin kelola agenda kecamatan.',
            ], 403);
        }

        $validated = $request->validate([
            'message' => 'required|string|min:1|max:800',
        ]);

        $message = trim($validated['message']);
        $lower = mb_strtolower($message);
        $cacheKey = 'webchat_op_agenda:'.$user->id;
        $pending = Cache::get($cacheKey);

        // 1. Handle active Level-2 confirmation in operator session
        if (is_array($pending) && ! empty($pending['action'])) {
            if (in_array($lower, ['batal', 'cancel', 'tidak', '0'], true)) {
                Cache::forget($cacheKey);

                return response()->json([
                    'success' => true,
                    'operator_mode' => true,
                    'awaiting_confirm' => false,
                    'reply' => 'Perintah agenda dibatalkan. Tidak ada data yang diubah.',
                ]);
            }

            if (in_array($lower, ['ya', 'ok', 'setuju', 'lanjut'], true)) {
                Cache::forget($cacheKey);

                if ($pending['action'] === 'create' && is_array($pending['draft'] ?? null)) {
                    $res = $this->agendaCommandService->executeCreate($pending['draft'], $user, Agenda::SOURCE_WEBCHAT);

                    return response()->json([
                        'success' => $res['success'],
                        'operator_mode' => true,
                        'awaiting_confirm' => false,
                        'reply' => $res['message'],
                    ]);
                }

                if ($pending['action'] === 'cancel' && ! empty($pending['agenda_id'])) {
                    $res = $this->agendaCommandService->executeCancel((int) $pending['agenda_id'], $user);

                    return response()->json([
                        'success' => $res['success'],
                        'operator_mode' => true,
                        'awaiting_confirm' => false,
                        'reply' => $res['message'],
                    ]);
                }
            }

            // If operator sent a new `#agenda` command while previous confirmation was open, clear stale pending
            if (! str_starts_with($message, '#') && ! str_starts_with($message, '/')) {
                return response()->json([
                    'success' => true,
                    'operator_mode' => true,
                    'awaiting_confirm' => true,
                    'reply' => 'Balas *YA* dalam 5 menit untuk menyimpan agenda, atau *BATAL* untuk membatalkan.',
                ]);
            }

            Cache::forget($cacheKey);
        }

        // 2. Parse explicit `#agenda` command
        if (! preg_match('/^[#\/]agenda(?:\s+(.*))?$/iu', $message, $m)) {
            return response()->json([
                'success' => true,
                'operator_mode' => true,
                'awaiting_confirm' => false,
                'reply' => "*MODE OPERATOR AGENDA AKTIF*\nPerintah yang tersedia:\n• #agenda — lihat daftar agenda aktif\n• #agenda hari ini / #agenda besok\n• #agenda tambah <tanggal> <jam> <judul> di <lokasi>\n• #agenda batal <ID>",
            ]);
        }

        $arg = trim((string) ($m[1] ?? ''));
        $argLower = mb_strtolower($arg);

        if ($arg === '' || in_array($argLower, ['hari ini', 'besok', 'minggu ini', 'daftar', 'list'], true)) {
            return response()->json([
                'success' => true,
                'operator_mode' => true,
                'awaiting_confirm' => false,
                'reply' => $this->agendaCommandService->formatAdminList($argLower ?: 'upcoming'),
            ]);
        }

        if (preg_match('/^(?:batal|hapus)\s+#?(?:AGD-)?(\d+)$/iu', $arg, $bm)) {
            $id = (int) $bm[1];
            $agenda = Agenda::find($id);
            if (! $agenda) {
                return response()->json([
                    'success' => false,
                    'operator_mode' => true,
                    'awaiting_confirm' => false,
                    'reply' => "Agenda *#AGD-{$id}* tidak ditemukan.",
                ]);
            }

            Cache::put($cacheKey, [
                'action' => 'cancel',
                'agenda_id' => $agenda->id,
            ], self::CONFIRM_TTL_SECONDS);

            return response()->json([
                'success' => true,
                'operator_mode' => true,
                'awaiting_confirm' => true,
                'reply' => "*KONFIRMASI BATAL AGENDA (LEVEL 2)*\n• Kode: *#AGD-{$agenda->id}*\n• Judul: *{$agenda->title}*\n• Tanggal: ".$agenda->agenda_date?->translatedFormat('d M Y')."\n\nBalas *YA* dalam 5 menit untuk membatalkan agenda ini, atau *BATAL*.",
            ]);
        }

        if (preg_match('/^tambah(?:\s+(.*))?$/iu', $arg, $tm)) {
            $rawInput = trim((string) ($tm[1] ?? ''));
            if ($rawInput === '') {
                return response()->json([
                    'success' => true,
                    'operator_mode' => true,
                    'awaiting_confirm' => false,
                    'reply' => "Ketik detail agenda dalam 1 kalimat setelah *#agenda tambah*, contoh:\n• *#agenda tambah besok 09.00-12.00 Rakor Kades di Pendopo Kantor*\n• *#agenda tambah 15 Jan 2027 08.00 Apel Pagi di Halaman Kantor*",
                ]);
            }

            $parsed = $this->agendaCommandService->parseNaturalAgendaInput($rawInput);
            if (! ($parsed['valid'] ?? false)) {
                return response()->json([
                    'success' => false,
                    'operator_mode' => true,
                    'awaiting_confirm' => false,
                    'reply' => (string) ($parsed['error'] ?? 'Format agenda tidak dikenali.'),
                ]);
            }

            $draft = $parsed['draft'];
            $conflicts = $this->agendaCommandService->detectFacilityConflicts($draft);
            if ($conflicts !== []) {
                return response()->json([
                    'success' => false,
                    'operator_mode' => true,
                    'awaiting_confirm' => false,
                    'reply' => $this->agendaCommandService->formatConflictRejection($draft, $conflicts),
                ]);
            }

            Cache::put($cacheKey, [
                'action' => 'create',
                'draft' => $draft,
            ], self::CONFIRM_TTL_SECONDS);

            return response()->json([
                'success' => true,
                'operator_mode' => true,
                'awaiting_confirm' => true,
                'reply' => $this->agendaCommandService->formatConfirmationPreview($draft),
            ]);
        }

        return response()->json([
            'success' => true,
            'operator_mode' => true,
            'awaiting_confirm' => false,
            'reply' => "Sub-perintah `#agenda` tidak dikenali.\nGunakan: *#agenda*, *#agenda tambah <detail>*, atau *#agenda batal <ID>*.",
        ]);
    }

    protected function canManageAgenda($user): bool
    {
        if ($user->username === 'admin' || $user->hasRole('Super Admin') || $user->hasRole('super_admin_kabupaten')) {
            return true;
        }

        return $user->canAny([
            'manage_agendas',
            'view_agendas',
            'view_announcements',
            'view_layanan',
            'view_seksi_pelayanan',
        ]);
    }
}

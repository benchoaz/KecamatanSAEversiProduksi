<?php

namespace App\Http\Controllers\Desa;

use App\Http\Controllers\Controller;
use App\Models\Desa;
use App\Models\DesaServiceOperator;
use App\Models\MasterLayanan;
use App\Models\PublicService;
use App\Models\PublicServiceAttachment;
use App\Models\WorkDirectory;
use App\Services\DesaConfirmationService;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class OperatorLayananController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $user->isSuperAdmin() || $user->username === 'admin' || $user->hasRole('super_admin_kabupaten');
        $statusFilter = $request->query('desa_confirmation_status');
        $search = $request->query('search');

        $query = PublicService::with(['desa', 'attachments', 'confirmedByOperator'])
            ->where('category', PublicService::CATEGORY_PELAYANAN)
            ->where(function ($q) {
                $q->where('desa_confirmation_status', '!=', PublicService::DESA_CONFIRM_TIDAK_PERLU)
                    ->orWhere('source', 'operator_layanan_desa');
            });

        if (! $isAdmin && $user->desa_id) {
            $query->where('desa_id', $user->desa_id);
        } elseif ($request->filled('desa_id')) {
            $query->where('desa_id', (int) $request->input('desa_id'));
        }

        if ($statusFilter) {
            $query->where('desa_confirmation_status', $statusFilter);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('tracking_code', 'like', "%{$search}%")
                    ->orWhere('nama_pemohon', 'like', "%{$search}%")
                    ->orWhere('nik', 'like', "%{$search}%");
            });
        }

        $items = $query->orderByRaw("CASE WHEN desa_confirmation_status = 'menunggu' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        $desaList = $isAdmin ? Desa::orderBy('nama_desa')->get() : collect();

        $pendingJasaQuery = WorkDirectory::where('status', 'pending')->orderByDesc('created_at');
        $normalizeDesa = fn (?string $name): string => strtolower(trim((string) preg_replace('/^desa\s+/iu', '', trim((string) $name))));
        if (! $isAdmin) {
            $desaName = $user->desa_id ? Desa::where('id', $user->desa_id)->value('nama_desa') : null;
            if ($desaName) {
                $normTarget = $normalizeDesa($desaName);
                $pendingJasa = $pendingJasaQuery->get()->filter(fn ($w) => $normalizeDesa($w->service_area) === $normTarget)->values();
            } else {
                $pendingJasa = collect();
            }
        } elseif ($request->filled('desa_id')) {
            $desaName = Desa::where('id', (int) $request->input('desa_id'))->value('nama_desa');
            if ($desaName) {
                $normTarget = $normalizeDesa($desaName);
                $pendingJasa = $pendingJasaQuery->get()->filter(fn ($w) => $normalizeDesa($w->service_area) === $normTarget)->values();
            } else {
                $pendingJasa = collect();
            }
        } else {
            $pendingJasa = $pendingJasaQuery->limit(25)->get();
        }

        return view('desa.layanan.index', compact('items', 'isAdmin', 'desaList', 'statusFilter', 'search', 'pendingJasa'));
    }

    public function confirm(Request $request, int $id, DesaConfirmationService $service)
    {
        $request->validate([
            'decision' => 'required|in:valid,tolak',
            'reason' => 'nullable|string|max:500',
        ]);

        $user = auth()->user();
        $isAdmin = $user->isSuperAdmin() || $user->username === 'admin' || $user->hasRole('super_admin_kabupaten');
        $submission = PublicService::with('desa')->findOrFail($id);

        if (! $isAdmin && (int) $user->desa_id !== (int) $submission->desa_id) {
            abort(403, 'Anda hanya dapat mengonfirmasi permohonan dari desa Anda.');
        }

        $operator = DesaServiceOperator::where('user_id', $user->id)->first();
        if (! $operator && $submission->desa_id) {
            $operator = DesaServiceOperator::active()->where('desa_id', $submission->desa_id)->first();
        }

        $channel = ($isAdmin && ! $operator) ? 'override' : 'dashboard';
        $res = $service->processDecision(
            $submission,
            (string) $request->input('decision'),
            $operator,
            $request->input('reason'),
            $channel,
            $user->no_hp ?? null,
            $user->id
        );

        return redirect()->back()->with($res['success'] ? 'success' : 'error', $res['message']);
    }

    public function streamAttachment(int $id, int $attachmentId)
    {
        $user = auth()->user();
        $isAdmin = $user->isSuperAdmin() || $user->username === 'admin' || $user->hasRole('super_admin_kabupaten');
        $submission = PublicService::findOrFail($id);

        if (! $isAdmin && (int) $user->desa_id !== (int) $submission->desa_id) {
            abort(403);
        }

        $att = PublicServiceAttachment::where('public_service_id', $submission->id)->findOrFail($attachmentId);

        return $this->servePrivateFile($att);
    }

    public function bantuanCreate()
    {
        $user = auth()->user();
        $isAdmin = $user->isSuperAdmin() || $user->username === 'admin' || $user->hasRole('super_admin_kabupaten');
        $layananList = MasterLayanan::where('is_active', true)->orderBy('urutan')->orderBy('nama_layanan')->get();
        $desas = $isAdmin ? Desa::orderBy('nama_desa')->get() : Desa::where('id', $user->desa_id)->get();

        return view('desa.layanan.bantuan', compact('layananList', 'desas', 'isAdmin'));
    }

    public function bantuanStore(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $user->isSuperAdmin() || $user->username === 'admin' || $user->hasRole('super_admin_kabupaten');

        $validated = $request->validate([
            'desa_id' => $isAdmin ? 'required|exists:desa,id' : 'nullable|exists:desa,id',
            'jenis_layanan' => 'required|string|max:150',
            'nama_pemohon' => 'required|string|max:255',
            'nik' => 'required|digits:16',
            'whatsapp' => 'nullable|string|min:9|max:20',
            'uraian' => 'required|string|max:1000',
            'attachments' => 'required|array|min:1',
            'attachments.*' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
        ], [
            'attachments.required' => 'Wajib mengunggah minimal 1 foto/scan dokumen persyaratan asli warga.',
        ]);

        $desaId = $isAdmin ? (int) $validated['desa_id'] : (int) $user->desa_id;
        if (! $desaId) {
            return redirect()->back()->withErrors(['desa_id' => 'Akun Anda belum terikat dengan desa mana pun.'])->withInput();
        }

        foreach ($request->file('attachments', []) as $idx => $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }
            $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType());
            if ($mime === 'application/pdf') {
                continue;
            }
            $realPath = $file->getRealPath();
            if (! $realPath) {
                continue;
            }
            $imgInfo = @getimagesize($realPath);
            if ($imgInfo === false) {
                return redirect()->back()->withErrors([
                    'attachments' => 'Lampiran '.($idx + 1).' tampak rusak atau bukan gambar valid. Silakan unggah ulang.',
                ])->withInput();
            }
            $w = (int) ($imgInfo[0] ?? 0);
            $h = (int) ($imgInfo[1] ?? 0);
            if ($w < 320 || $h < 320) {
                return redirect()->back()->withErrors([
                    'attachments' => 'Resolusi Lampiran '.($idx + 1)." terlalu rendah ({$w}×{$h} px). Minimal 320×320 px agar teks terbaca jelas.",
                ])->withInput();
            }
        }

        $operator = DesaServiceOperator::where('user_id', $user->id)->first();
        $normalizedWa = \App\Support\PhoneNormalizer::toIndonesian($validated['whatsapp'] ?: $user->no_hp);

        $service = DB::transaction(function () use ($request, $validated, $desaId, $user, $operator, $normalizedWa) {
            $svc = PublicService::create([
                'uuid' => (string) Str::uuid(),
                'category' => PublicService::CATEGORY_PELAYANAN,
                'jenis_layanan' => $validated['jenis_layanan'],
                'nama_pemohon' => $validated['nama_pemohon'],
                'nik' => $validated['nik'],
                'whatsapp' => $normalizedWa,
                'desa_id' => $desaId,
                'uraian' => $validated['uraian'],
                'status' => PublicService::STATUS_MENUNGGU,
                'desa_confirmation_status' => PublicService::DESA_CONFIRM_TERKONFIRMASI,
                'desa_confirmed_at' => now(),
                'desa_confirmed_by' => $operator?->id,
                'submitted_by_user_id' => $user->id,
                'source' => 'operator_layanan_desa',
                'is_agreed' => true,
                'ip_address' => $request->ip(),
            ]);

            foreach ($request->file('attachments') as $idx => $file) {
                if (! $file || ! $file->isValid()) {
                    continue;
                }
                $path = $file->storeAs('private/public_services/'.$svc->id, $file->hashName(), 'local');
                $sha256 = $file->getRealPath() ? (@hash_file('sha256', $file->getRealPath()) ?: null) : null;
                PublicServiceAttachment::create([
                    'public_service_id' => $svc->id,
                    'label' => 'Lampiran Bantuan '.($idx + 1),
                    'file_path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'file_type' => $file->getMimeType() ?: $file->getClientMimeType(),
                    'file_sha256' => $sha256,
                    'uploaded_by_role' => 'operator_desa',
                ]);
                if ($idx === 0) {
                    $svc->update(['file_path_1' => $path]);
                }
                if ($idx === 1) {
                    $svc->update(['file_path_2' => $path]);
                }
            }

            return $svc;
        });

        return redirect()->route('desa.layanan.index')
            ->with('success', "Pengajuan bantuan atas nama {$service->nama_pemohon} berhasil dikirim dengan kode *{$service->tracking_code}* (otomatis Terkonfirmasi OLD).");
    }

    /**
     * Signed URL view (expires in 30 minutes) so OLD can inspect citizen attachments from WhatsApp.
     */
    public function viewSignedAttachments(string $token, DesaConfirmationService $service)
    {
        $submission = PublicService::with(['desa', 'attachments'])
            ->where('desa_confirm_token', $token)
            ->firstOrFail();

        $maskedNik = $service->maskNik($submission->nik);

        return view('old.berkas', compact('submission', 'token', 'maskedNik'));
    }

    public function streamSignedAttachment(string $token, int $attachmentId)
    {
        $submission = PublicService::where('desa_confirm_token', $token)->firstOrFail();
        $att = PublicServiceAttachment::where('public_service_id', $submission->id)->findOrFail($attachmentId);

        return $this->servePrivateFile($att);
    }

    protected function servePrivateFile(PublicServiceAttachment $att)
    {
        $path = $att->file_path;
        if (Storage::disk('local')->exists($path)) {
            $full = Storage::disk('local')->path($path);

            return response()->file($full, [
                'Content-Type' => $att->file_type ?: mime_content_type($full) ?: 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        if (Storage::disk('public')->exists($path)) {
            $full = Storage::disk('public')->path($path);

            return response()->file($full, [
                'Content-Type' => $att->file_type ?: mime_content_type($full) ?: 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        abort(404, 'File lampiran tidak ditemukan.');
    }

    public function verifyJasa(Request $request, int $id)
    {
        $request->validate([
            'decision' => 'required|in:approve,reject',
            'reason' => 'nullable|string|max:300',
        ]);

        $user = auth()->user();
        $isAdmin = $user->isSuperAdmin() || $user->username === 'admin' || $user->hasRole('super_admin_kabupaten');
        $work = WorkDirectory::findOrFail($id);

        if ($work->status !== 'pending') {
            return redirect()->back()->with('error', 'Hanya pendaftaran jasa berstatus menunggu verifikasi (pending) yang dapat diproses.');
        }

        if (! $isAdmin) {
            if (! $user->desa_id) {
                abort(403, 'Akun Anda belum terikat dengan desa mana pun.');
            }
            $desaName = Desa::where('id', $user->desa_id)->value('nama_desa');
            $normDesa = strtolower(trim((string) preg_replace('/^desa\s+/iu', '', trim((string) $desaName))));
            $normArea = strtolower(trim((string) preg_replace('/^desa\s+/iu', '', trim((string) $work->service_area))));
            if ($normDesa === '' || $normArea !== $normDesa) {
                abort(403, 'Anda hanya dapat memverifikasi pendaftaran jasa dari desa Anda.');
            }
        }

        $decision = (string) $request->input('decision');
        $reason = trim((string) $request->input('reason', ''));

        if ($decision === 'approve') {
            $work->update([
                'status' => 'active',
                'is_verified' => true,
            ]);
            $waMsg = "✅ *JASA ANDA TELAH DIVERIFIKASI*\n\n".
                "Selamat! Pendaftaran jasa *{$work->display_name}* ({$work->job_title} — Desa {$work->service_area}) telah disetujui oleh Operator Layanan Desa.\n\n".
                "Kini jasa Anda tampil dengan tanda *✅ Terverifikasi* di pencarian WhatsApp & Website Resmi Kecamatan Besuk.\n\n".
                'Ketik *LIBUR* / *BUKA* kapan saja untuk mengubah status, atau *HAPUS JASA* untuk menonaktifkan.';
            $flash = "Jasa \"{$work->display_name}\" ({$work->job_title}) disetujui dan tayang dengan status Terverifikasi.";
        } else {
            $work->update([
                'status' => 'inactive',
                'is_verified' => false,
                'consent_public' => false,
            ]);
            $note = $reason !== '' ? "\nAlasan: {$reason}\n" : "\n";
            $waMsg = "Mohon maaf, pendaftaran jasa *{$work->display_name}* ({$work->job_title}) belum dapat disetujui oleh Operator Layanan Desa saat ini.{$note}\n".
                'Silakan periksa kembali kelengkapan data atau hubungi Kantor Desa / Kecamatan Besuk.';
            $flash = "Pendaftaran jasa \"{$work->display_name}\" ditolak.";
        }

        try {
            if (! empty($work->contact_phone)) {
                WhatsAppManager::send((string) $work->contact_phone, $waMsg);
            }
        } catch (\Throwable $e) {
            \Log::warning('[OLD VerifyJasa] Gagal kirim notifikasi WA', ['error' => $e->getMessage()]);
        }

        return redirect()->back()->with('success', $flash);
    }
}

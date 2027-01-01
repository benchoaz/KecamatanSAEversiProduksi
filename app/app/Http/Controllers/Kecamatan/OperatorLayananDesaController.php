<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\Desa;
use App\Models\DesaConfirmation;
use App\Models\DesaServiceOperator;
use App\Models\MasterLayanan;
use App\Models\PublicService;
use App\Models\Role;
use App\Models\User;
use App\Services\DesaConfirmationService;
use App\Services\UserManagementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OperatorLayananDesaController extends Controller
{
    public function index()
    {
        $desas = Desa::orderBy('nama_desa')->get();
        $operators = DesaServiceOperator::with(['desa', 'user'])
            ->orderBy('desa_id')
            ->orderByDesc('is_primary')
            ->orderBy('nama')
            ->get();

        $masterLayanans = MasterLayanan::orderBy('urutan')->orderBy('nama_layanan')->get();

        $stats = [
            'total_old' => $operators->count(),
            'active_old' => $operators->where('status', DesaServiceOperator::STATUS_AKTIF)->count(),
            'pending_otp' => $operators->where('status', DesaServiceOperator::STATUS_MENUNGGU_VERIFIKASI)->count(),
            'desa_covered' => $operators->where('status', DesaServiceOperator::STATUS_AKTIF)->pluck('desa_id')->unique()->count(),
            'pending_confirmations' => PublicService::where('desa_confirmation_status', PublicService::DESA_CONFIRM_MENUNGGU)->count(),
            'rejected_by_old' => PublicService::where('desa_confirmation_status', PublicService::DESA_CONFIRM_DITOLAK)->count(),
            'expired_sla' => PublicService::where('desa_confirmation_status', PublicService::DESA_CONFIRM_KEDALUWARSA)->count(),
        ];

        $recentConfirmations = DesaConfirmation::with(['publicService', 'desa', 'operator'])
            ->latest()
            ->limit(10)
            ->get();

        return view('kecamatan.pelayanan.operator-desa.index', compact(
            'desas',
            'operators',
            'masterLayanans',
            'stats',
            'recentConfirmations'
        ));
    }

    public function store(Request $request, DesaConfirmationService $service, UserManagementService $userManagementService)
    {
        $validated = $request->validate([
            'desa_id' => 'required|exists:desa,id',
            'nama' => 'required|string|max:150',
            'jabatan' => 'nullable|string|max:120',
            'whatsapp' => 'required|string|min:9|max:25',
            'is_primary' => 'nullable|boolean',
            'create_account' => 'nullable|boolean',
            'username' => 'nullable|string|alpha_dash|max:50|unique:users,username',
            'password' => 'nullable|string|min:8|max:100',
            'send_otp_now' => 'nullable|boolean',
        ]);

        $waNorm = DesaServiceOperator::normalizeWhatsapp($validated['whatsapp']);
        if (DesaServiceOperator::where('whatsapp', $waNorm)->exists()) {
            return redirect()->back()->withErrors(['whatsapp' => "Nomor WhatsApp {$waNorm} sudah terdaftar sebagai Operator Layanan Desa."])->withInput();
        }

        $activeCount = DesaServiceOperator::where('desa_id', $validated['desa_id'])
            ->where('status', '!=', DesaServiceOperator::STATUS_NONAKTIF)
            ->count();
        if ($activeCount >= DesaConfirmationService::MAX_ACTIVE_PER_DESA) {
            return redirect()->back()->withErrors(['desa_id' => 'Maksimal '.DesaConfirmationService::MAX_ACTIVE_PER_DESA.' Operator Layanan Desa aktif/menunggu per desa.'])->withInput();
        }

        $generatedNotice = '';
        $actor = auth()->user();

        if ($request->boolean('create_account')) {
            abort_unless($actor !== null && $actor->canManageUsers(), 403, 'Hanya Super Admin atau Operator Kecamatan yang dapat membuat akun login Operator Layanan Desa.');
        }

        $operator = DB::transaction(function () use ($request, $validated, $waNorm, $actor, $userManagementService, &$generatedNotice) {
            $userId = null;

            if ($request->boolean('create_account')) {
                $oldRole = Role::where('name', User::ROLE_OPERATOR_LAYANAN_DESA)->first();
                if ($oldRole) {
                    $username = trim((string) ($validated['username'] ?? '')) ?: 'old_'.Str::slug($validated['nama'], '_').'_'.random_int(10, 99);
                    if (User::where('username', $username)->exists()) {
                        $username .= '_'.random_int(100, 999);
                    }

                    $providedPassword = trim((string) ($validated['password'] ?? ''));
                    $plainPass = $providedPassword !== '' ? $providedPassword : $userManagementService->generateStrongPassword(12);

                    $created = $userManagementService->createUser($actor, [
                        'nama_lengkap' => $validated['nama'],
                        'username' => $username,
                        'password' => $plainPass,
                        'role_id' => $oldRole->id,
                        'desa_id' => $validated['desa_id'],
                        'no_hp' => $waNorm,
                        'status' => User::STATUS_AKTIF,
                        'must_change_password' => true,
                    ]);
                    $userId = $created['user']->id;

                    if ($providedPassword === '') {
                        $generatedNotice = " Akun login dibuat (username: {$username}, password sementara: {$plainPass} — catat sekarang, wajib diganti saat login pertama).";
                    } else {
                        $generatedNotice = " Akun login dibuat (username: {$username}, wajib ganti password saat login pertama).";
                    }
                }
            }

            return DesaServiceOperator::create([
                'desa_id' => $validated['desa_id'],
                'user_id' => $userId,
                'nama' => $validated['nama'],
                'jabatan' => $validated['jabatan'] ?? 'Operator Layanan Desa',
                'whatsapp' => $waNorm,
                'is_primary' => $request->boolean('is_primary'),
                'status' => DesaServiceOperator::STATUS_MENUNGGU_VERIFIKASI,
                'created_by' => auth()->id(),
            ]);
        });

        $flash = "Operator Layanan Desa {$operator->nama} berhasil ditambahkan.".$generatedNotice;
        if ($request->boolean('send_otp_now')) {
            $otpRes = $service->sendOtp($operator);
            $flash .= ' '.$otpRes['message'];
        }

        return redirect()->route('kecamatan.pelayanan.operator-desa.index')->with('success', $flash);
    }

    public function update(Request $request, int $id)
    {
        $operator = DesaServiceOperator::findOrFail($id);
        $validated = $request->validate([
            'nama' => 'required|string|max:150',
            'jabatan' => 'nullable|string|max:120',
            'is_primary' => 'nullable|boolean',
            'status' => 'required|in:aktif,nonaktif,menunggu_verifikasi',
        ]);

        if ($validated['status'] === DesaServiceOperator::STATUS_AKTIF && ! $operator->verified_at) {
            return redirect()->back()->with('error', 'Nomor WhatsApp harus diverifikasi OTP terlebih dahulu sebelum diaktifkan.');
        }

        if ($validated['status'] === DesaServiceOperator::STATUS_AKTIF) {
            $otherActive = DesaServiceOperator::active()
                ->where('desa_id', $operator->desa_id)
                ->where('id', '!=', $operator->id)
                ->count();
            if ($otherActive >= DesaConfirmationService::MAX_ACTIVE_PER_DESA) {
                return redirect()->back()->with('error', 'Batas maksimal '.DesaConfirmationService::MAX_ACTIVE_PER_DESA.' OLD aktif per desa tercapai.');
            }
        }

        $operator->update([
            'nama' => $validated['nama'],
            'jabatan' => $validated['jabatan'] ?? $operator->jabatan,
            'is_primary' => $request->boolean('is_primary'),
            'status' => $validated['status'],
        ]);

        return redirect()->back()->with('success', "Data Operator Layanan Desa {$operator->nama} diperbarui.");
    }

    public function sendOtp(int $id, DesaConfirmationService $service)
    {
        $operator = DesaServiceOperator::with('desa')->findOrFail($id);
        $res = $service->sendOtp($operator);

        return redirect()->back()->with($res['success'] ? 'success' : 'error', $res['message']);
    }

    public function verifyOtp(Request $request, int $id, DesaConfirmationService $service)
    {
        $request->validate(['otp_code' => 'required|digits:6']);
        $operator = DesaServiceOperator::findOrFail($id);
        $res = $service->verifyOtp($operator, (string) $request->input('otp_code'));

        return redirect()->back()->with($res['success'] ? 'success' : 'error', $res['message']);
    }

    public function destroy(int $id)
    {
        $operator = DesaServiceOperator::findOrFail($id);
        $name = $operator->nama;
        $operator->delete();

        return redirect()->back()->with('success', "Data Operator Layanan Desa {$name} dihapus (riwayat audit tetap tersimpan).");
    }

    public function updateLayananRules(Request $request)
    {
        $rules = (array) $request->input('layanan_rules', []);
        foreach ($rules as $layananId => $cfg) {
            $layanan = MasterLayanan::find($layananId);
            if (! $layanan) {
                continue;
            }
            $sla = max(1, min(48, (int) ($cfg['desa_sla_hours'] ?? 2)));
            $layanan->update([
                'requires_desa_confirmation' => ! empty($cfg['requires_desa_confirmation']),
                'desa_sla_hours' => $sla,
            ]);
        }

        return redirect()->back()->with('success', 'Aturan wajib konfirmasi Operator Layanan Desa per layanan berhasil diperbarui.');
    }
}

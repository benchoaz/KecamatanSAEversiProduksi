<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ForcePasswordChangeController extends Controller
{
    public function show(): View|RedirectResponse
    {
        $user = auth()->user();
        if (! $user || ! (bool) ($user->must_change_password ?? false)) {
            return redirect()->route('dashboard');
        }

        return view('auth.force-change-password', compact('user'));
    }

    public function update(Request $request): RedirectResponse
    {
        $user = auth()->user();
        abort_unless($user !== null, 401);

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'current_password.required' => 'Password sementara wajib diisi.',
            'current_password.current_password' => 'Password sementara tidak sesuai.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak cocok.',
            'password.different' => 'Password baru tidak boleh sama dengan password sementara.',
        ]);

        $now = now();

        $user->forceFill([
            'password' => $validated['password'],
            'must_change_password' => false,
            'force_logout_at' => $now,
        ])->save();

        if ($request->hasSession()) {
            $request->session()->put('login_at', $now->timestamp);
            $request->session()->regenerate();
        }

        if (Schema::hasTable('audit_log')) {
            AuditLog::create([
                'user_id' => $user->id,
                'domain' => $user->isDesaScoped() ? 'desa' : 'kecamatan',
                'action' => 'USER_FORCE_PASSWORD_CHANGED',
                'table_name' => 'users',
                'record_id' => $user->id,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        return redirect()->route('dashboard')
            ->with('success', 'Password baru berhasil disimpan. Akun Anda kini siap digunakan.');
    }
}

<?php

namespace App\Http\Controllers\Desa;

use App\Helpers\AuditHelper;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function index()
    {
        return view('desa.profile.index');
    }

    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => 'required|current_password',
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $oldValues = $request->user()->toArray();
        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        AuditHelper::log('update_password', 'users', $request->user()->id, $oldValues, ['password' => 'CHANGED']);

        return back()->with('success', 'Password berhasil diperbarui.');
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'nama_lengkap' => 'required|string|max:255',
            'no_hp' => 'nullable|string|max:20',
            'foto' => 'nullable|image|max:2048',
        ]);

        $user = $request->user();
        $data = [
            'nama_lengkap' => $validated['nama_lengkap'],
            'no_hp' => $validated['no_hp'] ?? $user->no_hp,
        ];

        if ($request->hasFile('foto')) {
            // Delete old photo if exists
            if ($user->foto) {
                Storage::disk('public')->delete($user->foto);
            }
            $data['foto'] = $request->file('foto')->store('users/foto', 'public');
        }

        $oldValues = $user->toArray();
        $user->update($data);

        AuditHelper::log('update_profile', 'users', $user->id, $oldValues, $user->fresh()->toArray());

        return back()->with('success', 'Profil berhasil diperbarui.');
    }
}

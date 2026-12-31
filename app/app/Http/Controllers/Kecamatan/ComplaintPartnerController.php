<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\ComplaintDisposition;
use App\Models\ComplaintPartner;
use App\Models\Desa;
use App\Services\WhatsApp\WhatsAppManager;
use App\Support\PhoneNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ComplaintPartnerController extends Controller
{
    public function index(Request $request)
    {
        $roleFilter = (string) $request->query('role', '');
        $desaFilter = $request->query('desa_id');
        $search = trim((string) $request->query('search', ''));

        $query = ComplaintPartner::with('desa')
            ->withCount('dispositions')
            ->orderByDesc('is_active')
            ->orderBy('role_label')
            ->orderBy('name');

        if ($roleFilter !== '') {
            $query->where('role_type', $roleFilter);
        }
        if ($desaFilter) {
            $query->where('desa_id', $desaFilter);
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('institution_name', 'like', "%{$search}%")
                    ->orWhere('role_label', 'like', "%{$search}%")
                    ->orWhere('whatsapp_number', 'like', "%{$search}%");
            });
        }

        $partners = $query->paginate(25)->withQueryString();
        $desas = Desa::orderBy('nama_desa')->get();

        // Collect all distinct role_types (8 defaults + any custom added)
        $customRoles = ComplaintPartner::select('role_type', 'role_label')
            ->distinct()
            ->pluck('role_label', 'role_type')
            ->toArray();
        $allRoles = array_merge(ComplaintPartner::DEFAULT_ROLES, $customRoles);

        $metrics = [
            'total' => ComplaintPartner::count(),
            'active' => ComplaintPartner::where('is_active', true)->count(),
            'desa_level' => ComplaintPartner::whereNotNull('desa_id')->where('is_active', true)->count(),
            'dispositions' => ComplaintDisposition::count(),
        ];

        return view('kecamatan.pelayanan.pengaduan.partners', compact(
            'partners',
            'desas',
            'allRoles',
            'metrics',
            'roleFilter',
            'desaFilter',
            'search'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'role_type' => 'required|string|max:50',
            'custom_role_label' => 'nullable|string|max:100',
            'name' => 'required|string|max:120',
            'institution_name' => 'required|string|max:150',
            'desa_id' => 'nullable|exists:desa,id',
            'whatsapp_number' => 'required|string|max:25',
            'secondary_whatsapp' => 'nullable|string|max:25',
            'working_hours_only' => 'nullable|boolean',
            'notes' => 'nullable|string|max:500',
        ]);

        $wa = PhoneNormalizer::toIndonesian($validated['whatsapp_number'], true);
        if (strlen($wa) < 10) {
            return redirect()->back()->withErrors(['whatsapp_number' => 'Format nomor WhatsApp utama tidak valid.'])->withInput();
        }

        $secondaryWa = ! empty($validated['secondary_whatsapp'])
            ? PhoneNormalizer::toIndonesian($validated['secondary_whatsapp'], true)
            : null;

        $roleType = $validated['role_type'];
        if ($roleType === '__custom__') {
            $customLabel = trim((string) ($validated['custom_role_label'] ?? ''));
            if ($customLabel === '') {
                return redirect()->back()->withErrors(['custom_role_label' => 'Nama kategori mitra baru wajib diisi.'])->withInput();
            }
            $roleType = Str::slug($customLabel, '_');
            $roleLabel = $customLabel;
        } else {
            $roleLabel = ComplaintPartner::DEFAULT_ROLES[$roleType]
                ?? ComplaintPartner::where('role_type', $roleType)->value('role_label')
                ?? ucwords(str_replace('_', ' ', $roleType));
        }

        ComplaintPartner::create([
            'role_type' => $roleType,
            'role_label' => $roleLabel,
            'name' => trim($validated['name']),
            'institution_name' => trim($validated['institution_name']),
            'desa_id' => ($validated['desa_id'] ?? null) ?: null,
            'whatsapp_number' => $wa,
            'secondary_whatsapp' => $secondaryWa ?: null,
            'is_active' => true,
            'working_hours_only' => $request->boolean('working_hours_only', false),
            'notes' => ! empty($validated['notes']) ? trim($validated['notes']) : null,
        ]);

        return redirect()->route('kecamatan.pelayanan.pengaduan.partners.index')
            ->with('success', "Mitra \"{$validated['name']}\" berhasil ditambahkan ke direktori.");
    }

    public function update(Request $request, $id)
    {
        $partner = ComplaintPartner::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'institution_name' => 'required|string|max:150',
            'desa_id' => 'nullable|exists:desa,id',
            'whatsapp_number' => 'required|string|max:25',
            'secondary_whatsapp' => 'nullable|string|max:25',
            'working_hours_only' => 'nullable|boolean',
            'notes' => 'nullable|string|max:500',
        ]);

        $wa = PhoneNormalizer::toIndonesian($validated['whatsapp_number'], true);
        if (strlen($wa) < 10) {
            return redirect()->back()->withErrors(['whatsapp_number' => 'Format nomor WhatsApp utama tidak valid.']);
        }

        $secondaryWa = ! empty($validated['secondary_whatsapp'])
            ? PhoneNormalizer::toIndonesian($validated['secondary_whatsapp'], true)
            : null;

        $partner->update([
            'name' => trim($validated['name']),
            'institution_name' => trim($validated['institution_name']),
            'desa_id' => ($validated['desa_id'] ?? null) ?: null,
            'whatsapp_number' => $wa,
            'secondary_whatsapp' => $secondaryWa ?: null,
            'working_hours_only' => $request->boolean('working_hours_only', false),
            'notes' => ! empty($validated['notes']) ? trim($validated['notes']) : null,
        ]);

        return redirect()->back()->with('success', "Data mitra \"{$partner->name}\" berhasil diperbarui.");
    }

    public function toggle($id)
    {
        $partner = ComplaintPartner::findOrFail($id);
        $partner->update(['is_active' => ! $partner->is_active]);

        return redirect()->back()->with('success', $partner->is_active
            ? "Mitra \"{$partner->name}\" diaktifkan kembali."
            : "Mitra \"{$partner->name}\" dinonaktifkan.");
    }

    public function destroy($id)
    {
        $partner = ComplaintPartner::findOrFail($id);
        $name = $partner->name;
        $partner->delete();

        return redirect()->back()->with('success', "Mitra \"{$name}\" dihapus dari direktori (riwayat disposisi lama tetap tersimpan).");
    }

    public function testWhatsapp($id)
    {
        $partner = ComplaintPartner::findOrFail($id);
        $regionName = appProfile()->full_region_name ?? 'Kecamatan Besuk';

        $msg = '*TES KONEKSI MITRA PENGADUAN — '.strtoupper($regionName)."*\n\n".
            "Yth. *{$partner->name}* ({$partner->institution_name}),\n".
            "Nomor WhatsApp Anda telah terdaftar sebagai Mitra Tindak Lanjut Pengaduan Masyarakat {$regionName}.\n\n".
            "Apabila menerima kartu disposisi pengaduan di kemudian hari, Bapak/Ibu cukup klik *Reply* pesan tersebut dengan bahasa biasa (tidak perlu login aplikasi).\n\n".
            '_Pesan uji koneksi resmi sistem layanan digital._';

        $res = WhatsAppManager::driver()->sendMessage($partner->whatsapp_number, $msg);

        if ($res['success'] ?? false) {
            return redirect()->back()->with('success', "Pesan uji WA berhasil terkirim ke {$partner->name} ({$partner->whatsapp_number}).");
        }

        return redirect()->back()->with('warning', "Gagal mengirim pesan uji WA ke {$partner->name}: ".($res['message'] ?? 'Provider WA error.'));
    }
}

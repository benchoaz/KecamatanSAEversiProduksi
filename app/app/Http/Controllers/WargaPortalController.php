<?php

namespace App\Http\Controllers;

use App\Models\FacilityBooking;
use App\Models\PortalLoginToken;
use App\Models\PublicService;
use App\Models\Umkm;
use App\Models\UmkmLocal;
use App\Models\WorkDirectory;
use App\Services\PortalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class WargaPortalController extends Controller
{
    protected $portalService;

    public function __construct(PortalService $portalService)
    {
        $this->portalService = $portalService;
    }

    public function login()
    {
        return view('public.warga.login');
    }

    public function requestAccess(Request $request)
    {
        $request->validate([
            'no_wa' => 'required|string|min:9|max:20',
        ]);

        $status = $this->portalService->requestAccess($request->no_wa);

        if ($status === 'not_found') {
            // Add a realistic short delay (0.8s - 1.3s) to match real send latency and avoid instant enumeration
            usleep(random_int(800000, 1300000));

            return redirect()
                ->route('portal_warga.login')
                ->withInput($request->only('no_wa'))
                ->with('error', 'Nomor WhatsApp tersebut belum terdaftar sebagai pemilik Toko UMKM atau penyedia Jasa di sistem kami. Silakan periksa kembali nomor Anda atau daftar terlebih dahulu.');
        }

        if ($status === 'send_failed') {
            return redirect()
                ->route('portal_warga.login')
                ->withInput($request->only('no_wa'))
                ->with('error', 'Nomor Anda terdaftar, namun pesan WhatsApp gagal terkirim saat ini. Silakan coba beberapa saat lagi.');
        }

        return view('public.warga.login_success', ['phone' => $request->no_wa]);
    }

    public function verify(Request $request, $phone)
    {
        // 1. Standard Laravel Signature Verification
        if (! $request->hasValidSignature()) {
            return redirect()->route('portal_warga.login')->with('error', 'Link akses tidak valid atau sudah kadaluarsa. Silakan request link baru.');
        }

        // 2. Step One: If GET, show confirmation page to prevent bot auto-clicking (link previews)
        if ($request->isMethod('get')) {
            return view('public.warga.verify_confirm', compact('phone'));
        }

        // 3. Step Two: If POST (button clicked), perform verification and login
        $signature = $request->query('signature');
        $loginToken = PortalLoginToken::where('signature', $signature)->first();

        if (! $loginToken || ! $loginToken->isValid()) {
            return redirect()->route('portal_warga.login')->with('error', 'Link ini sudah pernah digunakan atau tidak valid. Silakan request link baru.');
        }

        // Mark as Used (Invalidate for future clicks)
        $loginToken->markAsUsed();

        // Regenerate session ID to prevent session fixation
        $request->session()->regenerate();

        // Simpan sesi login warga dengan format kanonik
        session(['warga_phone' => $this->portalService->formatForWA((string) $phone)]);

        return redirect()->route('portal_warga.dashboard')->with('success', 'Berhasil terautentikasi.');
    }

    public function dashboard(Request $request)
    {
        $phone = session('warga_phone');

        if (! $phone) {
            return redirect()->route('portal_warga.login')->with('error', 'Sesi berakhir. Silakan login kembali.');
        }

        // Strict normalized phone variants (prevents substring LIKE IDOR across citizens)
        $variants = $this->portalService->phoneVariants((string) $phone);
        if (empty($variants)) {
            $request->session()->forget('warga_phone');

            return redirect()->route('portal_warga.login')->with('error', 'Sesi tidak valid. Silakan login kembali.');
        }

        // Fetch User's Assets
        $umkms = Umkm::whereIn('no_wa', $variants)->get();
        $jasas = WorkDirectory::whereIn('contact_phone', $variants)->get();
        $umkmLocals = UmkmLocal::whereIn('contact_wa', $variants)->get();
        $services = PublicService::whereIn('whatsapp', $variants)->latest()->get();
        $facilityBookings = Schema::hasTable('facility_bookings')
            ? FacilityBooking::with('facility')
                ->where('booking_type', FacilityBooking::TYPE_PUBLIC)
                ->whereIn('applicant_phone', $variants)
                ->latest('start_at')
                ->limit(20)
                ->get()
            : collect();

        // Group UmkmLocal by phone number to handle shops with multiple products
        $consolidatedUmkmLocals = $umkmLocals->groupBy('contact_wa')->map(function ($group) {
            $first = $group->first();
            $first->product_count = $group->count(); // Add count for UI
            $first->all_products = $group->pluck('product')->join(', ');

            return $first;
        })->values();

        // Merge structured assets and prevent duplicates
        $allAssets = collect();

        // 1. Process UMKMs (and attach local product counts if any)
        foreach ($umkms as $item) {
            // Find corresponding local products by name
            $matchedLocal = $consolidatedUmkmLocals->first(function ($loc) use ($item) {
                return strtolower(trim($loc->name)) === strtolower(trim($item->nama_usaha));
            });

            if ($matchedLocal) {
                // Attach product counts to the main UMKM item
                $item->product_count = $matchedLocal->product_count;
                $item->all_products = $matchedLocal->all_products;
                // Remove from local array so it isn't rendered twice
                $consolidatedUmkmLocals = $consolidatedUmkmLocals->reject(fn ($loc) => $loc->id === $matchedLocal->id);
            }

            $allAssets->push([
                'data' => $item,
                'type' => 'umkm',
                'name' => $item->nama_usaha,
                'name_cooldown' => $item->name_updated_at && (int) $item->name_updated_at->diffInDays(now(), true) < 30 ? 30 - (int) $item->name_updated_at->diffInDays(now(), true) : 0,
            ]);
        }

        // 2. Add remaining standalone UMKMLocals
        foreach ($consolidatedUmkmLocals as $item) {
            $allAssets->push([
                'data' => $item,
                'type' => 'umkm_local',
                'name' => $item->name,
                'name_cooldown' => $item->name_updated_at && (int) $item->name_updated_at->diffInDays(now(), true) < 30 ? 30 - (int) $item->name_updated_at->diffInDays(now(), true) : 0,
            ]);
        }

        // 3. Add Jasa
        foreach ($jasas as $item) {
            $allAssets->push([
                'data' => $item,
                'type' => 'jasa',
                'name' => $item->job_title,
                'name_cooldown' => $item->name_updated_at && (int) $item->name_updated_at->diffInDays(now(), true) < 30 ? 30 - (int) $item->name_updated_at->diffInDays(now(), true) : 0,
            ]);
        }

        // 4. Try to find the person's real name from their assets
        $userName = 'Warga';
        if ($umkms->isNotEmpty()) {
            $userName = $umkms->first()->nama_pemilik;
        } elseif ($jasas->isNotEmpty()) {
            $userName = $jasas->first()->name;
        } elseif ($umkmLocals->isNotEmpty()) {
            $userName = $umkmLocals->first()->contact_person ?? 'Warga';
        }

        $primaryUmkm = $umkms->first();

        // Real sales, order status, and social media blasting metrics for primary UMKM
        $salesToday = 0;
        $salesYesterday = 0;
        $orderStats = ['pending' => 0, 'processed' => 0, 'completed' => 0];
        $salesChartLabels = [];
        $salesChartValues = [];
        $promoStats = [
            'total_views' => 0,
            'total_wa_clicks' => 0,
            'by_platform' => [],
            'latest_campaign' => null,
        ];

        if ($primaryUmkm) {
            $salesToday = (float) $primaryUmkm->orders()
                ->where('status', 'completed')
                ->whereDate('created_at', today())
                ->sum('total_price');
            $salesYesterday = (float) $primaryUmkm->orders()
                ->where('status', 'completed')
                ->whereDate('created_at', today()->subDay())
                ->sum('total_price');

            $orderStats = [
                'pending' => $primaryUmkm->orders()->where('status', 'pending')->count(),
                'processed' => $primaryUmkm->orders()->whereIn('status', ['packing', 'sent'])->count(),
                'completed' => $primaryUmkm->orders()->where('status', 'completed')->count(),
            ];

            for ($i = 6; $i >= 0; $i--) {
                $day = now()->subDays($i);
                $salesChartLabels[] = $day->format('d/m');
                $salesChartValues[] = (float) $primaryUmkm->orders()
                    ->where('status', 'completed')
                    ->whereDate('created_at', $day)
                    ->sum('total_price');
            }

            $promoStats['total_views'] = $primaryUmkm->blastClicks()->where('event_type', 'view_product')->count();
            $promoStats['total_wa_clicks'] = $primaryUmkm->blastClicks()->where('event_type', 'click_whatsapp')->count();
            $promoStats['by_platform'] = $primaryUmkm->blastClicks()
                ->selectRaw('source_platform, COUNT(*) as total')
                ->groupBy('source_platform')
                ->pluck('total', 'source_platform')
                ->toArray();
            $promoStats['latest_campaign'] = $primaryUmkm->blastCampaigns()->first();
        }

        return view('public.warga.dashboard', [
            'allAssets' => $allAssets,
            'userName' => $userName,
            'umkms' => $umkms,
            'jasas' => $jasas,
            'umkmLocals' => $umkmLocals,
            'services' => $services,
            'facilityBookings' => $facilityBookings,
            'phone' => $phone,
            'primaryUmkm' => $primaryUmkm,
            'salesToday' => $salesToday,
            'salesYesterday' => $salesYesterday,
            'orderStats' => $orderStats,
            'salesChartLabels' => $salesChartLabels,
            'salesChartValues' => $salesChartValues,
            'promoStats' => $promoStats,
        ]);
    }

    public function bridgeJasa($id)
    {
        $phone = session('warga_phone');
        if (! $phone) {
            return redirect()->route('portal_warga.login');
        }

        // Verify this $id actually belongs to the user via service normalization
        $basePhone = $this->portalService->normalizePhone($phone);

        $jasa = WorkDirectory::findOrFail($id);
        $jasaPhone = $this->portalService->normalizePhone($jasa->contact_phone);

        // Match checking (strict exact match on normalized phone)
        if ($basePhone === '' || strlen($basePhone) < 9 || $jasaPhone !== $basePhone) {
            return redirect()->route('portal_warga.dashboard')->with('error', 'Anda tidak memiliki akses ke jasa ini.');
        }

        // Grant access
        session(['manage_jasa_id' => $jasa->id]);

        return redirect()->route('economy.manage', $jasa->id);
    }

    public function logout(Request $request)
    {
        $request->session()->forget(['warga_phone', 'manage_jasa_id']);
        $request->session()->regenerateToken();

        return redirect()->route('landing')->with('success', 'Anda telah keluar dari Dasbor Warga.');
    }

    /**
     * Update Operational Hours & Holiday Status (Masyarakat friendly)
     */
    public function updateOperationalStatus(Request $request)
    {
        $request->validate([
            'type' => 'required|in:umkm,jasa,umkm_local',
            'id' => 'required',
            'is_on_holiday' => 'required|boolean',
            'operating_hours' => 'nullable|string|max:50',
        ]);

        $phone = session('warga_phone');
        if (! $phone) {
            return redirect()->route('portal_warga.login')->with('error', 'Sesi berakhir. Silakan login kembali.');
        }

        $model = null;
        if ($request->type === 'umkm') {
            $model = Umkm::find($request->id);
        }
        if ($request->type === 'jasa') {
            $model = WorkDirectory::find($request->id);
        }
        if ($request->type === 'umkm_local') {
            $model = UmkmLocal::find($request->id);
        }

        if (! $model) {
            return back()->with('error', 'Data tidak ditemukan.');
        }

        // Security check using strict normalized phone comparison
        $basePhone = $this->portalService->normalizePhone($phone);

        $modelPhoneField = $request->type === 'umkm' ? 'no_wa' : ($request->type === 'jasa' ? 'contact_phone' : 'contact_wa');
        $modelPhone = $this->portalService->normalizePhone($model->$modelPhoneField);

        if ($basePhone === '' || strlen($basePhone) < 9 || $modelPhone !== $basePhone) {
            return back()->with('error', 'Akses ditolak.');
        }

        // Update correct fields
        if ($request->type === 'umkm_local') {
            // Global update for all products with same phone
            UmkmLocal::where('contact_wa', $model->contact_wa)->update([
                'is_on_holiday' => $request->is_on_holiday,
                'operating_hours' => $request->operating_hours ?: $model->operating_hours,
            ]);
        } else {
            $model->update([
                'is_on_holiday' => $request->is_on_holiday,
                'operating_hours' => $request->operating_hours ?: $model->operating_hours,
            ]);
        }

        $statusLabel = $request->is_on_holiday ? 'diliburkan' : 'diaktifkan kembali';

        return back()->with('success', "Status berhasil diperbarui! Toko/Jasa Anda kini {$statusLabel}.");
    }

    /**
     * Toggle opt-in/opt-out for Kecamatan social media product blasting.
     */
    public function toggleSocialPromo(Request $request)
    {
        $request->validate([
            'umkm_id' => 'required|string',
            'allow_social_promo' => 'required|boolean',
        ]);

        $phone = session('warga_phone');
        if (! $phone) {
            return redirect()->route('portal_warga.login')->with('error', 'Sesi berakhir. Silakan login kembali.');
        }

        $umkm = Umkm::find($request->umkm_id);
        if (! $umkm) {
            return back()->with('error', 'Data UMKM tidak ditemukan.');
        }

        $basePhone = $this->portalService->normalizePhone($phone);
        $umkmPhone = $this->portalService->normalizePhone((string) $umkm->no_wa);
        if ($basePhone === '' || strlen($basePhone) < 9 || $umkmPhone !== $basePhone) {
            return back()->with('error', 'Akses ditolak.');
        }

        $enabled = $request->boolean('allow_social_promo');
        $umkm->update(['allow_social_promo' => $enabled]);

        $msg = $enabled
            ? 'Promosi media sosial Kecamatan diaktifkan! Toko Anda akan masuk antrean rotasi promosi gratis.'
            : 'Promosi media sosial Kecamatan dinonaktifkan untuk sementara.';

        return back()->with('success', $msg);
    }

    /**
     * Update Business/Service name from Super Dashboard
     */
    public function updateName(Request $request)
    {
        $request->validate([
            'type' => 'required|in:umkm,jasa,umkm_local',
            'id' => 'required',
            'name' => 'required|string|max:255',
        ]);

        $phone = session('warga_phone');
        if (! $phone) {
            return redirect()->route('portal_warga.login')->with('error', 'Sesi berakhir. Silakan login kembali.');
        }

        $model = null;
        if ($request->type === 'umkm') {
            $model = Umkm::find($request->id);
        }
        if ($request->type === 'jasa') {
            $model = WorkDirectory::find($request->id);
        }
        if ($request->type === 'umkm_local') {
            $model = UmkmLocal::find($request->id);
        }

        if (! $model) {
            return back()->with('error', 'Data tidak ditemukan.');
        }

        // Security check using strict normalized phone comparison
        $basePhone = $this->portalService->normalizePhone($phone);

        $modelPhoneField = $request->type === 'umkm' ? 'no_wa' : ($request->type === 'jasa' ? 'contact_phone' : 'contact_wa');
        $modelPhone = $this->portalService->normalizePhone($model->$modelPhoneField);

        if ($basePhone === '' || strlen($basePhone) < 9 || $modelPhone !== $basePhone) {
            return back()->with('error', 'Akses ditolak.');
        }

        // 30-day Cooldown Check
        $lastUpdate = $model->name_updated_at;
        if ($lastUpdate && (int) $lastUpdate->diffInDays(now(), true) < 30) {
            $daysLeft = 30 - (int) $lastUpdate->diffInDays(now(), true);

            return back()->with('error', "Nama toko/jasa hanya bisa diubah setiap 30 hari. Silakan tunggu {$daysLeft} hari lagi.");
        }

        // Update correct field
        if ($request->type === 'umkm_local') {
            // Global update for all products with same phone
            UmkmLocal::where('contact_wa', $model->contact_wa)->update([
                'name' => $request->name,
                'name_updated_at' => now(),
            ]);
        } else {
            $fieldName = $request->type === 'umkm' ? 'nama_usaha' : ($request->type === 'jasa' ? 'job_title' : 'name');
            $model->update([
                $fieldName => $request->name,
                'name_updated_at' => now(),
            ]);
        }

        return back()->with('success', "Identitas berhasil diubah menjadi '{$request->name}'!");
    }

    // sendWhatsAppMagicLink moved to PortalService as dispatchWhatsAppMagicLink
}

<?php

namespace App\Http\Controllers;

use App\Models\Desa;
use App\Models\PublicService;
use App\Models\Umkm;
use App\Models\UmkmAdminLog;
use App\Models\UmkmProduct;
use App\Models\UmkmVerification;
use App\Models\WahaN8nSetting;
use App\Services\WhatsApp\AiManagerDispatcher;
use App\Services\WhatsApp\WhatsAppManager;
use App\Support\PhoneNormalizer;
use App\Traits\ImageOptimizer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class UmkmRakyatController extends Controller
{
    use ImageOptimizer;

    public function index(Request $request)
    {
        $query = Umkm::where('status', 'aktif');

        if ($request->has('desa')) {
            $query->where('desa', $request->desa);
        }

        if ($request->has('q')) {
            $query->where(function ($q) use ($request) {
                $q->where('nama_usaha', 'like', '%'.$request->q.'%')
                    ->orWhere('jenis_usaha', 'like', '%'.$request->q.'%')
                    ->orWhere('deskripsi', 'like', '%'.$request->q.'%');
            });
        }

        $umkms = $query->latest()->paginate(12);
        $desas = Desa::orderBy('nama_desa')->get();

        return view('public.umkm_rakyat.index', compact('umkms', 'desas'));
    }

    public function create()
    {
        $desas = Desa::orderBy('nama_desa')->get();
        $umkmCategories = Umkm::getStandardCategories();

        return view('public.umkm_rakyat.create', compact('desas', 'umkmCategories'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'nama_usaha' => 'required|string|max:255',
            'nama_pemilik' => 'required|string|max:255',
            'nik' => 'required|string|digits:16',
            'no_wa' => 'required|string|max:20|unique:umkm,no_wa',
            'desa' => 'required|string',
            'patokan_lokasi' => 'required|string|max:255',
            'jenis_usaha' => 'required|string',
            'foto_usaha' => 'nullable|image|max:2048',
        ], [
            'no_wa.unique' => 'Nomor WhatsApp ini sudah terdaftar sebagai UMKM. Satu nomor hanya diperbolehkan mengelola satu toko resmi.',
        ]);

        $umkm = new Umkm($request->only([
            'nama_usaha',
            'nama_pemilik',
            'nik',
            'no_wa',
            'desa',
            'patokan_lokasi',
            'jenis_usaha',
            'deskripsi',
            'lat',
            'lng',
            'nib_number',
        ]));
        $umkm->status = Umkm::STATUS_PENDING;
        $umkm->source = Umkm::SOURCE_SELF;
        $umkm->is_verified = false;
        $umkm->allow_social_promo = $request->boolean('allow_social_promo', false);

        if ($request->hasFile('foto_usaha')) {
            $path = $this->optimizeAndStore($request->file('foto_usaha'), 'umkm/usaha');
            $umkm->foto_usaha = $path;
        }

        $umkm->save();

        // Generate OTP and deliver out-of-band to the registered WhatsApp number
        $otp = strtoupper(Str::random(6));
        UmkmVerification::create([
            'umkm_id' => $umkm->id,
            'kode_verifikasi' => $otp,
            'expired_at' => Carbon::now()->addMinutes(15),
            'is_verified' => false,
        ]);

        $otpSent = false;
        try {
            $wahaSettings = WahaN8nSetting::getSettings();
            if ($wahaSettings && $wahaSettings->isBotOperational()) {
                $targetPhone = PhoneNormalizer::toIndonesian($umkm->no_wa);
                if ($targetPhone !== '') {
                    $regionName = appProfile()->full_region_name ?? 'Kecamatan';
                    $otpMessage = "🔐 *KODE VERIFIKASI UMKM*\n\n"
                        ."Halo *{$umkm->nama_pemilik}*,\n"
                        ."Kode OTP verifikasi untuk toko *{$umkm->nama_usaha}* di portal {$regionName} adalah:\n\n"
                        ."*{$otp}*\n\n"
                        ."• Berlaku selama 15 menit.\n"
                        .'• Jangan bagikan kode ini kepada siapa pun.';
                    $otpSent = (bool) app(WhatsAppManager::class)->send($targetPhone, $otpMessage);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[UmkmRakyat] Gagal kirim OTP WhatsApp', [
                'umkm_id' => $umkm->id,
                'error' => $e->getMessage(),
            ]);
        }

        // Create Public Service entry for Inbox
        PublicService::create([
            'uuid' => (string) Str::uuid(),
            'desa_id' => is_numeric($request->desa) ? $request->desa : Desa::where('nama_desa', $request->desa)->first()?->id,
            'nama_desa_manual' => ! is_numeric($request->desa) ? $request->desa : null,
            'nama_pemohon' => $umkm->nama_pemilik,
            'jenis_layanan' => 'Pendaftaran UMKM',
            'uraian' => "Pendaftaran UMKM Baru: {$umkm->nama_usaha}. Jenis Usaha: {$umkm->jenis_usaha}. Pemilik: {$umkm->nama_pemilik}.",
            'whatsapp' => $umkm->no_wa,
            'status' => PublicService::STATUS_MENUNGGU,
            'category' => PublicService::CATEGORY_UMKM,
            'source' => 'web_form',
        ]);

        // Log action
        UmkmAdminLog::create([
            'umkm_id' => $umkm->id,
            'action' => 'create',
            'actor' => 'system',
            'notes' => 'Pendaftaran mandiri via web. Masuk ke Inbox verifikasi.',
        ]);

        try {
            $dispatcher = app(AiManagerDispatcher::class);
            if ($dispatcher->isEnabled()) {
                $dispatcher->dispatchUmkmCard($umkm);
            }
        } catch (\Throwable) {
        }

        session([
            'pending_umkm_id' => $umkm->id,
            'pending_umkm_otp_sent' => $otpSent,
        ]);

        return redirect()->route('umkm_rakyat.verify_step', $umkm->id);
    }

    public function verifyStep($id)
    {
        $umkm = Umkm::findOrFail($id);

        if (session('pending_umkm_id') !== $umkm->id && ! auth()->check()) {
            abort(403, 'Akses halaman verifikasi tidak valid. Silakan daftar ulang atau masuk melalui Portal Warga.');
        }

        $verification = $umkm->verifications()
            ->where('is_verified', false)
            ->latest()
            ->first();

        if (! $verification) {
            return redirect()->route('umkm_rakyat.index');
        }

        // Plain support WhatsApp link — NEVER embed the secret OTP inside HTML/URLs
        $adminWa = appProfile()->whatsapp_complaint ?? appProfile()->phone ?? '';
        $adminWa = preg_replace('/[^0-9]/', '', (string) $adminWa) ?? '';
        if (str_starts_with($adminWa, '0')) {
            $adminWa = '62'.substr($adminWa, 1);
        }

        $supportText = "Halo Admin, saya membutuhkan bantuan verifikasi pendaftaran UMKM {$umkm->nama_usaha}.";
        $waUrl = $adminWa !== ''
            ? "https://wa.me/{$adminWa}?text=".urlencode($supportText)
            : '#';

        $maskedPhone = $this->maskPhone((string) $umkm->no_wa);
        $otpSent = (bool) session('pending_umkm_otp_sent', false);
        $expiresAt = $verification->expired_at;

        return view('public.umkm_rakyat.verify', compact('umkm', 'expiresAt', 'waUrl', 'maskedPhone', 'otpSent'));
    }

    public function processVerify(Request $request, $id)
    {
        $request->validate(['otp' => 'required|string|size:6']);

        $umkm = Umkm::findOrFail($id);

        if (session('pending_umkm_id') !== $umkm->id && ! auth()->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Sesi verifikasi tidak valid. Silakan daftar ulang atau masuk melalui Portal Warga.',
            ], 403);
        }

        $rateKey = 'umkm_verify_otp:'.$umkm->id;
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            return response()->json([
                'success' => false,
                'message' => 'Terlalu banyak percobaan OTP. Silakan tunggu beberapa menit lalu coba lagi.',
            ], 429);
        }

        $verification = $umkm->verifications()
            ->where('is_verified', false)
            ->where('expired_at', '>', Carbon::now())
            ->latest()
            ->first();

        $inputOtp = strtoupper(trim((string) $request->input('otp')));
        if ($verification && hash_equals(strtoupper((string) $verification->kode_verifikasi), $inputOtp)) {
            RateLimiter::clear($rateKey);
            $verification->update(['is_verified' => true]);
            $umkm->update(['status' => Umkm::STATUS_AKTIF]);
            session()->forget(['pending_umkm_id', 'pending_umkm_otp_sent']);

            UmkmAdminLog::create([
                'umkm_id' => $umkm->id,
                'action' => 'verify',
                'actor' => 'system',
                'notes' => 'Verifikasi OTP berhasil.',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Verifikasi berhasil! Etalase Anda sekarang aktif.',
                'redirect' => route('umkm_rakyat.show', $umkm->slug),
            ]);
        }

        RateLimiter::hit($rateKey, 600);

        return response()->json([
            'success' => false,
            'message' => 'Kode OTP tidak valid atau sudah kedaluwarsa.',
        ], 422);
    }

    private function maskPhone(string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', $phone) ?? '';
        if (strlen($digits) <= 4) {
            return str_repeat('x', strlen($digits));
        }
        if (strlen($digits) < 10) {
            return substr($digits, 0, 2).'xxxx'.substr($digits, -2);
        }

        return substr($digits, 0, 4).'xxxx'.substr($digits, -3);
    }

    public function show($slug)
    {
        $umkm = Umkm::where('slug', $slug)->firstOrFail();

        if ($umkm->status !== 'aktif') {
            $canPreview = request()->has('preview') && (auth()->check() || session('pending_umkm_id') === $umkm->id);
            if (! $canPreview) {
                abort(404);
            }
        }

        $products = $umkm->products()->where('is_available', true)->latest()->get();

        return view('public.umkm_rakyat.show', compact('umkm', 'products'));
    }

    public function manage($token)
    {
        $umkm = Umkm::where('manage_token', $token)->firstOrFail();

        return view('public.umkm_rakyat.dashboard', compact('umkm'));
    }

    public function manageProducts($token)
    {
        $umkm = Umkm::where('manage_token', $token)->firstOrFail();
        $products = $umkm->products()->latest()->get();

        return view('public.umkm_rakyat.manage_products', compact('umkm', 'products'));
    }

    public function manageSettings($token)
    {
        $umkm = Umkm::where('manage_token', $token)->firstOrFail();
        $desas = Desa::orderBy('nama_desa')->get();
        $umkmCategories = Umkm::getStandardCategories();

        return view('public.umkm_rakyat.settings', compact('umkm', 'desas', 'umkmCategories'));
    }

    public function updateSettings(Request $request, $token)
    {
        $umkm = Umkm::where('manage_token', $token)->firstOrFail();

        $request->validate([
            'nama_usaha' => 'required|string|max:255',
            'nama_pemilik' => 'required|string|max:255',
            'nik' => 'required|string|digits:16',
            'desa' => 'required|string',
            'patokan_lokasi' => 'nullable|string|max:255',
            'jenis_usaha' => 'required|string',
            'deskripsi' => 'nullable|string',
            'foto_usaha' => 'nullable|image|max:2048',
            'tokopedia_url' => 'nullable|active_url',
            'shopee_url' => 'nullable|active_url',
            'tiktok_url' => 'nullable|active_url',
        ]);

        // no_wa is intentionally immutable from self-service settings to prevent hijacking/reassigning to another citizen's WA number
        $data = $request->only([
            'nama_usaha',
            'nama_pemilik',
            'nik',
            'desa',
            'patokan_lokasi',
            'jenis_usaha',
            'deskripsi',
            'lat',
            'lng',
            'tokopedia_url',
            'shopee_url',
            'tiktok_url',
            'operating_hours',
            'is_on_holiday',
            'allow_social_promo',
            'nib_number',
            'shipping_methods',
            'payment_methods',
            'auto_reply_message',
        ]);

        if ($request->hasFile('foto_usaha')) {
            $path = $this->optimizeAndStore($request->file('foto_usaha'), 'umkm/usaha');
            $data['foto_usaha'] = $path;
        }

        $umkm->update($data);

        return back()->with('success', 'Profil usaha berhasil diperbarui.');
    }

    public function storeProduct(Request $request, $token)
    {
        $umkm = Umkm::where('manage_token', $token)->firstOrFail();

        $validated = $request->validate([
            'nama_produk' => 'required|string|max:255',
            'harga' => 'required|numeric|min:0',
            'satuan_harga' => 'nullable|string|max:50',
            'deskripsi' => 'nullable|string|max:5000',
            'foto_produk' => 'nullable|image|max:2048',
            'stock' => 'nullable|integer|min:0',
            'sku' => 'nullable|string|max:100',
            'weight' => 'nullable|numeric|min:0',
            'is_preorder' => 'nullable|boolean',
            'discount_price' => 'nullable|numeric|min:0',
            'discount_percentage' => 'nullable|numeric|min:0|max:100',
        ]);

        unset($validated['foto_produk']);
        $validated['stock'] = $validated['stock'] ?? 0;
        $validated['weight'] = $validated['weight'] ?? 0;
        $validated['is_preorder'] = $request->boolean('is_preorder');

        $product = new UmkmProduct($validated);
        $product->umkm_id = $umkm->id;
        $product->is_available = true;

        if ($request->hasFile('foto_produk')) {
            $path = $this->optimizeAndStore($request->file('foto_produk'), 'umkm/products');
            $product->foto_produk = $path;
        }

        $product->save();

        return back()->with('success', 'Produk berhasil ditambahkan.');
    }

    public function updateProduct(Request $request, $token, $productId)
    {
        $umkm = Umkm::where('manage_token', $token)->firstOrFail();
        $product = UmkmProduct::where('umkm_id', $umkm->id)->findOrFail($productId);

        $validated = $request->validate([
            'nama_produk' => 'required|string|max:255',
            'harga' => 'required|numeric|min:0',
            'satuan_harga' => 'nullable|string|max:50',
            'deskripsi' => 'nullable|string|max:5000',
            'foto_produk' => 'nullable|image|max:2048',
            'stock' => 'nullable|integer|min:0',
            'sku' => 'nullable|string|max:100',
            'weight' => 'nullable|numeric|min:0',
            'is_preorder' => 'nullable|boolean',
            'discount_price' => 'nullable|numeric|min:0',
            'discount_percentage' => 'nullable|numeric|min:0|max:100',
        ]);

        unset($validated['foto_produk']);
        $data = $validated;
        $data['stock'] = $data['stock'] ?? $product->stock ?? 0;
        $data['weight'] = $data['weight'] ?? $product->weight ?? 0;
        $data['is_preorder'] = $request->boolean('is_preorder');

        if ($request->hasFile('foto_produk')) {
            // Optional: delete old photo
            $path = $this->optimizeAndStore($request->file('foto_produk'), 'umkm/products');
            $data['foto_produk'] = $path;
        }

        $product->update($data);

        return back()->with('success', 'Produk berhasil diperbarui.');
    }

    public function deleteProduct($token, $productId)
    {
        $umkm = Umkm::where('manage_token', $token)->firstOrFail();
        $product = UmkmProduct::where('umkm_id', $umkm->id)->findOrFail($productId);
        $product->delete();

        return back()->with('success', 'Produk berhasil dihapus.');
    }

    public function toggleProductAvailability($token, $productId)
    {
        $umkm = Umkm::where('manage_token', $token)->firstOrFail();
        $product = UmkmProduct::where('umkm_id', $umkm->id)->findOrFail($productId);

        $product->is_available = ! $product->is_available;
        $product->save();

        return back()->with('success', 'Status ketersediaan produk diperbarui.');
    }

    public function allProducts(Request $request)
    {
        $query = UmkmProduct::whereHas('umkm', function ($q) {
            $q->where('status', Umkm::STATUS_AKTIF);
        });

        if ($request->filled('q')) {
            $q = trim((string) $request->query('q'));
            $query->where(function ($sub) use ($q) {
                $sub->where('nama_produk', 'like', '%'.$q.'%')
                    ->orWhere('deskripsi', 'like', '%'.$q.'%');
            });
        }

        $products = $query->latest()->paginate(16);

        return view('public.umkm_rakyat.all_products', compact('products'));
    }

    public function nearby(Request $request)
    {
        // Simple placeholder for nearby logic
        // In real app, we'd use lat/lng from request
        $umkms = Umkm::where('status', Umkm::STATUS_AKTIF)->latest()->paginate(12);

        return view('public.umkm_rakyat.nearby', compact('umkms'));
    }

    public function login()
    {
        return view('public.umkm_rakyat.login');
    }

    public function sendAccessLink(Request $request)
    {
        $request->validate([
            'no_wa' => 'required|string|max:20',
        ]);

        // Normalize phone number (remove non-digits)
        $inputWa = preg_replace('/[^0-9]/', '', $request->no_wa);

        // Try to find UMKM by exact match or similar (handling 0 vs 62)
        $umkm = Umkm::where('no_wa', 'like', '%'.$inputWa.'%')
            ->orWhere('no_wa', 'like', '%'.ltrim($inputWa, '0').'%')
            ->first();

        if ($umkm) {
            $waStatus = $this->sendWhatsAppMagicLink($umkm);

            // Jika bot offline, kita arahkan langsung (HANYA untuk bypass darurat/testing)
            if (! $waStatus['success']) {
                return redirect($waStatus['url'])->with('warning', 'Bot WhatsApp Sedang Offline. Anda dialihkan langsung ke Dasbor melalui mode Bypass.');
            }

            return view('public.umkm_rakyat.login_success', compact('umkm'));
        }

        return back()->with('error', 'Nomor WhatsApp tidak ditemukan. Pastikan Anda sudah mendaftar.');
    }

    /**
     * Kirim Magic Link via WhatsApp
     */
    private function sendWhatsAppMagicLink($umkm)
    {
        $dashboardUrl = route('umkm_rakyat.manage', $umkm->manage_token);

        try {
            $wahaSettings = WahaN8nSetting::getSettings();

            if (! $wahaSettings || ! $wahaSettings->isBotOperational()) {
                return ['success' => false, 'url' => $dashboardUrl];
            }

            // Normalize phone: strip leading 0, ensure starts with 62
            $phone = preg_replace('/[^0-9]/', '', $umkm->no_wa);
            if (str_starts_with($phone, '0')) {
                $phone = '62'.substr($phone, 1);
            } elseif (! str_starts_with($phone, '62')) {
                $phone = '62'.$phone;
            }

            $message = "🔐 *Info Akses Dasbor UMKM*\n\n".
                       "Halo *{$umkm->nama_pemilik}*,\n".
                       "Seseorang (atau Anda sendiri) meminta akses untuk mengelola etalase toko *{$umkm->nama_usaha}* di portal Kecamatan Digital.\n\n".
                       "Klik tautan aman di bawah ini untuk masuk ke Dashboard langsung tanpa password:\n".
                       "{$dashboardUrl}\n\n".
                       '_PENTING: Link ini adalah akses sensitif yang mengizinkan pengeditan data produk toko Anda. JANGAN BAGIKAN link ini kepada siapa pun._';

            // Gunakan WhatsAppManager agar kompatibel dengan GOWA & WAHA
            $sent = app(WhatsAppManager::class)->send($phone, $message);

            return ['success' => (bool) $sent, 'url' => $dashboardUrl];
        } catch (\Exception $e) {
            Log::error('WA Magic Link gagal dikirim untuk UMKM: '.$e->getMessage());

            return ['success' => false, 'url' => $dashboardUrl];
        }
    }
}

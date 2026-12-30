<?php

namespace App\Http\Controllers;

use App\Models\AppProfile;
use App\Models\Loker;
use App\Models\PelayananFaq;
use App\Models\UmkmLocal;
use App\Models\WorkDirectory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class ExternalApiController extends Controller
{
    /**
     * Get base URL from AppProfile (dynamic per kecamatan)
     * Menggunakan field 'public_url' yang sudah ada di AppProfile
     */
    private function getBaseUrl(): string
    {
        return rtrim(
            AppProfile::first(['public_url'])?->public_url ?? (config('services.app_defaults.public_base_url') ?: config('app.url')),
            '/'
        );
    }

    /**
     * Get region name from AppProfile
     */
    private function getRegionName(): string
    {
        return AppProfile::first(['region_name'])?->region_name ?? config('services.app_defaults.kecamatan_name', 'Kecamatan');
    }

    /**
     * Mask phone number for privacy
     * Format: 0812xxxx890
     */
    private function maskPhone(string $phone): string
    {
        $phone = preg_replace('/[^0-9]/', '', $phone) ?? '';

        if ($phone === '') {
            return '';
        }

        if (strlen($phone) <= 4) {
            return str_repeat('x', strlen($phone));
        }

        if (strlen($phone) < 10) {
            return substr($phone, 0, 2).'xxxx'.substr($phone, -2);
        }

        return substr($phone, 0, 4).'xxxx'.substr($phone, -3);
    }

    /**
     * Search UMKM for WhatsApp Bot
     * With security filtering and phone masking
     */
    public function searchUmkm(Request $request)
    {
        $query = trim($request->query('q', ''));

        $umkms = UmkmLocal::where('is_active', true)
            ->where('is_verified', true)
            ->where('is_flagged', false)
            ->where('module', UmkmLocal::MODULE_UMKM)
            ->when($query && $query !== 'semua', function ($q) use ($query) {
                $q->where(function ($sub) use ($query) {
                    $sub->where('name', 'like', "%{$query}%")
                        ->orWhere('product', 'like', "%{$query}%")
                        ->orWhere('description', 'like', "%{$query}%")
                        ->orWhere('address', 'like', "%{$query}%");
                });
            })
            ->latest()
            ->limit(5)
            ->get();

        $data = $umkms->map(function ($item) {
            return [
                'name' => $item->name,
                'product' => $item->product,
                'address' => $item->address ?? $this->getRegionName(),
                'contact_wa' => $this->maskPhone($item->contact_wa),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
            'count' => $data->count(),
            'website_link' => $this->getBaseUrl().'/umkm',
        ]);
    }

    /**
     * Search Jasa/Services for WhatsApp Bot
     * With security filtering and phone masking
     */
    public function searchJasa(Request $request)
    {
        $query = trim($request->query('q', ''));

        $jasas = UmkmLocal::where('is_active', true)
            ->where('is_verified', true)
            ->where('is_flagged', false)
            ->where('module', UmkmLocal::MODULE_JASA)
            ->when($query && $query !== 'semua', function ($q) use ($query) {
                $q->where(function ($sub) use ($query) {
                    $sub->where('name', 'like', "%{$query}%")
                        ->orWhere('product', 'like', "%{$query}%")
                        ->orWhere('description', 'like', "%{$query}%")
                        ->orWhere('address', 'like', "%{$query}%");
                });
            })
            ->latest()
            ->limit(5)
            ->get();

        $data = $jasas->map(function ($item) {
            return [
                'name' => $item->name,
                'product' => $item->product,
                'address' => $item->address ?? $this->getRegionName(),
                'contact_wa' => $this->maskPhone($item->contact_wa),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
            'count' => $data->count(),
            'website_link' => $this->getBaseUrl().'/jasa',
        ]);
    }

    /**
     * Search Job Vacancies (Loker) for WhatsApp Bot
     * With security filtering and phone masking
     */
    public function searchLoker(Request $request)
    {
        $query = trim($request->query('q', ''));

        $lokers = Loker::where('status', Loker::STATUS_AKTIF)
            ->where('is_verified', true)
            ->where('is_flagged', false)
            ->when($query && $query !== 'semua', function ($q) use ($query) {
                $q->where(function ($sub) use ($query) {
                    $sub->where('title', 'like', "%{$query}%")
                        ->orWhere('job_category', 'like', "%{$query}%")
                        ->orWhere('description', 'like', "%{$query}%");
                });
            })
            ->latest()
            ->limit(5)
            ->get();

        $data = $lokers->map(function ($item) {
            $desaName = $item->nama_desa_manual ?? ($item->desa ? $item->desa->name : $this->getRegionName());

            return [
                'title' => $item->title,
                'job_category' => $item->job_category,
                'company' => $item->description ? substr(strip_tags($item->description), 0, 50).'...' : '-',
                'location' => $desaName,
                'work_time' => $item->work_time ?? '-',
                'contact_wa' => $this->maskPhone($item->contact_wa),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
            'count' => $data->count(),
            'website_link' => $this->getBaseUrl().'/loker',
        ]);
    }

    /**
     * Search FAQ for WhatsApp Bot
     * With module filtering
     */
    public function searchFaq(Request $request)
    {
        $query = trim($request->query('q', ''));
        $module = $request->query('module', 'pelayanan');

        $faqs = PelayananFaq::query()
            ->where('is_active', true)
            ->where('module', $module)
            ->when($query, function ($q) use ($query) {
                $q->where(function ($sub) use ($query) {
                    $sub->where('question', 'like', "%{$query}%")
                        ->orWhere('answer', 'like', "%{$query}%")
                        ->orWhere('keywords', 'like', "%{$query}%")
                        ->orWhere('category', 'like', "%{$query}%");
                });
            })
            ->orderBy('priority', 'desc')
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        $data = $faqs->map(function ($item) {
            return [
                'category' => $item->category,
                'question' => $item->question,
                'answer' => $item->answer,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
            'count' => $data->count(),
            'module' => $module,
        ]);
    }

    /**
     * Get Bot Configuration (AI Status, etc.)
     */
    public function getConfig()
    {
        $profile = AppProfile::first(['whatsapp_bot_number', 'is_ai_active']);

        return response()->json([
            'success' => true,
            'data' => [
                'is_ai_active' => (bool) ($profile->is_ai_active ?? false),
                'bot_number' => $profile->whatsapp_bot_number ?? '',
                'ai_message' => 'admin bisa menggunakan ai untuk memori agar lebih sempurna',
            ],
        ]);
    }

    /**
     * Verify owner PIN
     *
     * POST /api/v1/external/owner/verify-pin
     */
    public function verifyOwnerPin(Request $request)
    {
        $validated = $request->validate([
            'phone' => 'required|string',
            'pin' => 'required|string|size:6',
        ]);

        $phone = preg_replace('/[^0-9]/', '', $validated['phone']);
        $rateKey = 'owner_pin_verify:'.sha1($phone);
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            return response()->json([
                'success' => false,
                'message' => 'Terlalu banyak percobaan PIN. Silakan coba lagi nanti.',
            ], 429);
        }

        $phoneVariants = $this->getPhoneVariants($phone);

        $pinMatches = function (?string $storedPin) use ($validated): bool {
            if (empty($storedPin)) {
                return false;
            }

            return str_starts_with($storedPin, '$2y$')
                ? Hash::check($validated['pin'], $storedPin)
                : hash_equals($storedPin, (string) $validated['pin']);
        };

        // Check UMKM/Jasa (supports both bcrypt hashed & legacy plaintext PIN)
        $umkm = UmkmLocal::whereIn('contact_wa', $phoneVariants)
            ->get()
            ->first(fn ($item) => $pinMatches($item->owner_pin));

        if ($umkm) {
            RateLimiter::clear($rateKey);

            return response()->json([
                'success' => true,
                'data' => [
                    'owner_phone' => $phone,
                    'listing_id' => $umkm->id,
                    'listing_type' => $umkm->module ?? 'umkm',
                    'listing_name' => $umkm->name,
                ],
            ]);
        }

        // Check Loker (supports both bcrypt hashed & legacy plaintext PIN)
        $loker = Loker::whereIn('contact_wa', $phoneVariants)
            ->get()
            ->first(fn ($item) => $pinMatches($item->owner_pin));

        if ($loker) {
            RateLimiter::clear($rateKey);

            return response()->json([
                'success' => true,
                'data' => [
                    'owner_phone' => $phone,
                    'listing_id' => $loker->id,
                    'listing_type' => 'loker',
                    'listing_name' => $loker->title,
                ],
            ]);
        }

        // Check Ekonomi/Jasa (WorkDirectory)
        $economy = WorkDirectory::whereIn('contact_phone', $phoneVariants)
            ->get()
            ->first(fn ($item) => $item->owner_pin && Hash::check($validated['pin'], $item->owner_pin));

        if ($economy) {
            RateLimiter::clear($rateKey);

            return response()->json([
                'success' => true,
                'data' => [
                    'owner_phone' => $phone,
                    'listing_id' => $economy->id,
                    'listing_type' => 'economy',
                    'listing_name' => $economy->job_title,
                ],
            ]);
        }

        RateLimiter::hit($rateKey, 600);

        return response()->json([
            'success' => false,
            'message' => 'PIN salah atau tidak ditemukan',
        ], 401);
    }

    /**
     * Get owner's listings by phone number
     *
     * GET /api/v1/external/owner/listings?phone=6281234567890
     */
    public function getOwnerListings(Request $request)
    {
        $phone = preg_replace('/[^0-9]/', '', $request->query('phone', ''));

        if (empty($phone)) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter phone wajib diisi',
            ], 400);
        }

        // Normalize phone for comparison (handle 08, 628, +628)
        $phoneVariants = $this->getPhoneVariants($phone);

        // Search UMKM
        $umkms = UmkmLocal::whereIn('contact_wa', $phoneVariants)
            ->orWhereIn('owner_phone', $phoneVariants)
            ->get(['id', 'name', 'product', 'is_listed', 'is_active', 'module']);

        $listings = [];

        foreach ($umkms as $umkm) {
            $listings[] = [
                'id' => $umkm->id,
                'type' => $umkm->module ?? 'umkm',
                'name' => $umkm->name,
                'product' => $umkm->product,
                'is_listed' => (bool) $umkm->is_listed,
                'is_active' => (bool) $umkm->is_active,
            ];
        }

        if (empty($listings)) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada listing ditemukan untuk nomor ini',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'owner_phone' => $phone,
                'listings' => $listings,
            ],
        ]);
    }

    /**
     * Toggle listing visibility with PIN verification
     *
     * POST /api/v1/external/owner/toggle-listing
     */
    public function toggleListing(Request $request)
    {
        $validated = $request->validate([
            'listing_id' => 'required|integer',
            'listing_type' => 'required|in:umkm,jasa,loker,economy',
            'action' => 'required|in:open,close',
            'phone' => 'required|string',
            'pin' => 'required|string|size:6',
        ]);

        $phone = preg_replace('/[^0-9]/', '', $validated['phone']);
        $rateKey = 'owner_pin_toggle:'.sha1($phone);
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            return response()->json([
                'success' => false,
                'message' => 'Terlalu banyak percobaan PIN. Silakan coba lagi nanti.',
            ], 429);
        }

        $listing = null;

        if ($validated['listing_type'] === 'umkm' || $validated['listing_type'] === 'jasa') {
            $listing = UmkmLocal::find($validated['listing_id']);
        } elseif ($validated['listing_type'] === 'loker') {
            $listing = Loker::find($validated['listing_id']);
        } elseif ($validated['listing_type'] === 'economy') {
            $listing = WorkDirectory::find($validated['listing_id']);
        }

        if (! $listing) {
            return response()->json([
                'success' => false,
                'message' => 'Listing tidak ditemukan',
            ], 404);
        }

        // Verify PIN
        if (empty($listing->owner_pin)) {
            return response()->json([
                'success' => false,
                'message' => 'PIN pemilik belum diatur untuk listing ini',
            ], 403);
        }

        $pinValid = str_starts_with((string) $listing->owner_pin, '$2y$')
            ? Hash::check($validated['pin'], $listing->owner_pin)
            : hash_equals((string) $listing->owner_pin, (string) $validated['pin']);

        if (! $pinValid) {
            RateLimiter::hit($rateKey, 600);

            return response()->json([
                'success' => false,
                'message' => 'PIN salah',
            ], 401);
        }

        RateLimiter::clear($rateKey);

        // Verify phone ownership
        $phoneVariants = $this->getPhoneVariants($phone);

        $contactField = $validated['listing_type'] === 'economy' ? 'contact_phone' : 'contact_wa';
        if ($listing->$contactField && ! in_array($listing->$contactField, $phoneVariants)) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor tidak sesuai dengan listing',
            ], 403);
        }

        // Toggle status
        $newStatus = $validated['action'] === 'open';

        if ($listing instanceof UmkmLocal) {
            $listing->is_listed = $newStatus;
        } elseif ($listing instanceof Loker) {
            $listing->status = $newStatus ? Loker::STATUS_AKTIF : Loker::STATUS_NONAKTIF;
        } elseif ($listing instanceof WorkDirectory) {
            $listing->status = $newStatus ? 'active' : 'inactive';
        }

        $listing->last_toggle_at = now();
        $listing->save();

        Log::info('Listing toggled via WhatsApp API', [
            'listing_id' => $listing->id,
            'listing_type' => $validated['listing_type'],
            'action' => $validated['action'],
            'new_status' => $newStatus,
            'phone' => $phone,
        ]);

        $listingName = $listing->name ?? $listing->title;

        return response()->json([
            'success' => true,
            'message' => $newStatus
                ? "Lapak \"{$listingName}\" telah dibuka"
                : "Lapak \"{$listingName}\" telah ditutup",
            'data' => [
                'id' => $listing->id,
                'type' => $validated['listing_type'],
                'is_open' => $newStatus,
            ],
        ]);
    }

    /**
     * Generate phone number variants for matching
     */
    private function getPhoneVariants(string $phone): array
    {
        $variants = [$phone];

        // If starts with 08, add 628 variant
        if (str_starts_with($phone, '08')) {
            $variants[] = '62'.substr($phone, 1);
        }

        // If starts with 628, add 08 variant
        if (str_starts_with($phone, '628')) {
            $variants[] = '0'.substr($phone, 2);
        }

        // If starts with +62, add variants without +
        if (str_starts_with($phone, '+62')) {
            $withoutPlus = substr($phone, 1);
            $variants[] = $withoutPlus;
            if (str_starts_with($withoutPlus, '628')) {
                $variants[] = '0'.substr($withoutPlus, 2);
            }
        }

        return array_unique($variants);
    }
}

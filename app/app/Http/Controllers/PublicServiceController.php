<?php

namespace App\Http\Controllers;

use App\Models\MasterLayanan;
use App\Models\PelayananFaq;
use App\Models\PengunjungKecamatan;
use App\Models\PublicService;
use App\Models\PublicServiceAttachment;
use App\Services\DesaConfirmationService;
use App\Services\FaqSearchService;
use App\Services\PortalService;
use App\Services\WhatsApp\AiManagerDispatcher;
use App\Traits\HasWhatsAppNotifications;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PublicServiceController extends Controller
{
    use HasWhatsAppNotifications;

    protected $portalService;

    public function __construct(PortalService $portalService)
    {
        $this->portalService = $portalService;
    }

    public function submit(Request $request)
    {
        // 1. Honeypot check (simple anti-spam)
        if ($request->filled('website')) {
            return response()->json(['message' => 'Spam detected.'], 422);
        }

        // Normalize WhatsApp number early for consistent rate limiting & storage
        $normalizedWa = preg_replace('/[^0-9]/', '', (string) $request->whatsapp);
        if (str_starts_with($normalizedWa, '0')) {
            $normalizedWa = '62'.substr($normalizedWa, 1);
        } elseif ($normalizedWa !== '' && ! str_starts_with($normalizedWa, '62')) {
            $normalizedWa = '62'.$normalizedWa;
        }

        // 2. Rate Limiting (2 reports / 24h per normalized WA number)
        // Only allow chatbox handoff bypass for authenticated internal API requests
        $isChatboxHandoff = $request->input('source') === 'chatbox' && $request->attributes->has('api_token');
        if (! $isChatboxHandoff && $normalizedWa !== '') {
            $suffix = strlen($normalizedWa) >= 10 ? substr($normalizedWa, -10) : $normalizedWa;
            $count = PublicService::where(function ($q) use ($normalizedWa, $suffix) {
                $q->where('whatsapp', $normalizedWa)
                    ->orWhere('whatsapp_suffix', $suffix);
            })
                ->where('created_at', '>=', Carbon::now()->subDay())
                ->count();
            if ($count >= 2) {
                return response()->json(['message' => 'Anda telah mencapai batas pengiriman laporan hari ini. Silakan coba lagi besok.'], 429);
            }
        }

        // 3. Security Keyword filtering (Soft redirection to SP4N-LAPOR)
        $isHandoff = Str::startsWith($request->uraian, '[Diteruskan dari Bot FAQ]') ||
                     Str::startsWith($request->uraian, '[Chatbot]') ||
                     $request->input('source') === 'chatbox';
        $forceSubmit = $request->boolean('force_submit', false);
        $categoryInput = $request->input('category', PublicService::CATEGORY_PELAYANAN);

        if (! $isHandoff && ! $forceSubmit) {
            // 4. SIAK keyword filtering (only for non-complaint service requests so complaints about KTP/KK still enter inbox)
            if ($categoryInput !== PublicService::CATEGORY_PENGADUAN) {
                $securityKeywords = ['korupsi', 'suap', 'pencurian', 'pidana', 'dana desa'];
                foreach ($securityKeywords as $keyword) {
                    if (Str::contains(strtolower((string) $request->uraian), $keyword)) {
                        return response()->json([
                            'type' => 'security_referral',
                            'message' => 'Informasi: Untuk laporan terkait indikasi tata kelola keuangan atau penyimpangan berat, disarankan menggunakan kanal resmi SP4N-LAPOR! demi perlindungan data Anda.',
                            'link' => 'https://lapor.go.id',
                        ], 200);
                    }
                }

                $siakKeywords = ['ktp', 'kk', 'kartu keluarga', 'akta', 'capil', 'siak', 'domisili'];
                foreach ($siakKeywords as $keyword) {
                    if (Str::contains(strtolower((string) $request->uraian), $keyword)) {
                        return response()->json([
                            'type' => 'siak_referral',
                            'message' => 'Informasi: Untuk layanan kependudukan (KTP, KK, Akta), silakan merujuk ke portal resmi SIAK atau layanan Dispendukcapil Kabupaten.',
                            'link' => 'https://siakterpusat.kemendagri.go.id',
                        ], 200);
                    }
                }
            }
        }

        // 5. FAQ Logic Integration (only for non-complaint requests so citizen complaints are never blocked by FAQ)
        if ($categoryInput !== PublicService::CATEGORY_PENGADUAN && $request->filled('uraian') && ! $forceSubmit && ! $isHandoff) {
            $userQuestion = strtolower($request->uraian);
            $matchingFaq = PelayananFaq::where('is_active', true)->get()->first(function ($faq) use ($userQuestion) {
                $keywords = explode(',', strtolower($faq->keywords));
                foreach ($keywords as $kw) {
                    if (trim($kw) !== '' && str_contains($userQuestion, trim($kw))) {
                        return true;
                    }
                }

                return false;
            });

            if ($matchingFaq) {
                return response()->json([
                    'type' => 'faq_match',
                    'question' => $matchingFaq->question,
                    'message' => "Jawaban Otomatis:\n".$matchingFaq->answer."\n\nInformasi ini bersifat umum. Jika Anda masih ingin mengirim laporan resmi, silakan tekan kirim ulang atau tambahkan detail lainnya.",
                    'answer' => $matchingFaq->answer,
                    'can_force_submit' => true,
                ], 200);
            }
        }

        // 5. Validation
        $validator = Validator::make($request->all(), [
            'category' => 'nullable|in:pelayanan,pengaduan,umkm,loker',
            'jenis_layanan' => 'required|string',
            'desa_id' => 'nullable|string', // Changed to string to handle '999'
            'nama_pemohon' => 'nullable|string|max:255',
            'nik' => 'nullable|string|max:16',
            'uraian' => 'required|string|max:1000',
            'whatsapp' => 'required|string|regex:/^[0-9+]+$/',
            'foto' => 'nullable|array|max:10',
            'foto.*' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
            'privacy_type' => 'nullable|in:normal,rahasia,anonim',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // 5b. Hard Gate: Permohonan layanan berkas/Adminduk wajib melampirkan dokumen persyaratan
        $category = $request->input('category', PublicService::CATEGORY_PELAYANAN);
        if ($category === PublicService::CATEGORY_PELAYANAN && ! $isHandoff) {
            $uploadedFiles = array_values(array_filter(
                (array) $request->file('foto', []),
                fn ($f) => $f && $f->isValid()
            ));

            if (count($uploadedFiles) === 0) {
                $matchedMaster = MasterLayanan::where('is_active', true)
                    ->where(function ($q) use ($request) {
                        $q->where('nama_layanan', $request->jenis_layanan)
                            ->orWhere('slug', strtolower((string) $request->jenis_layanan));
                    })
                    ->first();

                $reqHint = '';
                if ($matchedMaster && ! empty($matchedMaster->attachment_requirements)) {
                    $reqHint = ' Syarat wajib: '.implode(', ', (array) $matchedMaster->attachment_requirements).'.';
                }

                return response()->json([
                    'message' => 'Permohonan layanan belum dapat diproses karena belum ada dokumen persyaratan yang dilampirkan.'.$reqHint,
                    'errors' => [
                        'foto' => ['Wajib melampirkan minimal 1 foto/scan dokumen persyaratan asli sesuai ketentuan layanan.'.$reqHint],
                    ],
                ], 422);
            }
        }

        $desaId = $request->desa_id;
        if ($desaId == '999') {
            $desaId = null;
        }

        // Mask data if Anonim
        $namaPemohon = $request->nama_pemohon ?? 'Warga (Web)';
        $nik = $request->nik;
        // Classify urgency & sensitivity for complaints
        $classification = ($category === PublicService::CATEGORY_PENGADUAN)
            ? PublicService::classifyComplaintText((string) $request->uraian)
            : ['urgency' => PublicService::URGENCY_NORMAL, 'is_sensitive' => false];

        $privacyType = $request->input('privacy_type', PublicService::PRIVACY_NORMAL);
        if ($classification['is_sensitive'] && $privacyType === PublicService::PRIVACY_NORMAL) {
            $privacyType = PublicService::PRIVACY_RAHASIA;
        }

        if ($privacyType === PublicService::PRIVACY_ANONIM) {
            $namaPemohon = 'ANONIM';
            $nik = null;
        }

        // 6. Create record, guest book entry & attachments atomically inside DB transaction
        $storedPaths = [];
        try {
            $service = DB::transaction(function () use ($request, $namaPemohon, $nik, $desaId, $normalizedWa, $privacyType, $classification, $category, &$storedPaths) {
                $created = PublicService::create([
                    'uuid' => (string) Str::uuid(),
                    'nama_pemohon' => $namaPemohon,
                    'nik' => $nik,
                    'desa_id' => $desaId,
                    'jenis_layanan' => $request->jenis_layanan,
                    'uraian' => $request->uraian,
                    'whatsapp' => $normalizedWa ?: $request->whatsapp,
                    'is_agreed' => $request->boolean('is_agreed', true),
                    'ip_address' => $request->ip(),
                    'status' => PublicService::STATUS_MENUNGGU,
                    'category' => $category,
                    'source' => $request->input('source', 'web_form'),
                    'privacy_type' => $privacyType,
                    'urgency' => $classification['urgency'],
                    'is_sensitive' => $classification['is_sensitive'],
                ]);

                // 6b. GUEST BOOK INTEGRATION: Create record in pengunjung_kecamatan
                // Hormati privasi pelapor anonim/rahasia agar nama & NIK asli tidak bocor ke buku tamu
                if ($privacyType === PublicService::PRIVACY_NORMAL && ! $classification['is_sensitive']) {
                    try {
                        PengunjungKecamatan::create([
                            'nama' => $namaPemohon,
                            'nik' => $nik,
                            'desa_asal_id' => $desaId,
                            'alamat_luar' => ($request->desa_id == '999') ? 'Luar Wilayah '.appProfile()->full_region_name : null,
                            'no_hp' => $normalizedWa ?: $request->whatsapp,
                            'tujuan_bidang' => 'Pelayanan Umum', // Aligned with visitor dropdown
                            'keperluan' => '['.$request->jenis_layanan.'] '.$request->uraian,
                            'jam_datang' => now(),
                            'status' => 'menunggu',
                        ]);
                    } catch (\Exception $e) {
                        \Log::error('Gagal mencatat buku tamu (PublicService): '.$e->getMessage());
                    }
                }

                // 7. Handle uploads (Dynamic Multi-File)
                if ($request->hasFile('foto')) {
                    $files = $request->file('foto');
                    $labels = $request->input('foto_labels', []);

                    foreach ($files as $i => $file) {
                        if ($file && $file->isValid()) {
                            $filename = $file->hashName();
                            $subFolder = ($category === PublicService::CATEGORY_PENGADUAN)
                                ? 'private/pengaduan/'.now('Asia/Jakarta')->format('Y/m').'/'.$created->id
                                : 'private/public_services/'.$created->id;
                            $path = $file->storeAs($subFolder, $filename, 'local');
                            $storedPaths[] = $path;
                            $label = $labels[$i] ?? 'Berkas '.($i + 1);
                            $sha256 = is_file($file->getRealPath()) ? hash_file('sha256', $file->getRealPath()) : null;
                            $originalName = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', '', basename(str_replace('\\', '/', (string) $file->getClientOriginalName()))) ?? ''), 0, 200) ?: 'lampiran';

                            PublicServiceAttachment::create([
                                'public_service_id' => $created->id,
                                'label' => $label,
                                'file_path' => $path,
                                'original_name' => $originalName,
                                'file_type' => $file->getMimeType() ?: 'application/octet-stream',
                                'file_sha256' => $sha256,
                                'uploaded_by_role' => 'pelapor',
                            ]);

                            // Fallback for old system (Keep first 2 as file_path_1 and file_path_2 for basic compatibility)
                            if ($i === 0) {
                                $created->update(['file_path_1' => $path]);
                            }
                            if ($i === 1) {
                                $created->update(['file_path_2' => $path]);
                            }
                        }
                    }
                }

                return $created;
            });
        } catch (\Throwable $e) {
            foreach ($storedPaths as $p) {
                Storage::disk('local')->delete($p);
            }
            throw $e;
        }

        // 8. Send WhatsApp notification to reporter, operator & OLD village confirmation after commit
        DB::afterCommit(function () use ($service) {
            try {
                $fresh = PublicService::with('desa')->find($service->id);
                if (! $fresh) {
                    return;
                }
                $this->portalService->sendComplaintConfirmation($fresh);
                $this->sendToOperator($fresh);
                app(DesaConfirmationService::class)->initiateIfRequired($fresh);
            } catch (\Exception $e) {
                \Log::warning('WA notification gagal (non-fatal): '.$e->getMessage());
            }
        });

        $responseMessage = $service->is_sensitive
            ? 'Terima kasih. Laporan Anda telah kami catat secara RAHASIA (identitas dilindungi) dengan PIN Lacak: '.$service->tracking_code.' dan diteruskan langsung ke Pimpinan Kecamatan. Anda juga dapat memantau melalui jalur nasional SP4N-LAPOR! di https://www.lapor.go.id.'
            : 'Terima kasih. Laporan Anda telah kami terima dengan PIN Lacak: '.$service->tracking_code.'. Estimasi tindak lanjut maksimal 2x24 jam.';

        return response()->json([
            'message' => $responseMessage,
            'uuid' => $service->uuid,
            'tracking_code' => $service->tracking_code,
            'is_sensitive' => (bool) $service->is_sensitive,
            'receipt_url' => route('receipt.download', $service->uuid),
            'tracking_url' => route('public.tracking').'?q='.$service->tracking_code,
        ]);
    }

    // Deleted old __construct and faqSearch logic moved below if needed

    public function faqSearch(Request $request)
    {
        // Use injected service instead of standalone
        $faqSearchService = app(FaqSearchService::class);
        $query = $request->query('q', '');
        $data = $faqSearchService->search($query);

        // Adjust for legacy frontend expectation if necessary
        if ($data['found'] && ! isset($data['multiple'])) {
            $data['multiple'] = false;
        }

        return response()->json($data);
    }

    /**
     * Public Tracking Page
     */
    public function trackingPage()
    {
        $masterLayanan = MasterLayanan::where('is_active', true)
            ->orderBy('urutan')
            ->get();

        return view('public.layanan', compact('masterLayanan'));
    }

    /**
     * Check Status via WA, PIN or UUID
     */
    public function checkStatus(Request $request)
    {
        $request->validate([
            'identifier' => 'required|string',
            'whatsapp' => 'nullable|string',
        ]);

        try {
            $identifier = ltrim(trim($request->identifier), '#');
            $upperIdentifier = strtoupper($identifier);
            $inputWa = $request->whatsapp ? preg_replace('/[^0-9]/', '', $request->whatsapp) : null;
            $cleanInput = preg_replace('/[^0-9]/', '', $identifier);

            // 1. Build Universal Query
            $query = PublicService::query();

            // Check for UUID format
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $identifier)) {
                $query->where('uuid', $identifier);
            }
            // Check for legacy 6-digit PIN or 8-character alphanumeric tracking code
            elseif (preg_match('/^[0-9]{6}$/', $identifier) || preg_match('/^[A-Z0-9]{8}$/', $upperIdentifier)) {
                $query->whereRaw('UPPER(tracking_code) = ?', [$upperIdentifier]);
            }
            // Check for Phone (>= 9 digits)
            elseif (strlen($cleanInput) >= 9) {
                $suffix = substr($cleanInput, -10);
                $query->where(function ($q) use ($suffix, $cleanInput) {
                    $q->where('whatsapp_suffix', $suffix)
                        ->orWhere('whatsapp', 'like', "%$cleanInput%");
                });
            } else {
                return response()->json([
                    'found' => false,
                    'message' => 'Format identitas tidak dikenali. Gunakan Kode Lacak 8 karakter, PIN 6 digit lama, UUID, atau No. WhatsApp.',
                ], 400);
            }

            $service = $query->with(['desa', 'handler', 'histories'])
                ->latest()
                ->first();

            if (! $service) {
                return response()->json([
                    'found' => false,
                    'message' => 'Berkas tidak ditemukan. Mohon periksa kembali Kode Lacak, PIN, atau nomor WhatsApp Anda.',
                ], 404);
            }

            // 2. Security Verification (2-factor: wajib cocokkan Kode Lacak/UUID + No. WhatsApp penuh)
            $ownerPhone = preg_replace('/[^0-9]/', '', (string) $service->whatsapp);
            $normOwner = str_starts_with($ownerPhone, '0') ? '62'.substr($ownerPhone, 1) : $ownerPhone;
            $isPhoneOnlyIdentifier = strlen($cleanInput) >= 9
                && ! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $identifier)
                && ! preg_match('/^[0-9]{6}$/', $identifier)
                && ! preg_match('/^[A-Z0-9]{8}$/', $upperIdentifier);

            if ($isPhoneOnlyIdentifier) {
                return response()->json([
                    'found' => false,
                    'auth_required' => true,
                    'message' => 'Demi keamanan data pribadi, pelacakan berkas wajib menggunakan Kode Lacak (8 karakter) atau PIN beserta Nomor WhatsApp pendaftar.',
                ], 403);
            }

            if (! $inputWa) {
                return response()->json([
                    'found' => false,
                    'auth_required' => true,
                    'message' => 'Untuk keamanan, masukkan Nomor WhatsApp lengkap yang digunakan saat mendaftar.',
                ], 403);
            }

            $normInput = str_starts_with($inputWa, '0') ? '62'.substr($inputWa, 1) : $inputWa;
            $isMatch = ($normOwner !== '' && $normInput === $normOwner);

            if (! $isMatch) {
                return response()->json([
                    'found' => false,
                    'auth_required' => true,
                    'message' => 'Kombinasi Kode Lacak dan Nomor WhatsApp tidak cocok. Pastikan nomor WA lengkap sudah benar.',
                ], 403);
            }

            return response()->json($this->buildStatusResponse($service));

        } catch (\Exception $e) {
            \Log::error('Tracking Error: '.$e->getMessage(), [
                'has_code' => $request->filled('code'),
            ]);

            return response()->json([
                'found' => false,
                'message' => 'Gagal memuat status berkas. Silakan coba beberapa saat lagi.',
            ], 500);
        }
    }

    /**
     * Build standardized status response
     */
    protected function buildStatusResponse(PublicService $service): array
    {
        $response = [
            'found' => true,
            'uuid' => $service->uuid,
            'tracking_code' => $service->tracking_code,
            'jenis_layanan' => $service->jenis_layanan,
            'status' => $service->status,
            'status_label' => $service->status_label,
            'status_color' => $service->status_color,
            'created_at' => $service->created_at->format('d M Y, H:i'),
            'privacy_type' => $service->privacy_type,
            'nama_pemohon' => ($service->privacy_type === 'anonim') ? 'ANONIM' : $service->nama_pemohon,
            'public_response' => $service->effective_public_response,
            'completion_type' => $service->completion_type,
            'rating' => $service->rating,
            'citizen_feedback' => $service->citizen_feedback,
            'feedback_at' => $service->feedback_at ? $service->feedback_at->format('d M Y, H:i') : null,
            'histories' => $service->histories->map(function ($h) {
                return [
                    'status_to' => $h->status_to_label,
                    'comment' => $h->comment,
                    'created_at' => $h->created_at->format('d M Y, H:i'),
                    'action_type' => $h->action_type,
                ];
            }),
        ];

        // Digital completion (serve via expiring temporary signed URL, never direct public storage URL)
        if ($service->completion_type === 'digital' && $service->result_file_path && ! $service->result_purged_at) {
            $expiresAt = ($service->result_expires_at && $service->result_expires_at->isFuture())
                ? $service->result_expires_at
                : now()->addDays(7);
            $response['download_url'] = URL::temporarySignedRoute(
                'public.service.download-result',
                $expiresAt,
                ['service' => $service->id]
            );
            $response['download_expires_at'] = $expiresAt->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB';
        } elseif ($service->completion_type === 'digital' && $service->result_purged_at) {
            $response['result_purged'] = true;
        }

        // Physical completion
        if ($service->completion_type === 'physical') {
            $response['pickup_info'] = [
                'ready_at' => $service->ready_at?->format('d M Y, H:i'),
                'pickup_person' => $service->pickup_person,
                'pickup_notes' => $service->pickup_notes,
            ];
        }

        return $response;
    }

    /**
     * Serve Dukcapil result PDF securely via temporary signed URL with download cap & tracking.
     */
    public function downloadResult(Request $request, PublicService $service)
    {
        if ($service->result_purged_at || empty($service->result_file_path)) {
            abort(410, 'Dokumen hasil telah melewati masa retensi privasi dan dihapus otomatis dari server. Hubungi petugas kecamatan bila memerlukan salinan ulang.');
        }

        if ((int) $service->result_download_count >= 5) {
            abort(403, 'Batas maksimal unduhan (5 kali) telah tercapai demi keamanan privasi. Hubungi petugas kecamatan bila memerlukan salinan ulang.');
        }

        $rel = (string) $service->result_file_path;
        if (str_contains($rel, '..')) {
            abort(404);
        }

        $disk = null;
        if (Storage::disk('local')->exists($rel)) {
            $disk = 'local';
        } elseif (Storage::disk('public')->exists($rel)) {
            // Backward compatibility for legacy tickets stored before private migration
            $disk = 'public';
        }

        if (! $disk) {
            abort(404, 'File dokumen hasil tidak ditemukan.');
        }

        $service->update([
            'result_downloaded_at' => $service->result_downloaded_at ?? now(),
            'result_download_count' => (int) $service->result_download_count + 1,
        ]);

        $full = Storage::disk($disk)->path($rel);
        $safeName = 'dokumen_hasil_'.preg_replace('/[^A-Za-z0-9_-]/', '', (string) $service->uuid).'.pdf';

        return response()->file($full, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$safeName.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Store PublicService from WhatsApp API Gateway
     * Called by the WhatsApp automation system via REST API
     */
    public function storeFromWhatsapp(Request $request)
    {
        // Validate incoming data from WhatsApp API
        $validator = Validator::make($request->all(), [
            'uuid' => 'required|string|unique:public_services,uuid',
            'category' => 'required|in:pengaduan,pelayanan,umkm,loker',
            'whatsapp' => 'required|string',
            'nama_pemohon' => 'required|string|max:255',
            'uraian' => 'required|string',
            'jenis_layanan' => 'required|string',
            'status' => 'nullable|string',
            'source' => 'nullable|string',
            'desa_id' => 'nullable|integer|exists:desa,id',
            'nama_desa_manual' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            // Create PublicService record
            $service = PublicService::create([
                'uuid' => $request->uuid,
                'category' => $request->category,
                'source' => $request->input('source', 'whatsapp'),
                'whatsapp' => $request->whatsapp,
                'nama_pemohon' => $request->nama_pemohon,
                'uraian' => $request->uraian,
                'jenis_layanan' => $request->jenis_layanan,
                'status' => $request->input('status', PublicService::STATUS_MENUNGGU),
                'desa_id' => $request->desa_id,
                'nama_desa_manual' => $request->nama_desa_manual,
                'ip_address' => $request->ip(),
            ]);

            // Log successful creation without raw PII
            $rawWa = (string) $service->whatsapp;
            $maskedWa = strlen($rawWa) >= 7
                ? substr($rawWa, 0, 4).'xxxx'.substr($rawWa, -3)
                : '[redacted]';
            \Log::info('WhatsApp message received and stored', [
                'service_id' => $service->id,
                'category' => $service->category,
                'phone_masked' => $maskedWa,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'WhatsApp message successfully stored. Tracking PIN: '.$service->tracking_code,
                'data' => [
                    'id' => $service->id,
                    'uuid' => $service->uuid,
                    'tracking_code' => $service->tracking_code,
                    'category' => $service->category,
                    'status' => $service->status,
                ],
            ], 201);

        } catch (\Exception $e) {
            \Log::error('Failed to store WhatsApp message', [
                'error' => $e->getMessage(),
                'category' => $request->input('category'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to store message',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error',
            ], 500);
        }
    }

    /**
     * Submit feedback/rating for a completed service
     */
    public function submitFeedback(Request $request, $uuid)
    {
        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'citizen_feedback' => 'nullable|string|max:500',
        ]);

        $service = PublicService::where('uuid', $uuid)->firstOrFail();

        if ($service->status !== PublicService::STATUS_SELESAI) {
            return response()->json(['message' => 'Penilaian hanya dapat diberikan setelah layanan berstatus selesai.'], 422);
        }

        // Prevent double feedback
        if ($service->feedback_at) {
            return response()->json(['message' => 'Anda sudah memberikan penilaian untuk layanan ini.'], 422);
        }

        $service->update([
            'rating' => $request->rating,
            'citizen_feedback' => $request->citizen_feedback,
            'feedback_at' => now(),
        ]);

        if ((int) $request->rating <= 2) {
            try {
                app(AiManagerDispatcher::class)
                    ->dispatchLowRatingAlert($service->fresh(['desa']));
            } catch (\Throwable $e) {
                \Log::warning('Low rating alert failed: '.$e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Terima kasih atas penilaian Anda! Masukan Anda sangat berarti bagi peningkatan layanan kami.',
        ]);
    }
}

<?php

namespace App\Http\Controllers\Kecamatan;

use App\Actions\Pelayanan\UpdatePublicServiceStatusAction;
use App\Http\Controllers\Controller;
use App\Models\AiTrustedNumber;
use App\Models\ComplaintAccessLog;
use App\Models\ComplaintDisposition;
use App\Models\ComplaintPartner;
use App\Models\Desa;
use App\Models\JobVacancy;
use App\Models\MasterLayanan;
use App\Models\PelayananFaq;
use App\Models\PengunjungKecamatan;
use App\Models\PublicService;
use App\Models\PublicServiceAttachment;
use App\Models\PublicServiceHistory;
use App\Models\Umkm;
use App\Models\WorkDirectory;
use App\Services\DocumentForensics\CrossDocumentMatchService;
use App\Services\DocumentForensics\DocumentAuditPipelineService;
use App\Services\DocumentScreeningService;
use App\Services\Pelayanan\PelayananInboxQueryService;
use App\Services\Pelayanan\WalkInLoketService;
use App\Services\WhatsApp\ComplaintDispositionService;
use App\Traits\HasWhatsAppNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PelayananController extends Controller
{
    use HasWhatsAppNotifications;

    /**
     * Inbox Pengaduan & Pelayanan
     */
    public function inbox(Request $request)
    {
        $category = (string) $request->query('category', 'pelayanan');
        $search = $request->query('search');
        $statusFilter = $request->query('status');
        $desaConfirmFilter = $request->query('desa_confirmation_status');

        $inboxService = app(PelayananInboxQueryService::class);
        $complaints = $inboxService->paginateInbox($category, $search, $statusFilter, $desaConfirmFilter);
        $inboxStats = $inboxService->getInboxStats($category);

        $masterLayanans = $category === 'pelayanan'
            ? MasterLayanan::where('is_active', true)->orderBy('urutan')->get()
            : collect();
        $desas = $category === 'pelayanan'
            ? Desa::orderBy('nama_desa')->get(['id', 'nama_desa'])
            : collect();

        return view('kecamatan.pelayanan.inbox', compact('complaints', 'category', 'search', 'statusFilter', 'desaConfirmFilter', 'inboxStats', 'masterLayanans', 'desas'));
    }

    /**
     * Fast-track Input Loket Tatap Muka (Walk-In)
     */
    public function loketStore(Request $request, WalkInLoketService $loketService)
    {
        $validated = $request->validate([
            'master_layanan_id' => 'nullable|exists:master_layanan,id',
            'layanan_query' => 'nullable|string|max:120',
            'nama_pemohon' => 'required|string|max:255',
            'desa_id' => 'nullable|exists:desa,id',
            'whatsapp' => 'nullable|string|max:25',
            'catatan' => 'nullable|string|max:500',
            'mode' => 'required|in:selesai,acc_camat,proses',
        ]);

        if (empty($validated['master_layanan_id']) && empty($validated['layanan_query'])) {
            return redirect()->back()->withErrors(['master_layanan_id' => 'Pilih jenis layanan terlebih dahulu.'])->withInput();
        }

        $result = $loketService->createWalkIn($validated, auth()->user());
        $cleanMsg = str_replace('*', '', $result['message']);

        return redirect()
            ->route('kecamatan.pelayanan.inbox', ['category' => 'pelayanan'])
            ->with('success', 'Loket tatap muka tercatat ('.$result['service']->tracking_code.'). '.($result['mode'] === 'selesai' ? 'Status langsung Selesai (TTD fisik di tempat).' : ($result['mode'] === 'acc_camat' ? 'Kartu ACC dikirim ke WA Camat.' : 'Status Diproses.')));
    }

    /**
     * Detail Pengaduan / Pelayanan
     */
    public function show($id)
    {
        $complaint = PublicService::with([
            'desa',
            'handler',
            'previousSimilarSuccess',
            'attachments',
            'histories.user',
            'documentScreenings.screener',
            'confirmedByOperator',
            'desaConfirmations.operator',
            'submittedByUser',
        ])->findOrFail($id);

        if ($complaint->is_sensitive && ! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Aduan ini bersifat Rahasia Pimpinan (Sensitif). Hanya Pimpinan / Super Admin yang berwenang membuka detailnya.');
        }

        if ($complaint->is_sensitive) {
            ComplaintAccessLog::create([
                'public_service_id' => $complaint->id,
                'user_id' => auth()->id(),
                'action' => 'view_sensitive',
                'ip_address' => request()->ip(),
                'user_agent' => mb_substr((string) request()->userAgent(), 0, 250),
                'accessed_at' => now(),
            ]);
        }

        if (in_array($complaint->category, [PublicService::CATEGORY_UMKM, PublicService::CATEGORY_PEKERJAAN])) {
            $workDir = WorkDirectory::where('contact_phone', $complaint->whatsapp)
                ->where('display_name', $complaint->nama_pemohon)
                ->latest()
                ->first();

            return view('kecamatan.pelayanan.ekonomi_show', compact('complaint', 'workDir'));
        }

        $documentAiReady = false;
        $documentAiReason = null;
        try {
            app(DocumentScreeningService::class)->ensureConfigured();
            $documentAiReady = true;
        } catch (\RuntimeException $e) {
            $documentAiReason = $e->getMessage();
        }

        $bundleConsistency = app(CrossDocumentMatchService::class)->analyzeScreenings($complaint->documentScreenings);

        return view('kecamatan.pelayanan.show', compact('complaint', 'documentAiReady', 'documentAiReason', 'bundleConsistency'));
    }

    /**
     * Update Tindak Lanjut
     */
    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|string',
            'internal_notes' => 'nullable|string',
            'public_response' => 'nullable|string',
            'completion_type' => 'nullable|in:digital,physical,whatsapp',
            'result_file' => 'nullable|file|mimes:pdf|max:5120',
            'ready_at' => 'nullable|date',
            'pickup_person' => 'nullable|string|max:255',
            'pickup_notes' => 'nullable|string',
            'send_whatsapp_notification' => 'nullable|boolean',
            'wa_reply_text' => 'nullable|string',
        ]);

        $complaint = PublicService::findOrFail($id);
        $oldStatus = $complaint->status;

        if ($complaint->is_sensitive && ! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Hanya Pimpinan / Super Admin yang berwenang memproses aduan sensitif.');
        }

        // FR-7: Block completing a submission rejected by Operator Layanan Desa without explicit override reason
        $overrideReason = null;
        if ($complaint->desa_confirmation_status === PublicService::DESA_CONFIRM_DITOLAK && $request->status === PublicService::STATUS_SELESAI) {
            $overrideChecked = $request->boolean('override_desa_rejection');
            $overrideReason = trim((string) $request->input('override_reason', ''));
            if (! $overrideChecked || mb_strlen($overrideReason) < 10) {
                return redirect()->back()
                    ->withErrors(['override_reason' => 'Berkas ini ditolak oleh Operator Layanan Desa. Untuk tetap menyelesaikan (override), centang persetujuan override dan isi alasan minimal 10 karakter.'])
                    ->withInput();
            }
        }

        // Custom backend validation for digital completion
        if ($request->status === PublicService::STATUS_SELESAI && $request->completion_type === 'digital') {
            if (! $request->hasFile('result_file') && ! $complaint->result_file_path) {
                return redirect()->back()->withErrors(['result_file' => 'Dokumen PDF hasil layanan wajib diunggah untuk diserahkan ke warga.'])->withInput();
            }
        }

        // Validation for WhatsApp reply type
        if ($request->completion_type === 'whatsapp' && empty($request->wa_reply_text)) {
            return redirect()->back()->withErrors(['wa_reply_text' => 'Teks jawaban WhatsApp wajib diisi.'])->withInput();
        }

        // Jalankan seluruh mutasi DB secara atomik via UpdatePublicServiceStatusAction
        $actionResult = app(UpdatePublicServiceStatusAction::class)->execute(
            $complaint,
            $request->all(),
            $request->file('result_file'),
            auth()->user(),
            $overrideReason
        );
        $complaint = $actionResult['complaint'];
        $pdfPrecheckWarnings = $actionResult['pdf_warnings'];

        // Send WhatsApp notification
        $shouldNotify = $request->boolean('send_whatsapp_notification', true);
        if ($shouldNotify && $complaint->whatsapp) {
            if ($request->completion_type === 'whatsapp') {
                // Send the custom reply text directly (regardless of status change)
                $this->sendWaNotification($complaint->fresh(), 'wa_reply');
            } elseif ($oldStatus !== $request->status) {
                $this->sendWaNotification($complaint->fresh(), 'status_update');
            }
        }

        $redirect = redirect()->back()->with('success', 'Tindak lanjut pengaduan/pelayanan berhasil diperbarui.');
        if (! empty($pdfPrecheckWarnings)) {
            $redirect->with('warning', 'Peringatan Pra-Cek PDF Hasil Dukcapil: '.implode(' ', $pdfPrecheckWarnings));
        }

        return $redirect;
    }

    /**
     * Statistik Pelayanan
     */
    public function statistics()
    {
        $stats = [
            'total' => PublicService::count(),
            'pending' => PublicService::where('status', PublicService::STATUS_MENUNGGU)->count(),
            'processed' => PublicService::where('status', PublicService::STATUS_DIPROSES)->count(),
            'completed' => PublicService::where('status', PublicService::STATUS_SELESAI)->count(),

            // Feedback Metrics
            'avg_rating' => PublicService::whereNotNull('rating')->avg('rating') ?? 0,
            'feedback_count' => PublicService::whereNotNull('feedback_at')->count(),

            // New sectoral metrics
            'umkm_total' => Umkm::count(),
            'umkm_active' => Umkm::where('status', Umkm::STATUS_AKTIF)->count(),

            // Sectoral metrics (Jobs & Workers)
            'loker_total' => JobVacancy::count(),
            'loker_active' => JobVacancy::where('is_active', true)->count(),
            'pekerja_total' => WorkDirectory::count(),
            'pekerja_public' => WorkDirectory::where('status', 'active')->where('consent_public', true)->count(),

            'by_category' => PublicService::select('jenis_layanan', DB::raw('count(*) as total'))
                ->groupBy('jenis_layanan')
                ->get(),
            'by_village' => PublicService::select('desa_id', DB::raw('count(*) as total'))
                ->with('desa')
                ->groupBy('desa_id')
                ->get(),
        ];

        return view('kecamatan.pelayanan.statistics', compact('stats'));
    }

    /**
     * Buku Tamu (Moved from Pemerintahan)
     */
    public function visitorIndex()
    {
        $visitors = PengunjungKecamatan::with('desaAsal')
            ->orderBy('status', 'desc')
            ->orderBy('jam_datang', 'desc')
            ->take(100)
            ->get();

        $desas = Desa::orderBy('nama_desa')->get();

        return view('kecamatan.pelayanan.visitor.index', compact('visitors', 'desas'));
    }

    public function visitorStore(Request $request)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'nik' => 'nullable|digits:16',
            'desa_asal_id' => 'nullable|exists:desa,id',
            'alamat_luar' => 'nullable|string|max:255',
            'no_hp' => 'nullable|string|max:15',
            'tujuan_bidang' => 'required|string',
            'keperluan' => 'required|string',
        ]);

        PengunjungKecamatan::create($validated);

        return back()->with('success', 'Pengunjung berhasil didaftarkan.');
    }

    public function visitorUpdate(Request $request, $id)
    {
        $visitor = PengunjungKecamatan::findOrFail($id);
        $validated = $request->validate([
            'status' => 'required|in:menunggu,dilayani,selesai',
        ]);

        $visitor->update($validated);

        return back()->with('success', 'Status pengunjung berhasil diperbarui.');
    }

    /**
     * Clear all visitor data (Super Admin Only)
     */
    public function visitorClear()
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403, 'Hanya Super Admin yang dapat menghapus seluruh data.');

        $count = PengunjungKecamatan::count();
        PengunjungKecamatan::truncate();

        return redirect()->back()->with('success', "Seluruh data buku tamu ({$count} baris) telah dibersihkan.");
    }

    /**
     * Master Layanan (Self Service)
     */
    /**
     * FAQ Administrasi (Jawaban Otomatis WhatsApp Bot)
     */
    public function faqIndex()
    {
        $faqs = PelayananFaq::orderBy('category')
            ->orderBy('priority', 'desc')
            ->get();

        return view('kecamatan.pelayanan.faq.index', compact('faqs'));
    }

    public function faqStore(Request $request)
    {
        $validated = $request->validate([
            'category' => 'required|string|max:100',
            'keywords' => 'required|string|max:500',
            'question' => 'required|string|max:500',
            'answer' => 'required|string',
        ]);

        $validated['is_active'] = true;
        $validated['priority'] = 0;
        $validated['module'] = PelayananFaq::MODULE_PELAYANAN;
        $validated['last_updated_by'] = auth()->id();

        PelayananFaq::create($validated);
        Cache::forget('whatsapp_ai_knowledge_blocks_v2');

        return redirect()->route('kecamatan.pelayanan.faq.index')
            ->with('success', 'FAQ berhasil ditambahkan.');
    }

    /**
     * Sync FAQ from Master Layanan (Triggered via UI)
     */
    public function faqSync()
    {
        try {
            Artisan::call('faq:sync-services');
            Cache::forget('whatsapp_ai_knowledge_blocks_v2');

            return response()->json([
                'status' => 'success',
                'message' => 'FAQ berhasil disinkronkan dengan Daftar Layanan terbaru.',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal sinkronisasi: '.$e->getMessage(),
            ], 500);
        }
    }

    public function faqUpdate(Request $request, $id)
    {
        $faq = PelayananFaq::findOrFail($id);

        $validated = $request->validate([
            'category' => 'required|string|max:100',
            'keywords' => 'required|string|max:500',
            'question' => 'required|string|max:500',
            'answer' => 'required|string',
            'is_active' => 'required|boolean',
        ]);

        $validated['last_updated_by'] = auth()->id();

        $faq->update($validated);
        Cache::forget('whatsapp_ai_knowledge_blocks_v2');

        return redirect()->route('kecamatan.pelayanan.faq.index')
            ->with('success', 'FAQ berhasil diperbarui.');
    }

    /**
     * Master Layanan (Self Service)
     */
    public function layananIndex()
    {
        $layanan = MasterLayanan::orderBy('urutan')->get();

        return view('kecamatan.pelayanan.layanan.index', compact('layanan'));
    }

    public function layananCreate()
    {
        return view('kecamatan.pelayanan.layanan.form');
    }

    public function layananStore(Request $request)
    {
        $validated = $request->validate([
            'nama_layanan' => 'required|string|max:255',
            'deskripsi_syarat' => 'required|string',
            'estimasi_waktu' => 'nullable|string|max:100',
            'ikon' => 'required|string|max:100',
            'warna_bg' => 'required|string|max:100',
            'warna_text' => 'required|string|max:100',
            'is_active' => 'required|boolean',
            'is_popular' => 'nullable|boolean',
            'link_type' => 'nullable|string|in:form,loker,umkm,external',
            'custom_link' => 'nullable|string|max:255',
            'urutan' => 'required|integer',
            'attachment_requirements' => 'nullable|array',
            'attachment_requirements.*' => 'required|string|max:255',
            'handler_scope' => 'nullable|string|in:'.implode(',', AiTrustedNumber::ALL_SCOPES),
            'requires_camat_sign' => 'nullable|boolean',
        ]);

        $validated['handler_scope'] = $validated['handler_scope'] ?? AiTrustedNumber::SCOPE_PELAYANAN_CAPIL;
        $validated['is_popular'] = $request->boolean('is_popular');
        $validated['link_type'] = $validated['link_type'] ?? 'form';
        $validated['requires_camat_sign'] = $request->boolean('requires_camat_sign');

        MasterLayanan::create($validated);

        return redirect()->route('kecamatan.pelayanan.layanan.index')->with('success', 'Layanan berhasil ditambahkan.');
    }

    public function layananEdit($id)
    {
        $layanan = MasterLayanan::findOrFail($id);

        return view('kecamatan.pelayanan.layanan.form', compact('layanan'));
    }

    public function layananUpdate(Request $request, $id)
    {
        $layanan = MasterLayanan::findOrFail($id);
        $validated = $request->validate([
            'nama_layanan' => 'required|string|max:255',
            'deskripsi_syarat' => 'required|string',
            'estimasi_waktu' => 'nullable|string|max:100',
            'ikon' => 'required|string|max:100',
            'warna_bg' => 'required|string|max:100',
            'warna_text' => 'required|string|max:100',
            'is_active' => 'required|boolean',
            'is_popular' => 'nullable|boolean',
            'link_type' => 'nullable|string|in:form,loker,umkm,external',
            'custom_link' => 'nullable|string|max:255',
            'urutan' => 'required|integer',
            'attachment_requirements' => 'nullable|array',
            'attachment_requirements.*' => 'required|string|max:255',
            'handler_scope' => 'nullable|string|in:'.implode(',', AiTrustedNumber::ALL_SCOPES),
            'requires_camat_sign' => 'nullable|boolean',
        ]);

        $validated['handler_scope'] = $validated['handler_scope'] ?? $layanan->handler_scope ?? AiTrustedNumber::SCOPE_PELAYANAN_CAPIL;
        $validated['is_popular'] = $request->boolean('is_popular');
        $validated['link_type'] = $validated['link_type'] ?? $layanan->link_type ?? 'form';
        $validated['requires_camat_sign'] = $request->boolean('requires_camat_sign');

        $layanan->update($validated);

        return redirect()->route('kecamatan.pelayanan.layanan.index')->with('success', 'Layanan berhasil diperbarui.');
    }

    public function layananToggleStatus(Request $request, $id)
    {
        $layanan = MasterLayanan::findOrFail($id);

        if ($request->has('is_active')) {
            $validated = $request->validate([
                'is_active' => 'required|boolean',
            ]);
            $newStatus = (bool) $validated['is_active'];
        } else {
            $newStatus = ! (bool) $layanan->is_active;
        }

        $layanan->is_active = $newStatus;
        $layanan->save();

        $statusLabel = $newStatus ? 'diaktifkan' : 'dinonaktifkan';
        $message = "Layanan \"{$layanan->nama_layanan}\" berhasil {$statusLabel}.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'id' => $layanan->id,
                'is_active' => $newStatus,
                'nama_layanan' => $layanan->nama_layanan,
                'message' => $message,
            ]);
        }

        return redirect()->route('kecamatan.pelayanan.layanan.index')->with('success', $message);
    }

    public function layananDestroy($id)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403, 'Hanya Super Admin yang berwenang menghapus Master Layanan.');

        $layanan = MasterLayanan::withCount('nodes')->findOrFail($id);
        if ($layanan->nodes_count > 0) {
            return redirect()->route('kecamatan.pelayanan.layanan.index')
                ->with('error', "Layanan \"{$layanan->nama_layanan}\" masih memiliki {$layanan->nodes_count} sub-layanan. Nonaktifkan statusnya saja agar tidak merusak formulir publik.");
        }

        $layanan->delete();

        return redirect()->route('kecamatan.pelayanan.layanan.index')->with('success', 'Layanan berhasil dihapus.');
    }

    public function pengaduanIndex(Request $request)
    {
        $search = $request->query('search');
        $statusFilter = $request->query('status');
        $onlyOverdue = $request->boolean('overdue');

        $query = PublicService::with(['desa', 'handler'])
            ->where('category', PublicService::CATEGORY_PENGADUAN);

        if ($search) {
            if (! auth()->user()?->isSuperAdmin()) {
                $query->where('is_sensitive', false);
            }
            $query->where(function ($q) use ($search) {
                $q->where('nama_pemohon', 'like', "%{$search}%")
                    ->orWhere('uraian', 'like', "%{$search}%")
                    ->orWhere('whatsapp', 'like', "%{$search}%")
                    ->orWhere('tracking_code', 'like', "%{$search}%");
            });
        }

        if ($statusFilter) {
            $query->where('status', $statusFilter);
        }

        if ($onlyOverdue) {
            $query->whereIn('status', [PublicService::STATUS_MENUNGGU, PublicService::STATUS_DIPROSES])
                ->where(function ($q) {
                    $q->whereNotNull('sla_breached_at')
                        ->orWhere('created_at', '<=', now()->subHours(48));
                });
        }

        // Urutkan: Darurat dulu, lalu terbaru
        $pengaduans = $query
            ->orderByRaw("FIELD(urgency, 'darurat', 'tinggi', 'normal')")
            ->orderBy('created_at', 'desc')
            ->paginate(15)->withQueryString();

        $baseQ = PublicService::where('category', PublicService::CATEGORY_PENGADUAN);
        $stats = [
            'total' => (clone $baseQ)->count(),
            'menunggu' => (clone $baseQ)->where('status', PublicService::STATUS_MENUNGGU)->count(),
            'diproses' => (clone $baseQ)->where('status', PublicService::STATUS_DIPROSES)->count(),
            'selesai' => (clone $baseQ)->where('status', PublicService::STATUS_SELESAI)->count(),
            'terlambat' => (clone $baseQ)
                ->whereIn('status', [PublicService::STATUS_MENUNGGU, PublicService::STATUS_DIPROSES])
                ->where(function ($q) {
                    $q->whereNotNull('sla_breached_at')
                        ->orWhere('created_at', '<=', now()->subHours(48));
                })->count(),
        ];

        $profile = appProfile();
        $operatorWaMissing = ! $profile
            || (empty($profile->whatsapp_complaint) && empty($profile->whatsapp_complaint_backup))
            || ! $profile->is_operator_notification_enabled;

        return view('kecamatan.pelayanan.pengaduan.index', compact('pengaduans', 'stats', 'operatorWaMissing'));
    }

    public function pengaduanShow(Request $request, $id)
    {
        $pengaduan = PublicService::with(['desa', 'handler', 'attachments', 'histories.user', 'accessLogs.user', 'dispositions.partner', 'dispositions.dispatcher'])
            ->where('category', PublicService::CATEGORY_PENGADUAN)
            ->findOrFail($id);

        if ($pengaduan->is_sensitive && ! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Aduan ini bersifat Rahasia Pimpinan (Sensitif). Hanya Pimpinan / Super Admin yang berwenang membuka detailnya.');
        }

        if ($pengaduan->is_sensitive) {
            ComplaintAccessLog::create([
                'public_service_id' => $pengaduan->id,
                'user_id' => auth()->id(),
                'action' => 'view_sensitive',
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 250),
                'accessed_at' => now(),
            ]);
        }

        $desas = Desa::orderBy('nama_desa')->get();
        $activePartners = $pengaduan->is_sensitive
            ? collect()
            : ComplaintPartner::with('desa')->where('is_active', true)->orderBy('role_label')->orderBy('name')->get();
        $suggestedPartners = app(ComplaintDispositionService::class)->suggestPartners($pengaduan);

        return view('kecamatan.pelayanan.pengaduan.show', compact('pengaduan', 'desas', 'activePartners', 'suggestedPartners'));
    }

    public function pengaduanDisposisi(Request $request, $id)
    {
        $pengaduan = PublicService::where('category', PublicService::CATEGORY_PENGADUAN)->findOrFail($id);

        if ($pengaduan->is_sensitive) {
            return redirect()->back()->with('warning', 'Aduan Rahasia Pimpinan (Sensitif) tidak diperbolehkan didisposisikan ke mitra eksternal.');
        }

        $validated = $request->validate([
            'partner_ids' => 'required|array|min:1',
            'partner_ids.*' => 'integer|exists:complaint_partners,id',
            'instruction_note' => 'nullable|string|max:500',
        ]);

        try {
            $res = app(ComplaintDispositionService::class)->dispatchToPartners(
                $pengaduan,
                $validated['partner_ids'],
                $validated['instruction_note'] ?? null,
                auth()->id()
            );

            if ($res['failed'] > 0 && $res['sent'] === 0) {
                return redirect()->back()->with('warning', 'Disposisi tercatat, tetapi pengiriman WA ke seluruh mitra gagal. Silakan cek koneksi WA.');
            }
            if ($res['failed'] > 0) {
                return redirect()->back()->with('warning', "Disposisi terkirim ke {$res['sent']} mitra, {$res['failed']} mitra gagal kirim WA.");
            }

            return redirect()->back()->with('success', "Disposisi berhasil dikirim via WhatsApp ke {$res['sent']} mitra wilayah.");
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('warning', $e->getMessage());
        }
    }

    public function pengaduanBeritaAcara(Request $request, $id)
    {
        $pengaduan = PublicService::with(['desa', 'handler', 'attachments', 'histories.user', 'dispositions.partner', 'dispositions.dispatcher'])
            ->where('category', PublicService::CATEGORY_PENGADUAN)
            ->findOrFail($id);

        if ($pengaduan->is_sensitive && ! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Hanya Pimpinan / Super Admin yang berwenang mencetak Berita Acara aduan sensitif.');
        }

        ComplaintAccessLog::create([
            'public_service_id' => $pengaduan->id,
            'user_id' => auth()->id(),
            'action' => 'export_pdf',
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 250),
            'accessed_at' => now(),
        ]);

        return view('kecamatan.pelayanan.pengaduan.berita-acara', compact('pengaduan'));
    }

    public function pengaduanRekap(Request $request)
    {
        $from = $request->query('from', now('Asia/Jakarta')->startOfMonth()->toDateString());
        $to = $request->query('to', now('Asia/Jakarta')->toDateString());
        $desaId = $request->query('desa_id');
        $urgency = $request->query('urgency');

        $query = PublicService::with('desa')
            ->where('category', PublicService::CATEGORY_PENGADUAN)
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to);

        if ($desaId) {
            $query->where('desa_id', $desaId);
        }
        if ($urgency) {
            $query->where('urgency', $urgency);
        }

        $items = $query->orderByDesc('created_at')->get();
        $total = $items->count();
        $selesai = $items->where('status', PublicService::STATUS_SELESAI)->count();
        $diproses = $items->where('status', PublicService::STATUS_DIPROSES)->count();
        $menunggu = $items->where('status', PublicService::STATUS_MENUNGGU)->count();
        $sensitifCount = $items->where('is_sensitive', true)->count();
        $overdueCount = $items->filter(fn ($i) => $i->isSlaOverdue())->count();
        $slaPct = $total > 0 ? round((($total - $overdueCount) / $total) * 100, 1) : 100.0;

        $responded = $items->filter(fn ($i) => ($i->first_responded_at ?? $i->responded_at) !== null);
        $avgFirstRespMins = $responded->isNotEmpty()
            ? round($responded->avg(fn ($i) => abs($i->created_at->diffInMinutes($i->first_responded_at ?? $i->responded_at, true))))
            : null;

        $rated = $items->whereNotNull('rating');
        $avgRating = $rated->isNotEmpty() ? round($rated->avg('rating'), 2) : null;

        // Sebaran per Desa
        $byDesa = $items->groupBy(fn ($i) => $i->desa?->nama_desa ?? 'Umum / Kecamatan')
            ->map(fn ($g) => [
                'total' => $g->count(),
                'selesai' => $g->where('status', PublicService::STATUS_SELESAI)->count(),
                'terlambat' => $g->filter(fn ($x) => $x->isSlaOverdue())->count(),
            ])
            ->sortByDesc('total');

        // Kinerja Mitra Wilayah dalam rentang tanggal
        $dispositions = ComplaintDisposition::with('partner')
            ->whereDate('dispatched_at', '>=', $from)
            ->whereDate('dispatched_at', '<=', $to)
            ->get();

        $byPartner = $dispositions->groupBy(fn ($d) => $d->partner ? "{$d->partner->name} ({$d->partner->institution_name})" : 'Mitra Terhapus')
            ->map(function ($g) {
                $acked = $g->whereNotNull('acknowledged_at');
                $avgAck = $acked->isNotEmpty()
                    ? round($acked->avg(fn ($d) => abs($d->dispatched_at->diffInMinutes($d->acknowledged_at, true))))
                    : null;

                return [
                    'total' => $g->count(),
                    'selesai' => $g->where('status', ComplaintDisposition::STATUS_SELESAI)->count(),
                    'diproses' => $g->whereIn('status', [ComplaintDisposition::STATUS_DITERIMA, ComplaintDisposition::STATUS_DIPROSES])->count(),
                    'avg_ack_mins' => $avgAck,
                ];
            })
            ->sortByDesc('total');

        $desas = Desa::orderBy('nama_desa')->get();

        return view('kecamatan.pelayanan.pengaduan.rekap', compact(
            'from', 'to', 'desaId', 'urgency', 'desas',
            'total', 'selesai', 'diproses', 'menunggu', 'sensitifCount', 'overdueCount',
            'slaPct', 'avgFirstRespMins', 'avgRating', 'byDesa', 'byPartner', 'items'
        ));
    }

    public function pengaduanRekapCsv(Request $request)
    {
        $from = $request->query('from', now('Asia/Jakarta')->startOfMonth()->toDateString());
        $to = $request->query('to', now('Asia/Jakarta')->toDateString());
        $desaId = $request->query('desa_id');
        $urgency = $request->query('urgency');
        $canViewSensitive = (bool) auth()->user()?->isSuperAdmin();

        $query = PublicService::with(['desa', 'dispositions.partner'])
            ->where('category', PublicService::CATEGORY_PENGADUAN)
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to);

        if ($desaId) {
            $query->where('desa_id', $desaId);
        }
        if ($urgency) {
            $query->where('urgency', $urgency);
        }

        $items = $query->orderBy('created_at')->get();

        $filename = "rekap-pengaduan-{$from}-sd-{$to}.csv";

        return response()->streamDownload(function () use ($items, $canViewSensitive) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
            fputcsv($out, ['PIN Lacak', 'Waktu Masuk (WIB)', 'Kanal', 'Desa', 'Urgensi', 'Sensitif', 'Status', 'Mitra Disposisi', 'Waktu Respons Pertama', 'SLA Lewat', 'Hash SHA-256']);

            foreach ($items as $item) {
                $partners = $item->dispositions->map(fn ($d) => $d->partner?->name)->filter()->implode('; ');
                $isMasked = $item->is_sensitive && ! $canViewSensitive;
                fputcsv($out, [
                    $item->tracking_code,
                    $item->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'),
                    $item->source ?? 'web',
                    $item->desa?->nama_desa ?? 'Umum',
                    strtoupper((string) ($item->urgency ?? 'normal')),
                    $item->is_sensitive ? 'YA' : 'TIDAK',
                    $item->status_label,
                    $isMasked ? 'RAHASIA PIMPINAN' : ($partners ?: '-'),
                    ($item->first_responded_at ?? $item->responded_at)?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') ?? '-',
                    $item->isSlaOverdue() ? 'YA' : 'TIDAK',
                    $item->intake_hash ?? '-',
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Update Data Pelapor (Verifikasi Sender Info) dengan audit trail nilai lama -> baru
     */
    public function pengaduanUpdateSender(Request $request, $id)
    {
        $request->validate([
            'nama_pemohon' => 'nullable|string|max:255',
            'nik' => 'nullable|digits:16',
            'whatsapp' => 'required|string|max:20',
            'desa_id' => 'nullable|exists:desa,id',
        ]);

        $pengaduan = PublicService::findOrFail($id);

        if ($pengaduan->is_sensitive && ! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Hanya Pimpinan / Super Admin yang berwenang mengubah aduan sensitif.');
        }

        $before = [
            'nama_pemohon' => $pengaduan->nama_pemohon,
            'whatsapp' => $pengaduan->whatsapp,
            'desa_id' => $pengaduan->desa_id,
        ];

        $pengaduan->update([
            'nama_pemohon' => $request->nama_pemohon,
            'nik' => $request->nik,
            'whatsapp' => $request->whatsapp,
            'desa_id' => $request->desa_id,
        ]);

        PublicServiceHistory::create([
            'public_service_id' => $pengaduan->id,
            'user_id' => auth()->id(),
            'status_from' => $pengaduan->status,
            'status_to' => $pengaduan->status,
            'comment' => 'Pembaruan data verifikasi pengirim',
            'action_type' => 'sender_update',
            'metadata' => [
                'before' => $before,
                'after' => [
                    'nama_pemohon' => $pengaduan->nama_pemohon,
                    'whatsapp' => $pengaduan->whatsapp,
                    'desa_id' => $pengaduan->desa_id,
                ],
            ],
        ]);

        return redirect()->back()->with('success', 'Informasi pengirim berhasil diperbarui dan tercatat di riwayat audit.');
    }

    /**
     * Update Status Pengaduan dengan notifikasi WhatsApp jujur (terkirim walau hanya isi balasan)
     */
    public function pengaduanUpdateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|string',
            'internal_notes' => 'nullable|string',
            'public_response' => 'nullable|string',
            'send_whatsapp' => 'nullable|boolean',
        ]);

        $pengaduan = PublicService::findOrFail($id);

        if ($pengaduan->is_sensitive && ! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Hanya Pimpinan / Super Admin yang berwenang memproses aduan sensitif.');
        }

        $oldStatus = $pengaduan->status;
        $oldResponse = (string) ($pengaduan->public_response ?? '');
        $newResponse = trim((string) ($request->public_response ?? ''));

        $updateData = [
            'status' => $request->status,
            'internal_notes' => $request->internal_notes,
            'public_response' => $request->public_response,
            'handled_by' => auth()->id(),
            'handled_at' => now(),
        ];

        if ($newResponse !== '') {
            $updateData['responded_at'] = now();
            if ($pengaduan->first_responded_at === null) {
                $updateData['first_responded_at'] = now();
            }
        } elseif ($oldStatus !== $request->status && $pengaduan->first_responded_at === null) {
            $updateData['first_responded_at'] = now();
        }

        $pengaduan->update($updateData);

        $shouldSendWa = $request->boolean('send_whatsapp', true)
            && ! empty($pengaduan->whatsapp)
            && ($oldStatus !== $request->status || ($newResponse !== '' && $newResponse !== $oldResponse));

        $waSent = null;
        if ($shouldSendWa) {
            $waType = ($oldStatus === $request->status && $newResponse !== '') ? 'wa_reply' : 'status_update';
            $waSent = $this->sendWaNotification($pengaduan->fresh(), $waType);
        }

        // LOG HISTORY (append-only audit trail)
        PublicServiceHistory::create([
            'public_service_id' => $pengaduan->id,
            'user_id' => auth()->id(),
            'status_from' => $oldStatus,
            'status_to' => $request->status,
            'comment' => $request->internal_notes,
            'action_type' => 'status_update',
            'metadata' => [
                'public_response' => $request->public_response,
                'wa_attempted' => $shouldSendWa,
                'wa_sent' => $waSent,
            ],
        ]);

        if ($shouldSendWa && $waSent === false) {
            return redirect()->back()->with('warning', 'Status pengaduan tersimpan, TETAPI notifikasi WhatsApp GAGAL terkirim. Silakan hubungi pelapor secara manual.');
        }

        if ($shouldSendWa && $waSent === true) {
            return redirect()->back()->with('success', 'Status pengaduan berhasil diperbarui dan notifikasi WhatsApp terkirim ke pelapor.');
        }

        return redirect()->back()->with('success', 'Status pengaduan berhasil diperbarui.');
    }

    /**
     * Feedback & Survey Results
     */
    public function feedbackIndex(Request $request)
    {
        $feedbacks = PublicService::whereNotNull('rating')
            ->with(['desa', 'handler'])
            ->orderBy('feedback_at', 'desc')
            ->paginate(20);

        return view('kecamatan.pelayanan.feedback.index', compact('feedbacks'));
    }

    /**
     * Add manual comment to service history
     */
    public function addHistoryComment(Request $request, $id)
    {
        $request->validate([
            'comment' => 'required|string|max:1000',
        ]);

        $service = PublicService::findOrFail($id);

        if ($service->is_sensitive && ! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Hanya Pimpinan / Super Admin yang berwenang mengakses aduan sensitif.');
        }

        PublicServiceHistory::create([
            'public_service_id' => $service->id,
            'user_id' => auth()->id(),
            'status_from' => $service->status,
            'status_to' => $service->status,
            'comment' => $request->comment,
            'action_type' => 'manual_comment',
        ]);

        return redirect()->back()->with('success', 'Catatan aktivitas berhasil ditambahkan.');
    }

    /**
     * Delete physical files associated with a service from both private and legacy public disks.
     */
    private function deletePhysicalFile(?string $path): void
    {
        if (! $path) {
            return;
        }
        $clean = ltrim(str_replace('\\', '/', $path), '/');
        if ($clean === '' || str_contains($clean, '..')) {
            return;
        }

        $localDisk = Storage::disk('local');
        if ($localDisk->exists($clean)) {
            $localDisk->delete($clean);
        }

        $publicDisk = Storage::disk('public');
        if ($publicDisk->exists($clean)) {
            $publicDisk->delete($clean);
        }
    }

    private function deleteServiceFiles(PublicService $service): void
    {
        $service->loadMissing('attachments');
        foreach ($service->attachments as $att) {
            $this->deletePhysicalFile($att->file_path);
        }
        $this->deletePhysicalFile($service->file_path_1);
        $this->deletePhysicalFile($service->file_path_2);
        $this->deletePhysicalFile($service->result_file_path);
    }

    /**
     * Delete a single service record
     */
    public function destroy($id)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403, 'Hanya Super Admin yang berwenang menghapus arsip pelayanan.');

        $service = PublicService::findOrFail($id);

        // Delete physical files and related records
        $this->deleteServiceFiles($service);
        $service->attachments()->delete();
        $service->histories()->delete();
        $service->delete();

        return redirect()->back()->with('success', 'Data berhasil dihapus.');
    }

    /**
     * Bulk Delete records
     */
    public function bulkDestroy(Request $request)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403, 'Hanya Super Admin yang berwenang menghapus arsip pelayanan.');

        $ids = $request->input('ids', []);
        if (empty($ids)) {
            return redirect()->back()->with('error', 'Tidak ada data yang dipilih.');
        }

        PublicService::whereIn('id', $ids)->each(function ($service) {
            $this->deleteServiceFiles($service);
            $service->attachments()->delete();
            $service->histories()->delete();
            $service->delete();
        });

        return redirect()->back()->with('success', count($ids).' data berhasil dihapus.');
    }

    /**
     * Clear all data from specific categories (Super Admin Only)
     */
    public function clearAll(Request $request)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403, 'Hanya Super Admin yang dapat menghapus seluruh data.');

        $category = $request->input('category'); // wajib eksplisit: 'pelayanan', 'pengaduan', 'feedback'
        if (! in_array($category, ['pelayanan', 'pengaduan', 'feedback'], true)) {
            return redirect()->back()->with('error', 'Kategori penghapusan tidak valid.');
        }

        $query = PublicService::query();
        if ($category === 'pelayanan') {
            $query->where('category', PublicService::CATEGORY_PELAYANAN);
        } elseif ($category === 'pengaduan') {
            $query->where('category', PublicService::CATEGORY_PENGADUAN);
        } elseif ($category === 'feedback') {
            $query->whereNotNull('rating');
        }

        $count = $query->count();

        $query->each(function ($service) {
            $this->deleteServiceFiles($service);
            $service->attachments()->delete();
            $service->histories()->delete();
            $service->delete();
        });

        return redirect()->back()->with('success', "Seluruh data ({$count} baris) telah dibersihkan.");
    }

    /**
     * Store an additional attachment directly from the service detail view (private disk).
     */
    public function storeAttachment(Request $request, $id)
    {
        $service = PublicService::findOrFail($id);

        if ($service->is_sensitive && ! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Hanya Pimpinan / Super Admin yang berwenang menambah lampiran pada aduan sensitif.');
        }

        $validated = $request->validate([
            'label' => 'required|string|max:120',
            'file' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
        ]);

        $file = $request->file('file');
        $filename = $file->hashName();
        $path = $file->storeAs('private/public_services/'.$service->id, $filename, 'local');
        $originalName = $this->sanitizeOriginalFilename($file->getClientOriginalName());

        $attachment = PublicServiceAttachment::create([
            'public_service_id' => $service->id,
            'label' => trim($validated['label']),
            'file_path' => $path,
            'original_name' => $originalName,
            'file_type' => $file->getMimeType() ?: 'application/octet-stream',
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Berkas berhasil ditambahkan.',
                'attachment' => $attachment,
            ]);
        }

        return redirect()->back()->with('success', 'Berkas "'.$attachment->label.'" berhasil ditambahkan.');
    }

    /**
     * Serve an attachment securely to authenticated pelayanan staff only.
     */
    public function serveAttachment($attachmentId)
    {
        $attachment = PublicServiceAttachment::with('service')->findOrFail($attachmentId);

        if ($attachment->service && $attachment->service->is_sensitive) {
            if (! auth()->user()?->isSuperAdmin()) {
                abort(403, 'Lampiran aduan sensitif hanya dapat diakses oleh Pimpinan / Super Admin.');
            }
            ComplaintAccessLog::create([
                'public_service_id' => $attachment->service->id,
                'user_id' => auth()->id(),
                'action' => 'download_attachment',
                'ip_address' => request()->ip(),
                'user_agent' => mb_substr((string) request()->userAgent(), 0, 250),
                'accessed_at' => now(),
            ]);
        }

        $candidate = $this->resolveServiceFilePath((string) $attachment->file_path);

        if (! $candidate) {
            abort(404, 'File lampiran tidak ditemukan.');
        }

        return response()->file($candidate, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Serve the uploaded digital result PDF securely to authenticated pelayanan staff only.
     */
    public function serveResultFile($id)
    {
        $service = PublicService::findOrFail($id);

        if ($service->is_sensitive) {
            if (! auth()->user()?->isSuperAdmin()) {
                abort(403, 'Dokumen hasil aduan sensitif hanya dapat diakses oleh Pimpinan / Super Admin.');
            }
            ComplaintAccessLog::create([
                'public_service_id' => $service->id,
                'user_id' => auth()->id(),
                'action' => 'download_result_file',
                'ip_address' => request()->ip(),
                'user_agent' => mb_substr((string) request()->userAgent(), 0, 250),
                'accessed_at' => now(),
            ]);
        }

        $candidate = $this->resolveServiceFilePath((string) ($service->result_file_path ?? ''));
        if (! $candidate) {
            abort(404, 'File hasil layanan tidak ditemukan.');
        }

        return response()->file($candidate, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Serve legacy file_path_1 / file_path_2 attachments securely to authenticated pelayanan staff only.
     */
    public function serveLegacyFile($id, string $slot)
    {
        if (! in_array($slot, ['1', '2'], true)) {
            abort(404);
        }

        $service = PublicService::findOrFail($id);

        if ($service->is_sensitive) {
            if (! auth()->user()?->isSuperAdmin()) {
                abort(403, 'Lampiran aduan sensitif hanya dapat diakses oleh Pimpinan / Super Admin.');
            }
            ComplaintAccessLog::create([
                'public_service_id' => $service->id,
                'user_id' => auth()->id(),
                'action' => 'download_legacy_file_'.$slot,
                'ip_address' => request()->ip(),
                'user_agent' => mb_substr((string) request()->userAgent(), 0, 250),
                'accessed_at' => now(),
            ]);
        }

        $field = $slot === '1' ? 'file_path_1' : 'file_path_2';
        $candidate = $this->resolveServiceFilePath((string) ($service->{$field} ?? ''));
        if (! $candidate) {
            abort(404, 'File lampiran tidak ditemukan.');
        }

        return response()->file($candidate, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Resolve a service file path safely from private storage (with legacy public fallback).
     */
    private function resolveServiceFilePath(string $rawPath): ?string
    {
        $cleanRel = ltrim(str_replace('\\', '/', trim($rawPath)), '/');

        if ($cleanRel === '' || str_contains($cleanRel, '..') || str_contains($cleanRel, "\0")) {
            return null;
        }

        $roots = [
            storage_path('app/private') => str_starts_with($cleanRel, 'private/') ? substr($cleanRel, 8) : $cleanRel,
            storage_path('app/public') => $cleanRel,
        ];

        foreach ($roots as $rootPath => $rel) {
            $realRoot = realpath($rootPath);
            if (! $realRoot) {
                continue;
            }
            $realCandidate = realpath($rootPath.'/'.$rel);
            if ($realCandidate && is_file($realCandidate) && str_starts_with($realCandidate, $realRoot.DIRECTORY_SEPARATOR)) {
                return $realCandidate;
            }
        }

        return null;
    }

    /**
     * Delete a single attachment (both physical file and database record).
     */
    public function destroyAttachment($attachmentId)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403, 'Hanya Super Admin yang berwenang menghapus lampiran warga.');

        $attachment = PublicServiceAttachment::findOrFail($attachmentId);
        $label = $attachment->label;
        $this->deletePhysicalFile($attachment->file_path);
        $attachment->delete();

        return redirect()->back()->with('success', 'Lampiran "'.$label.'" berhasil dihapus.');
    }

    /**
     * Sanitize client-provided original filename to strip path segments and control chars.
     */
    private function sanitizeOriginalFilename(?string $name): string
    {
        $base = basename(str_replace('\\', '/', (string) $name));
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', '', $base) ?? '';
        $clean = trim($clean);

        return $clean !== '' ? mb_substr($clean, 0, 200) : 'lampiran';
    }

    /**
     * Run initial document authenticity screening across all attachments of a submission.
     */
    public function screenDocuments(
        Request $request,
        $id,
        DocumentScreeningService $screeningService,
        DocumentAuditPipelineService $pipeline
    ) {
        $service = PublicService::findOrFail($id);

        if ($service->is_sensitive && ! auth()->user()?->isSuperAdmin()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Hanya Pimpinan / Super Admin yang berwenang memeriksa dokumen aduan sensitif.',
                ], 403);
            }
            abort(403, 'Hanya Pimpinan / Super Admin yang berwenang memeriksa dokumen aduan sensitif.');
        }

        $validated = $request->validate([
            'tahun_terbit' => 'nullable|string|max:20',
            'instansi_penerbit' => 'nullable|string|max:150',
            'tempat_tanggal_lahir' => 'nullable|string|max:150',
            'nama_orang_tua_pasangan' => 'nullable|string|max:255',
            'catatan_petugas' => 'nullable|string|max:500',
            'force_recheck' => 'nullable|boolean',
        ]);

        $lock = Cache::lock("doc_screen_service_{$service->id}", 120);
        if (! $lock->get()) {
            return response()->json([
                'success' => false,
                'message' => 'Pemeriksaan untuk berkas ini sedang berjalan. Tunggu hingga proses sebelumnya selesai.',
            ], 429);
        }

        try {
            $cfg = $screeningService->ensureConfigured();
            $screenedCount = 0;
            $reusedCount = 0;

            if (($cfg['provider'] ?? '') === 'gemini') {
                $attachments = $service->attachments()->orderBy('id')->get();
                if ($attachments->isEmpty()) {
                    throw new \RuntimeException('Belum ada lampiran dokumen pada pengajuan ini.');
                }

                $forceRecheck = (bool) ($validated['force_recheck'] ?? false);
                $results = [];
                $errors = [];

                foreach ($attachments as $attachment) {
                    try {
                        $item = $pipeline->auditPublicServiceAttachment($attachment, auth()->id(), $forceRecheck);
                        $results[] = $item;
                        $screenedCount++;
                        if ($item->getAttribute('reused_duplicate')) {
                            $reusedCount++;
                        }
                    } catch (\Throwable $attErr) {
                        $errors[] = ($attachment->label ?: $attachment->original_name ?: 'Lampiran #'.$attachment->id).': '.$attErr->getMessage();
                        Log::warning('Batch document screening skipped attachment', [
                            'service_id' => $service->id,
                            'attachment_id' => $attachment->id,
                            'error' => $attErr->getMessage(),
                        ]);
                    }
                }

                if (empty($results)) {
                    throw new \RuntimeException('Semua lampiran gagal diperiksa. '.implode(' | ', $errors));
                }

                // Surface the lowest-scoring (highest-risk) attachment screening in the primary panel
                usort($results, static fn ($a, $b) => ((int) ($a->skor ?? 100)) <=> ((int) ($b->skor ?? 100)));
                $screening = $results[0];
            } else {
                $screening = $screeningService->screenService($service, $validated, auth()->id());
                $screenedCount = (int) ($screening->attachments_count ?: 1);
            }

            return response()->json([
                'success' => true,
                'screened_count' => $screenedCount,
                'reused_count' => $reusedCount,
                'screening' => [
                    'id' => $screening->id,
                    'provider' => $screening->provider,
                    'model_used' => $screening->model_used,
                    'attachments_count' => $screenedCount,
                    'attachment_id' => $screening->attachment_id,
                    'tingkat_kecurigaan' => $screening->tingkat_kecurigaan,
                    'skor' => $screening->skor,
                    'keyakinan' => $screening->keyakinan,
                    'ringkasan' => $screening->ringkasan,
                    'screened_by_name' => $screening->screener?->nama_lengkap ?? $screening->screener?->username ?? 'Petugas',
                    'created_at_formatted' => $screening->created_at->format('d M Y, H:i').' WIB',
                ],
                'result' => $screening->result_json,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Document screening error', [
                'service_id' => $service->id,
                'user_id' => auth()->id(),
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan teknis pada server saat memeriksa dokumen. Silakan coba lagi atau periksa log server.',
            ], 500);
        } finally {
            $lock->release();
        }
    }

    /**
     * Validate a single attachment using the isolated Document Screening AI.
     */
    public function validateAttachment(
        Request $request,
        $attachmentId,
        DocumentScreeningService $screeningService,
        DocumentAuditPipelineService $pipeline
    ) {
        $attachment = PublicServiceAttachment::with('publicService')->findOrFail($attachmentId);

        if ($attachment->publicService?->is_sensitive && ! auth()->user()?->isSuperAdmin()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Hanya Pimpinan / Super Admin yang berwenang memeriksa lampiran aduan sensitif.',
                ], 403);
            }
            abort(403, 'Hanya Pimpinan / Super Admin yang berwenang memeriksa lampiran aduan sensitif.');
        }

        $lock = Cache::lock("doc_screen_att_{$attachment->id}", 60);
        if (! $lock->get()) {
            return response()->json([
                'success' => false,
                'message' => 'Pemeriksaan untuk lampiran ini sedang berjalan. Tunggu hingga proses sebelumnya selesai.',
            ], 429);
        }

        try {
            $cfg = $screeningService->ensureConfigured();
            if (($cfg['provider'] ?? '') === 'gemini') {
                $screening = $pipeline->auditPublicServiceAttachment(
                    $attachment,
                    auth()->id(),
                    $request->boolean('force_recheck')
                );
            } else {
                $screening = $screeningService->screenAttachment($attachment, [], auth()->id());
            }
            $attachment->refresh();

            return response()->json([
                'success' => true,
                'status' => $attachment->ai_status,
                'suspicion_level' => $screening->tingkat_kecurigaan,
                'score' => $screening->skor,
                'confidence' => $screening->keyakinan,
                'reason' => $screening->ringkasan,
                'screening' => [
                    'id' => $screening->id,
                    'provider' => $screening->provider,
                    'model_used' => $screening->model_used,
                    'attachments_count' => $screening->attachments_count,
                    'attachment_id' => $screening->attachment_id,
                    'tingkat_kecurigaan' => $screening->tingkat_kecurigaan,
                    'skor' => $screening->skor,
                    'keyakinan' => $screening->keyakinan,
                    'ringkasan' => $screening->ringkasan,
                    'screened_by_name' => $screening->screener?->nama_lengkap ?? $screening->screener?->username ?? 'Petugas',
                    'created_at_formatted' => $screening->created_at->format('d M Y, H:i').' WIB',
                ],
                'result' => $screening->result_json,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Attachment screening error', [
                'attachment_id' => $attachment->id,
                'user_id' => auth()->id(),
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan teknis pada server saat memeriksa dokumen. Silakan coba lagi atau periksa log server.',
            ], 500);
        } finally {
            $lock->release();
        }
    }
}

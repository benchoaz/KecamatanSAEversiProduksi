<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\Desa;
use App\Models\JobVacancy;
use App\Models\MasterLayanan;
use App\Models\PelayananFaq;
use App\Models\PengunjungKecamatan;
use App\Models\PublicService;
use App\Models\Umkm;
use App\Models\WorkDirectory;
use App\Traits\HasWhatsAppNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PelayananController extends Controller
{
    use HasWhatsAppNotifications;

    /**
     * Inbox Pengaduan & Pelayanan
     */
    public function inbox(Request $request)
    {
        $category = $request->query('category', 'pelayanan');
        $search = $request->query('search');
        $statusFilter = $request->query('status');
        $desaConfirmFilter = $request->query('desa_confirmation_status');

        $query = PublicService::with(['desa', 'previousSimilarSuccess', 'latestDocumentScreening', 'confirmedByOperator'])->withCount('attachments');

        // Mapping logic for strict separation
        if ($category === 'pelayanan') {
            $query->where('category', PublicService::CATEGORY_PELAYANAN);
        } elseif ($category === 'ekonomi') {
            $query->whereIn('category', [PublicService::CATEGORY_UMKM, PublicService::CATEGORY_PEKERJAAN]);
        } else {
            $query->where('category', $category);
        }

        // Apply Search
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('nama_pemohon', 'like', "%{$search}%")
                    ->orWhere('uraian', 'like', "%{$search}%")
                    ->orWhere('whatsapp', 'like', "%{$search}%")
                    ->orWhere('uuid', 'like', "%{$search}%")
                    ->orWhere('tracking_code', 'like', "%{$search}%")
                    ->orWhere('nik', 'like', "%{$search}%");
            });
        }

        // Apply Status Filter
        if ($statusFilter) {
            $query->where('status', $statusFilter);
        }

        if ($desaConfirmFilter) {
            $query->where('desa_confirmation_status', $desaConfirmFilter);
        }

        $complaints = $query->orderBy('created_at', 'desc')
            ->paginate(15)->withQueryString();

        $baseCatQuery = PublicService::query();
        if ($category === 'pelayanan') {
            $baseCatQuery->where('category', PublicService::CATEGORY_PELAYANAN);
        } elseif ($category === 'ekonomi') {
            $baseCatQuery->whereIn('category', [PublicService::CATEGORY_UMKM, PublicService::CATEGORY_PEKERJAAN]);
        } else {
            $baseCatQuery->where('category', $category);
        }

        $inboxStats = [
            'menunggu' => (clone $baseCatQuery)->where('status', PublicService::STATUS_MENUNGGU)->count(),
            'diproses' => (clone $baseCatQuery)->where('status', PublicService::STATUS_DIPROSES)->count(),
            'menunggu_desa' => (clone $baseCatQuery)->where('desa_confirmation_status', PublicService::DESA_CONFIRM_MENUNGGU)->count(),
            'selesai' => (clone $baseCatQuery)->where('status', PublicService::STATUS_SELESAI)->count(),
        ];

        return view('kecamatan.pelayanan.inbox', compact('complaints', 'category', 'search', 'statusFilter', 'desaConfirmFilter', 'inboxStats'));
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

        if (in_array($complaint->category, [PublicService::CATEGORY_UMKM, PublicService::CATEGORY_PEKERJAAN])) {
            $workDir = \App\Models\WorkDirectory::where('contact_phone', $complaint->whatsapp)
                ->where('display_name', $complaint->nama_pemohon)
                ->latest()
                ->first();

            return view('kecamatan.pelayanan.ekonomi_show', compact('complaint', 'workDir'));
        }

        $documentAiReady = false;
        $documentAiReason = null;
        try {
            app(\App\Services\DocumentScreeningService::class)->ensureConfigured();
            $documentAiReady = true;
        } catch (\RuntimeException $e) {
            $documentAiReason = $e->getMessage();
        }

        return view('kecamatan.pelayanan.show', compact('complaint', 'documentAiReady', 'documentAiReason'));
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

        // FR-7: Block completing a submission rejected by Operator Layanan Desa without explicit override reason
        if ($complaint->desa_confirmation_status === PublicService::DESA_CONFIRM_DITOLAK && $request->status === PublicService::STATUS_SELESAI) {
            $overrideChecked = $request->boolean('override_desa_rejection');
            $overrideReason = trim((string) $request->input('override_reason', ''));
            if (! $overrideChecked || mb_strlen($overrideReason) < 10) {
                return redirect()->back()
                    ->withErrors(['override_reason' => 'Berkas ini ditolak oleh Operator Layanan Desa. Untuk tetap menyelesaikan (override), centang persetujuan override dan isi alasan minimal 10 karakter.'])
                    ->withInput();
            }

            \App\Models\DesaConfirmation::create([
                'public_service_id' => $complaint->id,
                'desa_id' => $complaint->desa_id,
                'operator_id' => null,
                'decision' => 'override',
                'reason' => $overrideReason,
                'responded_from' => auth()->user()->username ?? 'admin',
                'channel' => 'override',
                'responded_at' => now(),
                'meta' => ['user_id' => auth()->id()],
            ]);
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

        $oldStatus = $complaint->status;

        // For WhatsApp completion type, wa_reply_text IS the public_response
        $publicResponse = $request->completion_type === 'whatsapp'
            ? $request->wa_reply_text
            : $request->public_response;

        $updateData = [
            'status' => $request->status,
            'internal_notes' => $request->internal_notes,
            'public_response' => $publicResponse,
            'handled_by' => auth()->id(),
            'handled_at' => now(),
            'completion_type' => $request->completion_type ?? null,
            'ready_at' => $request->ready_at ?? null,
            'pickup_person' => $request->pickup_person ?? null,
            'pickup_notes' => $request->pickup_notes ?? null,
        ];

        // Handle PDF upload for digital completion (stored on PRIVATE local disk, never public!)
        $pdfPrecheckWarnings = [];
        if ($request->hasFile('result_file')) {
            $path = $request->file('result_file')->store('private/public_services/results', 'local');
            $updateData['result_file_path'] = $path;
            $updateData['result_expires_at'] = now()->addDays(7);
            $updateData['result_downloaded_at'] = null;
            $updateData['result_download_count'] = 0;
            $updateData['result_purged_at'] = null;

            // Zero-token pre-check: verify BSrE signature & applicant name/NIK presence to prevent wrong-recipient upload
            try {
                $absPdf = \Illuminate\Support\Facades\Storage::disk('local')->path($path);
                $precheck = app(\App\Services\DocumentForensics\DocumentPreprocessorService::class)
                    ->verifyDukcapilResultPdf($absPdf, $complaint->nama_pemohon, $complaint->nik ?? null);
                $pdfPrecheckWarnings = $precheck['warnings'] ?? [];
            } catch (\Throwable $e) {
                // Non-blocking pre-check
            }
        }

        if (! empty($publicResponse)) {
            $updateData['responded_at'] = now();
        }

        $complaint->update($updateData);

        // LOG HISTORY
        \App\Models\PublicServiceHistory::create([
            'public_service_id' => $complaint->id,
            'user_id' => auth()->id(),
            'status_from' => $oldStatus,
            'status_to' => $request->status,
            'comment' => $request->internal_notes,
            'action_type' => 'status_update',
            'metadata' => [
                'public_response' => $publicResponse,
                'completion_type' => $request->completion_type,
            ],
        ]);

        // EXTRA HOOK FOR UMKM & JASA: Activate the WorkDirectory record!
        if (in_array($complaint->category, [PublicService::CATEGORY_UMKM, PublicService::CATEGORY_PEKERJAAN])) {
            $workDir = \App\Models\WorkDirectory::where('contact_phone', $complaint->whatsapp)
                ->where('display_name', $complaint->nama_pemohon)
                ->latest()
                ->first();

            if ($workDir && $request->status === PublicService::STATUS_SELESAI) {
                $workDir->update([
                    'status' => 'active',
                    'is_verified' => true,
                ]);
            } elseif ($workDir && $request->status === PublicService::STATUS_DITOLAK) {
                $workDir->update([
                    'status' => 'inactive',
                    'is_verified' => false,
                ]);
            }
        }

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
        \Illuminate\Support\Facades\Cache::forget('whatsapp_ai_knowledge_blocks_v2');

        return redirect()->route('kecamatan.pelayanan.faq.index')
            ->with('success', 'FAQ berhasil ditambahkan.');
    }

    /**
     * Sync FAQ from Master Layanan (Triggered via UI)
     */
    public function faqSync()
    {
        try {
            \Illuminate\Support\Facades\Artisan::call('faq:sync-services');
            \Illuminate\Support\Facades\Cache::forget('whatsapp_ai_knowledge_blocks_v2');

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
        \Illuminate\Support\Facades\Cache::forget('whatsapp_ai_knowledge_blocks_v2');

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
        ]);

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
        ]);

        $layanan->update($validated);

        return redirect()->route('kecamatan.pelayanan.layanan.index')->with('success', 'Layanan berhasil diperbarui.');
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

        $query = PublicService::with(['desa', 'handler'])
            ->where('category', PublicService::CATEGORY_PENGADUAN);

        if ($search) {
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

        // Filter all complaints (unlimited by source)
        $pengaduans = $query->orderBy('created_at', 'desc')
            ->paginate(15)->withQueryString();

        // Statistik pengaduan (all sources)
        $stats = [
            'total' => PublicService::where('category', PublicService::CATEGORY_PENGADUAN)
                ->count(),
            'menunggu' => PublicService::where('category', PublicService::CATEGORY_PENGADUAN)
                ->where('status', PublicService::STATUS_MENUNGGU)
                ->count(),
            'diproses' => PublicService::where('category', PublicService::CATEGORY_PENGADUAN)
                ->where('status', PublicService::STATUS_DIPROSES)
                ->count(),
            'selesai' => PublicService::where('category', PublicService::CATEGORY_PENGADUAN)
                ->where('status', PublicService::STATUS_SELESAI)
                ->count(),
        ];

        return view('kecamatan.pelayanan.pengaduan.index', compact('pengaduans', 'stats'));
    }

    public function pengaduanShow($id)
    {
        $pengaduan = PublicService::with(['desa', 'handler', 'attachments'])
            ->where('category', PublicService::CATEGORY_PENGADUAN)
            ->findOrFail($id);

        $desas = \App\Models\Desa::orderBy('nama_desa')->get();

        return view('kecamatan.pelayanan.pengaduan.show', compact('pengaduan', 'desas'));
    }

    /**
     * Update Data Pelapor (Verifikasi Sender Info)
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
        $pengaduan->update([
            'nama_pemohon' => $request->nama_pemohon,
            'nik' => $request->nik,
            'whatsapp' => $request->whatsapp,
            'desa_id' => $request->desa_id,
        ]);

        return redirect()->back()->with('success', 'Informasi pengirim berhasil diperbarui.');
    }

    /**
     * Update Status Pengaduan WhatsApp dengan notifikasi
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
        $oldStatus = $pengaduan->status;

        $updateData = [
            'status' => $request->status,
            'internal_notes' => $request->internal_notes,
            'public_response' => $request->public_response,
            'handled_by' => auth()->id(),
            'handled_at' => now(),
        ];

        if ($request->filled('public_response')) {
            $updateData['responded_at'] = now();
        }

        $pengaduan->update($updateData);

        // LOG HISTORY
        \App\Models\PublicServiceHistory::create([
            'public_service_id' => $pengaduan->id,
            'user_id' => auth()->id(),
            'status_from' => $oldStatus,
            'status_to' => $request->status,
            'comment' => $request->internal_notes,
            'action_type' => 'status_update',
            'metadata' => [
                'public_response' => $request->public_response,
            ],
        ]);

        // Kirim notifikasi WhatsApp jika diminta dan status berubah
        if ($request->boolean('send_whatsapp', true) && $pengaduan->whatsapp && $oldStatus !== $request->status) {
            $this->sendWaNotification($pengaduan, 'status_update');
        }

        return redirect()->back()->with('success', 'Status pengaduan berhasil diperbarui dan notifikasi WhatsApp terkirim.');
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

        \App\Models\PublicServiceHistory::create([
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

        $localDisk = \Illuminate\Support\Facades\Storage::disk('local');
        if ($localDisk->exists($clean)) {
            $localDisk->delete($clean);
        }

        $publicDisk = \Illuminate\Support\Facades\Storage::disk('public');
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

        $validated = $request->validate([
            'label' => 'required|string|max:120',
            'file' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
        ]);

        $file = $request->file('file');
        $filename = $file->hashName();
        $path = $file->storeAs('private/public_services/'.$service->id, $filename, 'local');

        $attachment = \App\Models\PublicServiceAttachment::create([
            'public_service_id' => $service->id,
            'label' => trim($validated['label']),
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'file_type' => $file->getClientMimeType(),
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
        $attachment = \App\Models\PublicServiceAttachment::findOrFail($attachmentId);
        $cleanRel = ltrim(str_replace('\\', '/', (string) $attachment->file_path), '/');

        if ($cleanRel === '' || str_contains($cleanRel, '..') || str_contains($cleanRel, "\0")) {
            abort(404);
        }

        $candidate = null;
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
                $candidate = $realCandidate;
                break;
            }
        }

        if (! $candidate) {
            abort(404, 'File lampiran tidak ditemukan.');
        }

        return response()->file($candidate, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Delete a single attachment (both physical file and database record).
     */
    public function destroyAttachment($attachmentId)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403, 'Hanya Super Admin yang berwenang menghapus lampiran warga.');

        $attachment = \App\Models\PublicServiceAttachment::findOrFail($attachmentId);
        $label = $attachment->label;
        $this->deletePhysicalFile($attachment->file_path);
        $attachment->delete();

        return redirect()->back()->with('success', 'Lampiran "'.$label.'" berhasil dihapus.');
    }

    /**
     * Run initial document authenticity screening across all attachments of a submission.
     */
    public function screenDocuments(Request $request, $id, \App\Services\DocumentScreeningService $screeningService)
    {
        $service = PublicService::findOrFail($id);

        $validated = $request->validate([
            'tahun_terbit' => 'nullable|string|max:20',
            'instansi_penerbit' => 'nullable|string|max:150',
            'tempat_tanggal_lahir' => 'nullable|string|max:150',
            'nama_orang_tua_pasangan' => 'nullable|string|max:255',
            'catatan_petugas' => 'nullable|string|max:500',
        ]);

        $lock = \Illuminate\Support\Facades\Cache::lock("doc_screen_service_{$service->id}", 60);
        if (! $lock->get()) {
            return response()->json([
                'success' => false,
                'message' => 'Pemeriksaan untuk berkas ini sedang berjalan. Tunggu hingga proses sebelumnya selesai.',
            ], 429);
        }

        try {
            $screening = $screeningService->screenService($service, $validated, auth()->id());

            return response()->json([
                'success' => true,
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
            \Illuminate\Support\Facades\Log::error('Document screening error', [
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
        \Illuminate\Http\Request $request,
        $attachmentId,
        \App\Services\DocumentScreeningService $screeningService,
        \App\Services\DocumentForensics\DocumentAuditPipelineService $pipeline
    ) {
        $attachment = \App\Models\PublicServiceAttachment::with('publicService')->findOrFail($attachmentId);

        $lock = \Illuminate\Support\Facades\Cache::lock("doc_screen_att_{$attachment->id}", 60);
        if (! $lock->get()) {
            return response()->json([
                'success' => false,
                'message' => 'Pemeriksaan untuk lampiran ini sedang berjalan. Tunggu hingga proses sebelumnya selesai.',
            ], 429);
        }

        try {
            $cfg = $screeningService->ensureConfigured();
            if (($cfg['provider'] ?? '') === 'gemini') {
                $screening = $pipeline->auditPublicServiceAttachment($attachment, auth()->id());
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
            \Illuminate\Support\Facades\Log::error('Attachment screening error', [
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

<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Desa;
use App\Models\MasterLayanan;
use App\Models\PublicService;
use App\Models\PublicServiceAttachment;
use App\Models\ServiceNode;
use App\Services\DesaConfirmationService;
use App\Services\WhatsApp\ServiceMemoryMatcher;
use App\Traits\HasWhatsAppNotifications;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LayananController extends Controller
{
    use HasWhatsAppNotifications;

    /**
     * Show dynamic layanan page (besluit tree or legacy fallback)
     */
    public function showLayanan(string $slug)
    {
        // Cari berdasarkan slug ATAU nama layanan (backward compatible)
        $layanan = MasterLayanan::where(function ($q) use ($slug) {
            $q->where('slug', $slug)
                ->orWhere('nama_layanan', $slug);
        })->first();

        if (! $layanan) {
            abort(404);
        }

        $activeServiceNotices = app(ServiceMemoryMatcher::class)->getActiveNoticesForService($layanan);

        // Jika layanan terdaftar namun sedang dinonaktifkan sementara, redirect ramah ke /layanan (jangan layar 404 kosong)
        if (! $layanan->is_active) {
            $detail = ! empty($activeServiceNotices)
                ? $activeServiceNotices[0]
                : 'Pengajuan online untuk layanan ini sedang ditutup sementara. Silakan hubungi petugas Kecamatan atau cek kembali secara berkala.';

            return redirect()->route('layanan')
                ->with('service_notice', "Layanan {$layanan->nama_layanan}: {$detail}");
        }

        $desas = Desa::orderBy('nama_desa')->get();

        // Jika punya node → tampil step navigator baru
        if ($layanan->has_nodes) {
            $nodes = ServiceNode::where('master_layanan_id', $layanan->id)
                ->whereNull('parent_id')
                ->where('is_active', true)
                ->orderBy('urutan')
                ->get();
        }

        // Bangun requirements dari attachment_requirements (berlaku untuk semua mode)
        $masterRequirements = ! empty($layanan->attachment_requirements)
            ? collect($layanan->attachment_requirements)->values()->map(fn ($r, $i) => [
                'id' => 999000 + $i,
                'label' => (string) $r,
                'type' => 'file_upload',
                'is_required' => ! $this->isRequirementOptional((string) $r),
                'description' => null,
                'accepted_types' => 'jpg,jpeg,png,webp,pdf',
                'max_size_mb' => 5,
            ])->values()->all()
            : [];

        return view('public.service_navigator', [
            'layanan' => $layanan,
            'rootNodes' => $nodes ?? [],
            'desas' => $desas,
            'directSubmission' => ! $layanan->has_nodes,
            // Untuk layanan tanpa node: tampilkan langsung
            // Untuk layanan dengan node: requirements ditampilkan sebagai "syarat umum" di bawah node
            'requirements' => ! $layanan->has_nodes ? $masterRequirements : [],
            'masterRequirements' => $masterRequirements,
            'activeServiceNotices' => $activeServiceNotices,
        ]);
    }

    /**
     * Show the unified application form (legacy hardcoded types)
     */
    public function showForm($type)
    {
        $validTypes = ['ktp', 'kk', 'akta', 'sktm', 'domisili', 'nikah', 'bpjs'];

        if (in_array($type, $validTypes)) {
            $desas = Desa::orderBy('nama_desa')->get();
            $context = $this->getServiceContext($type);

            return view('public.apply', compact('type', 'desas', 'context'));
        }

        // Check if it's a dynamic service (MasterLayanan)
        return $this->showLayanan($type);
    }

    /**
     * Store the service application
     */
    public function store(Request $request)
    {
        $messages = [
            'nama_pemohon.required' => 'Nama lengkap wajib diisi sesuai KTP.',
            'nik.required' => 'Nomor NIK wajib diisi.',
            'nik.size' => 'Nomor NIK harus tepat 16 digit angka.',
            'nik.regex' => 'Nomor NIK harus berupa angka.',
            'whatsapp.required' => 'Nomor WhatsApp wajib diisi untuk pengiriman PIN.',
            'whatsapp.min' => 'Nomor WhatsApp tidak valid (minimal 10 digit).',
            'desa_id.required' => 'Silakan pilih desa domisili Anda.',
            'uraian.max' => 'Catatan terlalu panjang (maksimal 1000 karakter).',
            'attachments.required' => 'Permohonan belum dapat diproses karena dokumen persyaratan wajib belum dilampirkan.',
            'attachments.min' => 'Wajib melampirkan minimal 1 foto/scan dokumen persyaratan asli.',
            'attachments.*.required' => 'File dokumen persyaratan tidak boleh kosong.',
            'attachments.*.mimes' => 'Format file harus berupa JPG, PNG, WebP, atau PDF.',
            'attachments.*.max' => 'Ukuran file maksimal adalah 5MB.',
        ];

        $request->validate([
            'type' => 'required|string|in:ktp,kk,akta,sktm,domisili,nikah,bpjs',
            'nama_pemohon' => 'required|string|max:255',
            'nik' => 'required|string|size:16|regex:/^[0-9]+$/',
            'whatsapp' => 'required|string|min:10',
            'desa_id' => 'required|exists:desa,id',
            'uraian' => 'nullable|string|max:1000',
            'attachments' => 'required|array|min:1|max:12',
            'attachments.*' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
        ], $messages);

        if ($qualityError = $this->validateAttachmentImages($request->file('attachments', []))) {
            return response()->json([
                'success' => false,
                'message' => $qualityError,
            ], 422);
        }

        $storedPaths = [];
        try {
            return DB::transaction(function () use ($request, &$storedPaths) {
                $waLegacy = preg_replace('/[^0-9]/', '', (string) $request->whatsapp);
                if (str_starts_with($waLegacy, '0')) {
                    $waLegacy = '62'.substr($waLegacy, 1);
                }
                if ($waLegacy !== '' && ! str_starts_with($waLegacy, '62')) {
                    $waLegacy = '62'.$waLegacy;
                }

                // 1. Create PublicService Record
                $service = PublicService::create([
                    'uuid' => (string) Str::uuid(),
                    'category' => PublicService::CATEGORY_PELAYANAN,
                    'jenis_layanan' => strtoupper($request->type),
                    'nama_pemohon' => $request->nama_pemohon,
                    'nik' => $request->nik,
                    'whatsapp' => $waLegacy,
                    'desa_id' => $request->desa_id,
                    'uraian' => $request->uraian ?? 'Pengajuan online '.strtoupper($request->type),
                    'status' => PublicService::STATUS_MENUNGGU,
                    'source' => 'web_portal',
                    'is_agreed' => true,
                    'ip_address' => $request->ip(),
                ]);

                // 2. Handle Attachments (saved to private disk)
                if ($request->hasFile('attachments')) {
                    foreach ($request->file('attachments') as $index => $file) {
                        $path = $file->storeAs('private/public_services/'.$service->id, $file->hashName(), 'local');
                        $storedPaths[] = $path;
                        $sha256 = $file->getRealPath() ? (@hash_file('sha256', $file->getRealPath()) ?: null) : null;

                        PublicServiceAttachment::create([
                            'public_service_id' => $service->id,
                            'label' => $request->attachment_labels[$index] ?? 'Lampiran '.($index + 1),
                            'file_path' => $path,
                            'original_name' => $this->sanitizeOriginalFilename($file->getClientOriginalName()),
                            'file_type' => $file->getMimeType() ?: 'application/octet-stream',
                            'file_sha256' => $sha256,
                            'uploaded_by_role' => 'pemohon',
                        ]);

                        // Backward compatibility for old columns if they exist
                        if ($index === 0) {
                            $service->update(['file_path_1' => $path]);
                        }
                        if ($index === 1) {
                            $service->update(['file_path_2' => $path]);
                        }
                    }
                }

                // 3. Send WhatsApp Notification (submission) & OLD village confirmation after commit
                $serviceId = $service->id;
                DB::afterCommit(function () use ($serviceId) {
                    $fresh = PublicService::with('desa')->find($serviceId);
                    if (! $fresh) {
                        return;
                    }
                    app(DesaConfirmationService::class)->initiateIfRequired($fresh);
                    $fresh->refresh();
                    $this->sendWaNotification($fresh, 'submission');
                });

                return response()->json([
                    'success' => true,
                    'message' => 'Permohonan berhasil dikirim!',
                    'tracking_code' => $service->tracking_code,
                    'uuid' => $service->uuid,
                    'redirect' => route('layanan').'?q='.$service->tracking_code,
                ]);
            });
        } catch (\Exception $e) {
            foreach ($storedPaths as $p) {
                Storage::disk('local')->delete($p);
            }
            \Log::error('Service Submission Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan sistem. Silakan coba lagi.',
            ], 500);
        }
    }

    public function storeNodeBased(Request $request)
    {
        $node = $request->node_id ? ServiceNode::find($request->node_id) : null;
        $showIdentity = $node ? $node->show_identity_form : true;

        $messages = [
            'nama_pemohon.required' => 'Nama lengkap wajib diisi.',
            'nik.required' => 'Nomor NIK wajib diisi.',
            'nik.size' => 'Nomor NIK harus 16 digit.',
            'nik.regex' => 'Nomor NIK harus berupa angka.',
            'whatsapp.required' => 'Nomor WhatsApp wajib diisi.',
            'whatsapp.min' => 'Nomor WhatsApp minimal 9 digit.',
            'no_kk.size' => 'Nomor KK harus 16 digit.',
            'no_kk.regex' => 'Nomor KK harus berupa angka.',
            'desa_id.required' => 'Silakan pilih desa domisili.',
            'is_agreed.accepted' => 'Anda harus menyetujui pernyataan kebenaran data.',
            'attachments.*.max' => 'Ukuran file maksimal 5MB.',
            'child_dob.date' => 'Format tanggal lahir anak tidak valid.',
        ];

        $request->validate([
            'node_id' => 'nullable|exists:service_nodes,id',
            'master_layanan_id' => 'required|exists:master_layanan,id',
            'nama_pemohon' => $showIdentity ? 'required|string|max:255' : 'nullable|string|max:255',
            'nik' => $showIdentity ? 'required|string|size:16|regex:/^[0-9]+$/' : 'nullable|string|size:16|regex:/^[0-9]+$/',
            'whatsapp' => $showIdentity ? 'required|string|min:9|max:15|regex:/^[0-9+]+$/' : 'nullable|string|min:9|max:15|regex:/^[0-9+]+$/',
            'desa_id' => $showIdentity ? 'required|exists:desa,id' : 'nullable|exists:desa,id',
            'uraian' => 'nullable|string|max:1000',
            'is_agreed' => 'required|accepted',
            'attachments' => 'nullable|array|max:12',
            'attachments.*' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
            'attachment_req_ids' => 'nullable|array',

            // Applicant Extra Info
            'applicant_name' => 'nullable|string|max:255',
            'applicant_nik' => 'nullable|string|size:16',
            'no_kk' => 'nullable|string|size:16|regex:/^[0-9]+$/',

            // Child Extra Info
            'child_gender' => 'nullable|string|max:20',
            'child_pob' => 'nullable|string|max:255',
            'child_dob' => 'nullable|date',
        ], $messages);

        // Hard Gate: Pastikan seluruh dokumen persyaratan wajib telah dilampirkan
        $layananCheck = MasterLayanan::findOrFail($request->master_layanan_id);
        if (! $layananCheck->is_active) {
            return response()->json([
                'success' => false,
                'message' => "Pengajuan online untuk layanan {$layananCheck->nama_layanan} sedang dinonaktifkan sementara.",
            ], 422);
        }

        $nodeCheck = $request->node_id ? ServiceNode::find($request->node_id) : null;

        if ($nodeCheck && $nodeCheck->master_layanan_id != $layananCheck->id) {
            return response()->json([
                'success' => false,
                'message' => 'Akses sub-layanan tidak valid untuk jenis layanan ini.',
            ], 403);
        }

        if ($nodeCheck && ! $nodeCheck->is_active) {
            return response()->json([
                'success' => false,
                'message' => "Sub-layanan {$nodeCheck->name} sedang dinonaktifkan sementara.",
            ], 422);
        }

        $uploadedAttachments = (array) $request->file('attachments', []);
        $validUploadedIndices = [];
        foreach ($uploadedAttachments as $idx => $file) {
            if ($file && $file->isValid()) {
                $validUploadedIndices[] = $idx;
            }
        }

        $reqIdsInput = (array) $request->input('attachment_req_ids', []);
        $missingRequirements = [];

        if ($nodeCheck) {
            $requiredReqs = \DB::table('service_requirements')
                ->where('node_id', $nodeCheck->id)
                ->where('type', 'file_upload')
                ->where('is_required', true)
                ->get(['id', 'label']);

            if ($requiredReqs->isNotEmpty()) {
                if (! empty($reqIdsInput)) {
                    $uploadedReqIds = [];
                    foreach ($validUploadedIndices as $idx) {
                        if (isset($reqIdsInput[$idx]) && $reqIdsInput[$idx] !== null && $reqIdsInput[$idx] !== '') {
                            $uploadedReqIds[] = (int) $reqIdsInput[$idx];
                        }
                    }
                    foreach ($requiredReqs as $req) {
                        if (! in_array((int) $req->id, $uploadedReqIds, true)) {
                            $missingRequirements[] = (string) $req->label;
                        }
                    }
                } elseif (count($validUploadedIndices) < $requiredReqs->count()) {
                    $missingRequirements = $requiredReqs->pluck('label')->map(fn ($l) => (string) $l)->all();
                }
            } elseif (empty($validUploadedIndices)) {
                $missingRequirements[] = 'Minimal 1 foto/scan dokumen persyaratan asli';
            }
        } elseif (! empty($layananCheck->attachment_requirements)) {
            $masterReqs = array_values(array_filter(array_map('trim', (array) $layananCheck->attachment_requirements)));
            $requiredMasterReqs = [];
            foreach ($masterReqs as $idx => $reqLabel) {
                if (! $this->isRequirementOptional((string) $reqLabel)) {
                    $requiredMasterReqs[999000 + $idx] = (string) $reqLabel;
                }
            }

            if (! empty($requiredMasterReqs)) {
                $uploadedReqIds = [];
                foreach ($validUploadedIndices as $idx) {
                    if (isset($reqIdsInput[$idx]) && $reqIdsInput[$idx] !== null && $reqIdsInput[$idx] !== '') {
                        $uploadedReqIds[] = (int) $reqIdsInput[$idx];
                    }
                }

                if (! empty($uploadedReqIds)) {
                    foreach ($requiredMasterReqs as $reqId => $reqLabel) {
                        if (! in_array((int) $reqId, $uploadedReqIds, true)) {
                            $missingRequirements[] = $reqLabel;
                        }
                    }
                } elseif (count($validUploadedIndices) < count($requiredMasterReqs)) {
                    $missingRequirements = array_slice(array_values($requiredMasterReqs), count($validUploadedIndices));
                }
            } elseif (empty($validUploadedIndices)) {
                $missingRequirements[] = 'Minimal 1 foto/scan dokumen persyaratan asli';
            }
        } elseif (empty($validUploadedIndices)) {
            $missingRequirements[] = 'Minimal 1 foto/scan dokumen persyaratan asli';
        }

        if (! empty($missingRequirements)) {
            return response()->json([
                'success' => false,
                'message' => 'Permohonan belum dapat diproses. Dokumen persyaratan wajib berikut belum dilampirkan: '.implode(', ', $missingRequirements).'.',
                'missing_requirements' => $missingRequirements,
            ], 422);
        }

        if ($qualityError = $this->validateAttachmentImages($request->file('attachments', []))) {
            return response()->json([
                'success' => false,
                'message' => $qualityError,
            ], 422);
        }

        $storedPaths = [];
        try {
            return DB::transaction(function () use ($request, &$storedPaths) {
                $layanan = MasterLayanan::findOrFail($request->master_layanan_id);
                $node = $request->node_id ? ServiceNode::find($request->node_id) : null;

                if ($node && $node->master_layanan_id != $layanan->id) {
                    abort(403, 'Akses node tidak valid untuk layanan ini.');
                }

                $wa = preg_replace('/[^0-9]/', '', $request->whatsapp ?? '');
                if (str_starts_with($wa, '0')) {
                    $wa = '62'.substr($wa, 1);
                }
                if (! str_starts_with($wa, '62') && ! empty($wa)) {
                    $wa = '62'.$wa;
                }

                $serviceData = [
                    'uuid' => (string) Str::uuid(),
                    'category' => PublicService::CATEGORY_PELAYANAN,
                    'jenis_layanan' => $node ? $layanan->nama_layanan.' — '.$node->name : $layanan->nama_layanan,
                    'nama_pemohon' => $request->nama_pemohon,
                    'nik' => $request->nik,
                    'whatsapp' => $wa,
                    'desa_id' => $request->desa_id,
                    'uraian' => $request->uraian ?? 'Pengajuan online: '.($node ? $layanan->nama_layanan.' — '.$node->name : $layanan->nama_layanan),
                    'status' => PublicService::STATUS_MENUNGGU,
                    'source' => 'web_portal',
                    'is_agreed' => true,
                    'ip_address' => $request->ip(),
                ];

                // Build rich Uraian with extra data
                $extraUraian = '';

                if ($request->no_kk) {
                    $extraUraian .= "\nNO. KK: ".$request->no_kk;
                }

                // Child Data (if birth service)
                if ($request->child_gender || $request->child_pob || $request->child_dob) {
                    $extraUraian .= "\n\n--- DETAIL SUBJEK (ANAK) ---\n";
                    $extraUraian .= 'Jenis Kelamin: '.($request->child_gender ?? '-')."\n";
                    $extraUraian .= 'Tempat Lahir: '.($request->child_pob ?? '-')."\n";
                    $extraUraian .= 'Tanggal Lahir: '.($request->child_dob ?? '-')."\n";
                }

                // Applicant Data (if child is main subject)
                if ($request->applicant_name || $request->applicant_nik) {
                    $extraUraian .= "\n\n--- DATA PEMOHON (ORANG TUA/WALI) ---\n";
                    $extraUraian .= 'Nama: '.($request->applicant_name ?? '-')."\n";
                    $extraUraian .= 'NIK: '.($request->applicant_nik ?? '-')."\n";
                }

                if (! empty($extraUraian)) {
                    $serviceData['uraian'] = ($serviceData['uraian'] ?? '').$extraUraian;
                }

                if (Schema::hasColumn('public_services', 'service_node_id')) {
                    $serviceData['service_node_id'] = $node?->id;
                }

                $service = PublicService::create($serviceData);

                if ($request->hasFile('attachments')) {
                    $reqIds = $request->input('attachment_req_ids', []);
                    $labels = $request->input('attachment_labels', []);

                    $validReqIds = [];
                    if (! empty($reqIds)) {
                        $validReqIds = \DB::table('service_requirements')->whereIn('id', array_filter($reqIds))->pluck('id')->flip()->all();
                    }

                    foreach ($request->file('attachments') as $idx => $file) {
                        if (! $file || ! $file->isValid()) {
                            continue;
                        }
                        $path = $file->storeAs('private/public_services/'.$service->id, $file->hashName(), 'local');
                        $storedPaths[] = $path;
                        $reqId = $reqIds[$idx] ?? null;
                        $sha256 = $file->getRealPath() ? (@hash_file('sha256', $file->getRealPath()) ?: null) : null;

                        PublicServiceAttachment::create([
                            'public_service_id' => $service->id,
                            'requirement_id' => (isset($validReqIds[$reqId]) ? $reqId : null),
                            'label' => $labels[$idx] ?? 'Lampiran '.($idx + 1),
                            'file_path' => $path,
                            'original_name' => $this->sanitizeOriginalFilename($file->getClientOriginalName()),
                            'file_type' => $file->getMimeType() ?: 'application/octet-stream',
                            'file_sha256' => $sha256,
                            'uploaded_by_role' => 'pemohon',
                        ]);

                        // Backward compatibility for legacy views/exports reading file_path_1 / file_path_2
                        if ($idx === 0) {
                            $service->update(['file_path_1' => $path]);
                        }
                        if ($idx === 1) {
                            $service->update(['file_path_2' => $path]);
                        }
                    }
                }

                $serviceId = $service->id;
                DB::afterCommit(function () use ($serviceId) {
                    $fresh = PublicService::with('desa')->find($serviceId);
                    if (! $fresh) {
                        return;
                    }
                    app(DesaConfirmationService::class)->initiateIfRequired($fresh);
                    $fresh->refresh();
                    $this->sendWaNotification($fresh, 'submission');
                });

                return response()->json([
                    'success' => true,
                    'tracking_code' => $service->tracking_code,
                    'uuid' => $service->uuid,
                    'redirect' => route('layanan').'?q='.$service->tracking_code,
                ]);
            });
        } catch (\Exception $e) {
            foreach ($storedPaths as $p) {
                Storage::disk('local')->delete($p);
            }
            \Log::error('Node Submission Error: '.$e->getMessage(), ['exception' => $e]);

            return response()->json(['success' => false, 'message' => 'Terjadi kesalahan teknis pada server saat mengirim permohonan. Silakan coba lagi.'], 500);
        }
    }

    /**
     * Get specific requirements and context for each service type
     */
    protected function getServiceContext($type)
    {
        $contexts = [
            'ktp' => [
                'title' => 'Permohonan KTP-el',
                'icon' => 'fas fa-id-card',
                'color' => 'blue',
                'requirements' => [
                    'Foto Kartu Keluarga (KK) asli (maks. 5 MB)',
                    'Bukti perekaman / Surat Kehilangan Polsek / foto KTP-el rusak (sesuai kasus)',
                    'Catatan: Tidak perlu Surat Pengantar RT/RW',
                ],
            ],
            'kk' => [
                'title' => 'Pembaruan Kartu Keluarga (KK)',
                'icon' => 'fas fa-users',
                'color' => 'emerald',
                'requirements' => [
                    'Foto Kartu Keluarga (KK) asli (maks. 5 MB)',
                    'Buku Nikah / Akta Perkawinan / Akta Lahir / SKPWNI / Surat Kehilangan (sesuai jenis perubahan)',
                    'Catatan: Tidak perlu Surat Pengantar RT/RW dan tidak perlu pas foto 3x4',
                ],
            ],
            'akta' => [
                'title' => 'Akta Kelahiran/Kematian',
                'icon' => 'fas fa-file-signature',
                'color' => 'amber',
                'requirements' => [
                    'Foto Surat Keterangan Lahir/Kematian asli dari RS/Bidan/Desa (maks. 5 MB)',
                    'Foto KK & KTP-el asli pemohon/orang tua',
                    'Foto Buku Nikah/Akta Perkawinan (untuk Akta Kelahiran) atau SPTJM bila belum ada',
                ],
            ],
            'sktm' => [
                'title' => 'Surat Keterangan Tidak Mampu',
                'icon' => 'fas fa-hand-holding-heart',
                'color' => 'rose',
                'requirements' => [
                    'Surat Pengantar RT/RW/Desa',
                    'Fotokopi KTP & KK',
                    'Foto Rumah (Tampak Depan)',
                ],
            ],
            'domisili' => [
                'title' => 'Surat Keterangan Domisili',
                'icon' => 'fas fa-map-marker-alt',
                'color' => 'teal',
                'requirements' => [
                    'Surat Pengantar Desa',
                    'Fotokopi KTP & KK',
                ],
            ],
            'nikah' => [
                'title' => 'Rekomendasi Nikah (N1-N4)',
                'icon' => 'fas fa-heart',
                'color' => 'pink',
                'requirements' => [
                    'Fotokopi KTP & KK Calon Pengantin',
                    'Fotokopi KTP & KK Orang Tua',
                    'Pas Foto Background Biru',
                ],
            ],
            'bpjs' => [
                'title' => 'Pendaftaran/Update BPJS PBI',
                'icon' => 'fas fa-hospital-user',
                'color' => 'indigo',
                'requirements' => [
                    'Fotokopi KTP & KK',
                    'Surat Keterangan Tidak Mampu (SKTM)',
                ],
            ],
        ];

        return $contexts[$type] ?? $contexts['ktp'];
    }

    /**
     * Validate uploaded image attachments are readable and meet minimum resolution (>= 320x320 px)
     * so forensic/OCR screening stays reliable. PDFs are skipped here.
     *
     * @param  array<int, UploadedFile|null>  $files
     */
    private function validateAttachmentImages(array $files): ?string
    {
        foreach ($files as $idx => $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }
            $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType());
            if ($mime === 'application/pdf') {
                continue;
            }
            $realPath = $file->getRealPath();
            if (! $realPath) {
                continue;
            }
            $label = 'Lampiran '.($idx + 1);
            $imgInfo = @getimagesize($realPath);
            if ($imgInfo === false) {
                return "{$label} tampak rusak atau bukan gambar valid. Silakan unggah ulang.";
            }
            $w = (int) ($imgInfo[0] ?? 0);
            $h = (int) ($imgInfo[1] ?? 0);
            if ($w < 320 || $h < 320) {
                return "Resolusi {$label} terlalu rendah ({$w}×{$h} px). Minimal 320×320 px agar teks terbaca jelas.";
            }
            if ($w > 8000 || $h > 8000) {
                return "Dimensi {$label} terlalu besar ({$w}×{$h} px). Maksimal 8000×8000 px.";
            }
        }

        return null;
    }

    /**
     * Detect conditional/optional master attachment requirements by label wording
     * (e.g., KIA photo for age >= 5, deceased KTP "bila ada", SPTJM "bila ...").
     */
    private function isRequirementOptional(string $label): bool
    {
        $lower = mb_strtolower($label, 'UTF-8');

        return str_contains($lower, 'opsional')
            || str_contains($lower, 'jika ada')
            || str_contains($lower, 'bila ada')
            || str_contains($lower, 'bila di bawah')
            || str_contains($lower, 'khusus anak usia 5 tahun')
            || str_contains($lower, 'apabila ada')
            || str_contains($lower, 'apabila diperlukan');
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
}

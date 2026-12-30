<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WhatsappSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'phone',
        'state',
        'temp_data',
    ];

    protected $casts = [
        'temp_data' => 'array',
        'updated_at' => 'datetime',
    ];

    /**
     * Get or create session for a phone number
     */
    public static function getOrCreate(string $phone): self
    {
        return static::firstOrCreate(
            ['phone' => $phone],
            ['state' => null, 'temp_data' => null]
        );
    }

    /**
     * Update session state (clears reminder flag when user advances to a new step)
     */
    public function updateState(?string $state, ?array $tempData = null): void
    {
        $payload = ['state' => $state];
        if ($tempData !== null) {
            unset($tempData['reminded_at']);
            $payload['temp_data'] = $tempData;
        } elseif (is_array($this->temp_data) && array_key_exists('reminded_at', $this->temp_data)) {
            $td = $this->temp_data;
            unset($td['reminded_at']);
            $payload['temp_data'] = $td;
        }
        $this->update($payload);
    }

    /**
     * Clear session data
     */
    public function clear(): void
    {
        $this->update([
            'state' => null,
            'temp_data' => null,
        ]);
    }

    /**
     * Check if session is active
     */
    public function isActive(): bool
    {
        return ! is_null($this->state);
    }

    /**
     * Whether this session is in a multi-step guided flow (UMKM, Jasa, Pengaduan)
     * that deserves a 12-hour TTL, 2-hour gentle reminder, and expiry notification.
     */
    public function isGuidedFlow(): bool
    {
        $state = (string) ($this->state ?? '');
        if ($state === '') {
            return false;
        }

        return str_starts_with($state, 'UMKM_PROMO_')
            || str_starts_with($state, 'JASA_REG_')
            || str_starts_with($state, 'JASA_DEL_')
            || str_starts_with($state, 'WAITING_COMPLAINT_')
            || str_starts_with($state, 'COMPLAINT_');
    }

    /**
     * Human-readable flow & step description for reminders and expiry notifications.
     *
     * @return array{flow: string, step: string, restart_hint: string}|null
     */
    public function guidedFlowMeta(): ?array
    {
        $state = (string) ($this->state ?? '');
        if (! $this->isGuidedFlow()) {
            return null;
        }

        $umkmName = trim((string) data_get($this->temp_data, 'nama_usaha', ''));
        $suffix = $umkmName !== '' ? " ({$umkmName})" : '';

        return match ($state) {
            'UMKM_PROMO_EXISTING_CHOICE' => [
                'flow' => 'Promosi Produk UMKM'.$suffix,
                'step' => 'Pilihan Tambah Produk / Kelola Usaha',
                'restart_hint' => 'daftar umkm',
            ],
            'UMKM_PROMO_NAMA_DESA' => [
                'flow' => 'Promosi Produk UMKM',
                'step' => 'Langkah 1/4 — Nama Usaha & Desa',
                'restart_hint' => 'daftar umkm',
            ],
            'UMKM_PROMO_PRODUK_HARGA' => [
                'flow' => 'Promosi Produk UMKM'.$suffix,
                'step' => 'Langkah 2/4 — Produk, Harga & Keunggulan',
                'restart_hint' => 'daftar umkm',
            ],
            'UMKM_PROMO_FOTO' => [
                'flow' => 'Promosi Produk UMKM'.$suffix,
                'step' => 'Langkah 3/4 — Kirim Foto Produk',
                'restart_hint' => 'daftar umkm',
            ],
            'UMKM_PROMO_CONFIRM' => [
                'flow' => 'Promosi Produk UMKM'.$suffix,
                'step' => 'Langkah 4/4 — Konfirmasi (balas YA / BATAL)',
                'restart_hint' => 'daftar umkm',
            ],
            'JASA_REG_EXISTING' => [
                'flow' => 'Pengelolaan Data Jasa Warga',
                'step' => 'Pilihan Ubah Status Buka/Libur atau Hapus Jasa',
                'restart_hint' => 'daftar jasa',
            ],
            'JASA_REG_DELETE_CONFIRM', 'JASA_DEL_CONFIRM' => [
                'flow' => 'Penonaktifan Data Jasa Warga',
                'step' => 'Konfirmasi penonaktifan (balas YA / BATAL)',
                'restart_hint' => 'hapus jasa',
            ],
            'JASA_REG_NAMA_DESA' => [
                'flow' => 'Pendaftaran Jasa Warga',
                'step' => 'Langkah 1/4 — Nama & Desa',
                'restart_hint' => 'daftar jasa',
            ],
            'JASA_REG_JENIS_TARIF' => [
                'flow' => 'Pendaftaran Jasa Warga',
                'step' => 'Langkah 2/4 — Jenis Jasa, Tarif & Keahlian',
                'restart_hint' => 'daftar jasa',
            ],
            'JASA_REG_FOTO' => [
                'flow' => 'Pendaftaran Jasa Warga',
                'step' => 'Langkah 3/4 — Foto Kerja/Alat (opsional)',
                'restart_hint' => 'daftar jasa',
            ],
            'JASA_REG_CONFIRM' => [
                'flow' => 'Pendaftaran Jasa Warga',
                'step' => 'Langkah 4/4 — Persetujuan Publik (balas YA / BATAL)',
                'restart_hint' => 'daftar jasa',
            ],
            'WAITING_COMPLAINT_NAME' => [
                'flow' => 'Pengaduan / Aspirasi Masyarakat',
                'step' => 'Langkah 1/3 — Nama Pelapor (atau ANONIM)',
                'restart_hint' => 'PENGADUAN',
            ],
            'WAITING_COMPLAINT_DESA' => [
                'flow' => 'Pengaduan / Aspirasi Masyarakat',
                'step' => 'Langkah 2/3 — Lokasi Desa Kejadian',
                'restart_hint' => 'PENGADUAN',
            ],
            'WAITING_COMPLAINT_CONTENT' => [
                'flow' => 'Pengaduan / Aspirasi Masyarakat',
                'step' => 'Langkah 3/3 — Isi Laporan & Foto Bukti',
                'restart_hint' => 'PENGADUAN',
            ],
            'WAITING_COMPLAINT_CONFIRM' => [
                'flow' => 'Pengaduan / Aspirasi Masyarakat',
                'step' => 'Konfirmasi Pengiriman Pengaduan (balas YA / BATAL)',
                'restart_hint' => 'PENGADUAN',
            ],
            default => str_starts_with($state, 'JASA_')
                ? [
                    'flow' => 'Pendaftaran / Kelola Jasa Warga',
                    'step' => 'Tahap pengisian data jasa',
                    'restart_hint' => 'daftar jasa',
                ]
                : [
                    'flow' => 'Pengaduan / Aspirasi Masyarakat',
                    'step' => 'Tahap pengisian laporan pengaduan',
                    'restart_hint' => 'PENGADUAN',
                ],
        };
    }

    /**
     * Check if session is stale.
     */
    public function isStale(): bool
    {
        if ($this->isActive()) {
            // Trusted admin confirmation/PIN flows need 5 minutes to read preview & reply
            if (str_starts_with((string) $this->state, 'TRUSTED_')) {
                return abs($this->updated_at->diffInSeconds(Carbon::now(), true)) > 300;
            }

            // Multi-step guided citizen flows (UMKM, Jasa, Pengaduan): 12 hours so citizens have time to prepare photos/info
            if ($this->isGuidedFlow()) {
                return abs($this->updated_at->diffInSeconds(Carbon::now(), true)) > 43200;
            }

            // Search modes expire faster (15 minutes) so returning citizens aren't trapped in search
            if (in_array((string) $this->state, ['MENU_JASA', 'WAITING_UMKM_SEARCH'], true)) {
                return abs($this->updated_at->diffInSeconds(Carbon::now(), true)) > 900;
            }

            // Menu navigation / sub-menus / status PIN: 30 minutes
            return abs($this->updated_at->diffInSeconds(Carbon::now(), true)) > 1800;
        }

        return abs($this->updated_at->diffInMinutes(Carbon::now(), true)) > 30;
    }

    /**
     * Get temporary data value
     */
    public function getTempValue(string $key, $default = null)
    {
        return data_get($this->temp_data, $key, $default);
    }

    /**
     * Set temporary data value
     */
    public function setTempValue(string $key, $value): void
    {
        $tempData = $this->temp_data ?? [];
        data_set($tempData, $key, $value);
        $this->update(['temp_data' => $tempData]);
    }
}

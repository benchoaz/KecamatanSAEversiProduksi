<?php

namespace Database\Seeders;

use App\Models\Facility;
use App\Services\ModuleSettingsService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class FacilitySeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('facilities')) {
            return;
        }

        $regionName = (string) (appProfile()?->full_region_name ?: 'Kecamatan');

        Facility::updateOrCreate(
            ['slug' => 'aula-pendopo-kantor'],
            [
                'name' => 'Aula / Pendopo Kantor',
                'category' => Facility::CATEGORY_RUANG_PERTEMUAN,
                'description' => "Pendopo dan aula serbaguna Kantor {$regionName} untuk rapat koordinasi, pelatihan, sosialisasi, pengajian, dan pertemuan warga/lembaga.",
                'location_detail' => "Kompleks Kantor {$regionName}",
                'capacity' => 200,
                'open_time' => '08:00:00',
                'close_time' => '21:00:00',
                'allow_night_slot' => true,
                'buffer_minutes' => 60,
                'min_lead_days' => 2,
                'max_advance_days' => 60,
                'max_duration_days' => 1,
                'require_letter' => false,
                'amenities' => ['Kursi & Meja', 'Sound System', 'Proyektor / Layar', 'Pendingin Ruangan', 'Area Parkir', 'Toilet'],
                'rules_text' => "1. Menjaga kebersihan, ketertiban, dan keutuhan sarana pendopo.\n2. Tidak ada pungutan liar; peminjaman mengikuti ketentuan resmi kecamatan.\n3. Bersedia dijadwalkan ulang apabila terdapat agenda darurat kedinasan.",
                'status' => Facility::STATUS_AKTIF,
                'sort_order' => 1,
            ]
        );

        Facility::updateOrCreate(
            ['slug' => 'lapangan-kecamatan'],
            [
                'name' => 'Lapangan Kecamatan',
                'category' => Facility::CATEGORY_LAPANGAN_OLAHRAGA,
                'description' => "Lapangan terbuka milik {$regionName} untuk turnamen olahraga, upacara, senam massal, bazar UMKM, dan kegiatan masyarakat skala besar.",
                'location_detail' => "Area Lapangan Utama {$regionName}",
                'capacity' => 1500,
                'open_time' => '06:00:00',
                'close_time' => '22:00:00',
                'allow_night_slot' => true,
                'buffer_minutes' => 60,
                'min_lead_days' => 3,
                'max_advance_days' => 90,
                'max_duration_days' => 7,
                'require_letter' => true,
                'amenities' => ['Lapangan Utama', 'Area Penonton / Tribun', 'Sumber Listrik', 'Area Parkir Luas'],
                'rules_text' => "1. Pemohon dari desa wilayah {$regionName} dibebaskan dari surat izin pinjam; pemohon luar wilayah wajib melampirkan surat permohonan resmi serta menjaga keamanan keramaian.\n2. Membersihkan sampah dan mengembalikan kondisi lapangan pasca kegiatan.\n3. Bersedia dijadwalkan ulang apabila terdapat agenda darurat kedinasan.",
                'status' => Facility::STATUS_AKTIF,
                'sort_order' => 2,
            ]
        );

        // Inisialisasi setting default modul fasilitas (non-destruktif)
        if (Schema::hasTable('module_settings')) {
            $settings = app(ModuleSettingsService::class);
            if (! $settings->has('fasilitas', 'is_active')) {
                $settings->set('fasilitas', 'is_active', true, 'boolean', 'Aktifkan modul Peminjaman Fasilitas publik');
            }
            if (! $settings->has('fasilitas', 'strict_block_pending')) {
                $settings->set('fasilitas', 'strict_block_pending', false, 'boolean', 'Jika true, pengajuan pending ikut mengunci slot');
            }
            if (! $settings->has('fasilitas', 'cancel_cutoff_hours')) {
                $settings->set('fasilitas', 'cancel_cutoff_hours', 24, 'integer', 'Batas jam pembatalan mandiri sebelum acara');
            }
            if (! $settings->has('fasilitas', 'operator_wa_numbers')) {
                $settings->set('fasilitas', 'operator_wa_numbers', [], 'json', 'Daftar nomor WA operator penerima notifikasi fasilitas');
            }
        }
    }
}

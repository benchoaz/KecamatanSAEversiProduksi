<?php

namespace Database\Seeders;

use App\Models\MasterLayanan;
use App\Models\ServiceNode;
use App\Models\ServiceRequirement;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class ServiceNodeSeeder extends Seeder
{
    /**
     * Synchronize Decision Tree Nodes & File Requirements (max 2MB)
     * with official GODiGi Disdukcapil Kabupaten Probolinggo standards.
     */
    public function run(): void
    {
        Schema::disableForeignKeyConstraints();
        ServiceRequirement::truncate();
        ServiceNode::truncate();
        Schema::enableForeignKeyConstraints();

        // 1. KTP Elektronik (GODiGi /menu_ktp -> /daftar_ktp)
        $ktp = MasterLayanan::where('slug', 'ktp')->first();
        if ($ktp) {
            $ktpBaru = ServiceNode::create([
                'master_layanan_id' => $ktp->id,
                'name' => 'KTP-el Baru (Pemula)',
                'ikon' => 'fa-user-plus',
                'is_leaf' => true,
                'show_identity_form' => true,
                'requirement_text' => 'Sesuai SOP GODiGi Disdukcapil Kab. Probolinggo: siapkan Bukti Perekaman / Surat Keterangan dan Kartu Keluarga (KK) Asli (tanpa Surat Pengantar RT/RW). Ukuran file maks. 2MB. Pengiriman KTP-el via kurir ke alamat KTP (COD).',
                'urutan' => 1,
                'is_active' => true,
            ]);
            $this->addFileReqs($ktpBaru->id, [
                ['Foto Bukti Perekaman / Surat Keterangan', true],
                ['Foto Kartu Keluarga (KK) Asli', true],
            ]);

            $ktpHilang = ServiceNode::create([
                'master_layanan_id' => $ktp->id,
                'name' => 'KTP-el Hilang',
                'ikon' => 'fa-search-minus',
                'is_leaf' => true,
                'show_identity_form' => true,
                'requirement_text' => 'Sesuai SOP GODiGi Disdukcapil Kab. Probolinggo: wajib melampirkan Foto Surat Kehilangan dari Kepolisian dan Foto Kartu Keluarga (KK) Asli. Ukuran file maks. 2MB. Pengiriman KTP-el via kurir ke alamat KTP (COD).',
                'urutan' => 2,
                'is_active' => true,
            ]);
            $this->addFileReqs($ktpHilang->id, [
                ['Foto Surat Kehilangan dari Kepolisian', true],
                ['Foto Kartu Keluarga (KK) Asli', true],
            ]);

            $ktpRusak = ServiceNode::create([
                'master_layanan_id' => $ktp->id,
                'name' => 'KTP-el Rusak / Perubahan Data',
                'ikon' => 'fa-edit',
                'is_leaf' => true,
                'show_identity_form' => true,
                'requirement_text' => 'Lampirkan Foto KTP Lama / KTP Rusak dan Foto Kartu Keluarga (KK) Asli terbaru (maks. 2MB). Catatan GODiGi: pengajuan cetak online GODiGi saat ini khusus KTP-el Baru & Hilang; untuk KTP Rusak/Perubahan Data dapat difasilitasi melalui loket pelayanan dengan membawa fisik KTP lama.',
                'urutan' => 3,
                'is_active' => true,
            ]);
            $this->addFileReqs($ktpRusak->id, [
                ['Foto KTP Lama / KTP yang Rusak', true],
                ['Foto Kartu Keluarga (KK) Asli', true],
            ]);
        }

        // 2. Kartu Keluarga / KK (GODiGi /menu_kk)
        $kk = MasterLayanan::where('slug', 'kk')->first();
        if ($kk) {
            $kkAnak = ServiceNode::create([
                'master_layanan_id' => $kk->id,
                'name' => 'Menambahkan Anak Kelahiran Baru',
                'ikon' => 'fa-baby',
                'is_leaf' => true,
                'show_identity_form' => true,
                'requirement_text' => 'Sesuai SOP GODiGi Disdukcapil (/daftar_kk_baru): Surat Keterangan Lahir dari RS/Desa, Buku Nikah Orang Tua Asli, Kartu Keluarga Asli, serta KTP Ibu & Ayah Asli (maks. 2MB). Tanpa Surat Pengantar RT/RW dan tanpa Foto 3x4.',
                'urutan' => 1,
                'is_active' => true,
            ]);
            $this->addFileReqs($kkAnak->id, [
                ['Foto Surat Keterangan Lahir dari RS / Desa', true],
                ['Foto Buku Nikah Orang Tua Asli', true],
                ['Foto Kartu Keluarga (KK) Asli', true],
                ['Foto KTP Ibu Asli', true],
                ['Foto KTP Ayah Asli', true],
            ]);

            $kkHilang = ServiceNode::create([
                'master_layanan_id' => $kk->id,
                'name' => 'KK Hilang / Rusak / Cetak Ulang',
                'ikon' => 'fa-print',
                'is_leaf' => true,
                'show_identity_form' => true,
                'requirement_text' => 'Sesuai SOP GODiGi Disdukcapil (/daftar_kk_hilang): Surat Kehilangan dari Kepolisian (jika hilang) atau Foto KK Rusak, serta Foto KTP Kepala Keluarga & Buku Nikah dalam 1 file (maks. 2MB). KK lama otomatis digantikan KK ber-TTE baru.',
                'urutan' => 2,
                'is_active' => true,
            ]);
            $this->addFileReqs($kkHilang->id, [
                ['Foto Surat Kehilangan Kepolisian / KK Rusak', true],
                ['Foto KTP Kepala Keluarga & Buku Nikah (1 File)', true],
            ]);

            $kkUbah = ServiceNode::create([
                'master_layanan_id' => $kk->id,
                'name' => 'Perubahan Elemen Data KK (Pendidikan, Pekerjaan, Status Kawin, Agama, Gol. Darah)',
                'ikon' => 'fa-user-edit',
                'is_leaf' => true,
                'show_identity_form' => true,
                'requirement_text' => 'Sesuai SOP GODiGi Disdukcapil (/daftar_kk_ubah): Kartu Keluarga Asli, Surat Pernyataan Perubahan Data (Formulir F-1.05: https://godigital-disdukcapil.probolinggokab.go.id/doc/FormulirF105.pdf), dan dokumen pendukung sesuai perubahan (Ijazah Terakhir / Buku Nikah / Akta Cerai / SK Pekerjaan / Hasil Cek Darah / SK Lembaga Agama). Maks. 2MB.',
                'urutan' => 3,
                'is_active' => true,
            ]);
            $this->addFileReqs($kkUbah->id, [
                ['Foto Kartu Keluarga (KK) Asli', true],
                ['Foto Surat Pernyataan Perubahan Data (Formulir F-1.05)', true],
                ['Foto Dokumen Pendukung (Ijazah / Buku Nikah / Akta Cerai / SK Pekerjaan / Cek Darah)', true],
            ]);

            $kkNikah = ServiceNode::create([
                'master_layanan_id' => $kk->id,
                'name' => 'Pecah KK / KK Baru (Pernikahan Baru)',
                'ikon' => 'fa-ring',
                'is_leaf' => true,
                'show_identity_form' => true,
                'requirement_text' => 'Bagi pasangan menikah yang membuat KK mandiri: Kartu Keluarga Asli dari kedua pihak, Buku Nikah Asli, dan KTP-el Suami & Istri Asli (maks. 2MB).',
                'urutan' => 4,
                'is_active' => true,
            ]);
            $this->addFileReqs($kkNikah->id, [
                ['Foto Kartu Keluarga (KK) Asli Kedua Pihak', true],
                ['Foto Buku Nikah Asli', true],
                ['Foto KTP-el Suami & Istri Asli', true],
            ]);
        }
    }

    private function addFileReqs(int $nodeId, array $items): void
    {
        foreach ($items as $idx => [$label, $required]) {
            ServiceRequirement::create([
                'node_id' => $nodeId,
                'type' => ServiceRequirement::TYPE_FILE,
                'label' => $label,
                'description' => 'Format foto/scan jelas (JPG/PNG/PDF), ukuran maksimal 2MB sesuai ketentuan Disdukcapil.',
                'is_required' => $required,
                'accepted_types' => 'jpg,jpeg,png,pdf',
                'max_size_mb' => 2,
                'urutan' => $idx + 1,
            ]);
        }
    }
}

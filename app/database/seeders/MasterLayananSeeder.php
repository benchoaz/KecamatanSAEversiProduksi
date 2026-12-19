<?php

namespace Database\Seeders;

use App\Models\MasterLayanan;
use Illuminate\Database\Seeder;

class MasterLayananSeeder extends Seeder
{
    /**
     * Synchronize Master Layanan with official Disdukcapil Kab. Probolinggo (GODiGi)
     * https://godigital-disdukcapil.probolinggokab.go.id/ + Kecamatan services.
     */
    public function run(): void
    {
        $services = [
            [
                'slug' => 'ktp',
                'nama_layanan' => 'KTP Elektronik (KTP-el)',
                'deskripsi_syarat' => 'KK Asli, serta Bukti Perekaman / Surat Keterangan (Baru), Surat Kehilangan Kepolisian (Hilang), atau KTP Lama/Rusak (Tanpa Surat Pengantar RT/RW, maks. 2MB)',
                'attachment_requirements' => null,
                'estimasi_waktu' => '3 Hari Kerja',
                'ikon' => 'fa-id-card',
                'warna_bg' => 'bg-blue-50',
                'warna_text' => 'text-blue-600',
                'is_active' => true,
                'is_popular' => true,
                'has_nodes' => true,
                'urutan' => 1,
            ],
            [
                'slug' => 'kk',
                'nama_layanan' => 'Kartu Keluarga (KK)',
                'deskripsi_syarat' => 'KK Asli, KTP-el Asli, Buku Nikah / Akta Cerai, Surat Keterangan Lahir RS/Desa (Tambah Anak), Surat Kehilangan Kepolisian (Hilang), atau Form F-1.05 & Bukti Pendukung (Perubahan Data) — Tanpa Pengantar RT/RW & Foto 3x4',
                'attachment_requirements' => null,
                'estimasi_waktu' => '3 Hari Kerja',
                'ikon' => 'fa-users',
                'warna_bg' => 'bg-emerald-50',
                'warna_text' => 'text-emerald-600',
                'is_active' => true,
                'is_popular' => true,
                'has_nodes' => true,
                'urutan' => 2,
            ],
            [
                'slug' => 'kia',
                'nama_layanan' => 'Kartu Identitas Anak (KIA)',
                'deskripsi_syarat' => 'Akta Kelahiran Asli (atau KIA Lama/Rusak), Kartu Keluarga Asli, KTP Kedua Orang Tua Asli, dan Swafoto/Foto Anak (khusus anak usia 5 tahun ke atas) — maks. 2MB',
                'attachment_requirements' => [
                    'Foto Akta Kelahiran / KIA Lama / KIA Rusak (Asli)',
                    'Foto Kartu Keluarga (KK) Asli',
                    'Foto KTP Kedua Orang Tua Asli',
                    'Swafoto / Foto Anak (Khusus anak usia 5 tahun ke atas)',
                ],
                'estimasi_waktu' => '3 Hari Kerja',
                'ikon' => 'fa-child',
                'warna_bg' => 'bg-cyan-50',
                'warna_text' => 'text-cyan-600',
                'is_active' => true,
                'is_popular' => true,
                'has_nodes' => false,
                'urutan' => 3,
            ],
            [
                'slug' => 'akta',
                'nama_layanan' => 'Akta Kelahiran',
                'deskripsi_syarat' => 'Surat Keterangan Lahir dari RS/Dokter/Bidan/Desa, Buku Nikah Orang Tua Asli (Depan & Belakang), Kartu Keluarga Asli, KTP Ibu & Ayah Asli, serta Formulir Pendaftaran Akta Kelahiran yang ditandatangani (maks. 2MB)',
                'attachment_requirements' => [
                    'Foto Surat Keterangan Lahir dari RS / Dokter / Bidan / Desa',
                    'Foto Buku Nikah Orang Tua Asli (Bagian Depan)',
                    'Foto Buku Nikah Orang Tua Asli (Bagian Belakang)',
                    'Foto Kartu Keluarga (KK) Asli',
                    'Foto KTP Ibu Asli',
                    'Foto KTP Ayah Asli',
                    'Foto Formulir Pendaftaran Akta Kelahiran (Sudah Ditandatangani)',
                ],
                'estimasi_waktu' => '3 Hari Kerja',
                'ikon' => 'fa-baby',
                'warna_bg' => 'bg-violet-50',
                'warna_text' => 'text-violet-600',
                'is_active' => true,
                'is_popular' => true,
                'has_nodes' => false,
                'urutan' => 4,
            ],
            [
                'slug' => 'akta-kematian',
                'nama_layanan' => 'Akta Kematian',
                'deskripsi_syarat' => 'Surat Kematian dari Desa/RS, Kartu Keluarga (milik Jenazah) Asli, KTP Jenazah Asli (bila ada), KTP Pelapor Asli, dan Formulir Pendaftaran Akta Kematian yang sudah diisi (maks. 2MB)',
                'attachment_requirements' => [
                    'Foto Surat Kematian dari Desa / RS',
                    'Foto Kartu Keluarga (KK) Jenazah Asli',
                    'Foto KTP Jenazah Asli (Bila ada)',
                    'Foto KTP Pelapor Asli',
                    'Foto Formulir Pendaftaran Akta Kematian (Sudah Diisi)',
                ],
                'estimasi_waktu' => '3 Hari Kerja',
                'ikon' => 'fa-file-medical',
                'warna_bg' => 'bg-slate-100',
                'warna_text' => 'text-slate-700',
                'is_active' => true,
                'is_popular' => false,
                'has_nodes' => false,
                'urutan' => 5,
            ],
            [
                'slug' => 'pindah',
                'nama_layanan' => 'Surat Pindah Keluar (SKPWNI)',
                'deskripsi_syarat' => 'KTP Asli, Kartu Keluarga Asli, Formulir Pendaftaran Surat Pindah, serta SPTJM / Surat Kuasa Pengasuhan Anak / Pernyataan Tidak Keberatan Numpang KK (bila di bawah 17 tahun atau numpang KK) — maks. 2MB',
                'attachment_requirements' => [
                    'Foto KTP Asli (Jadikan 1 foto bila lebih dari satu)',
                    'Foto Kartu Keluarga (KK) Asli',
                    'Foto Formulir Pendaftaran Surat Pindah',
                    'Foto SPTJM / Pernyataan Numpang KK (Bila di bawah 17 Tahun atau Numpang KK)',
                ],
                'estimasi_waktu' => '3 Hari Kerja',
                'ikon' => 'fa-truck-moving',
                'warna_bg' => 'bg-amber-50',
                'warna_text' => 'text-amber-600',
                'is_active' => true,
                'is_popular' => false,
                'has_nodes' => false,
                'urutan' => 6,
            ],
            [
                'slug' => 'kedatangan',
                'nama_layanan' => 'Surat Kedatangan (SKDWNI)',
                'deskripsi_syarat' => 'KTP Asli, Surat Pindah (SKPWNI) dari Daerah Asal, dan Kartu Keluarga Asli (wajib bila Numpang KK) — maks. 2MB',
                'attachment_requirements' => [
                    'Foto KTP Asli (Jadikan 1 file bila lebih dari satu)',
                    'Foto Surat Pindah (SKPWNI) dari Daerah Asal',
                    'Foto Kartu Keluarga (KK) Asli (Bila Numpang KK)',
                ],
                'estimasi_waktu' => '3 Hari Kerja',
                'ikon' => 'fa-house-user',
                'warna_bg' => 'bg-sky-50',
                'warna_text' => 'text-sky-600',
                'is_active' => true,
                'is_popular' => false,
                'has_nodes' => false,
                'urutan' => 7,
            ],
            [
                'slug' => 'sktm',
                'nama_layanan' => 'SKTM (Rekomendasi Kecamatan)',
                'deskripsi_syarat' => 'Fotokopi KK, Fotokopi KTP, Surat Pengantar SKTM dari Kepala Desa setempat, Bukti Penghasilan / Keterangan Tidak Mampu',
                'attachment_requirements' => [
                    'Foto / Scan Surat Pengantar SKTM dari Desa',
                    'Foto / Scan Kartu Keluarga (KK)',
                    'Foto / Scan KTP Pemohon',
                ],
                'estimasi_waktu' => '1 Hari Kerja',
                'ikon' => 'fa-hand-holding-heart',
                'warna_bg' => 'bg-yellow-50',
                'warna_text' => 'text-yellow-600',
                'is_active' => true,
                'is_popular' => true,
                'has_nodes' => false,
                'urutan' => 8,
            ],
            [
                'slug' => 'domisili',
                'nama_layanan' => 'Surat Keterangan Domisili',
                'deskripsi_syarat' => 'Fotokopi KTP, Fotokopi KK, Surat Keterangan Domisili dari Pemerintah Desa setempat',
                'attachment_requirements' => [
                    'Foto / Scan Surat Keterangan Domisili dari Desa',
                    'Foto / Scan KTP Pemohon',
                    'Foto / Scan Kartu Keluarga (KK)',
                ],
                'estimasi_waktu' => '1 Hari Kerja',
                'ikon' => 'fa-home',
                'warna_bg' => 'bg-indigo-50',
                'warna_text' => 'text-indigo-600',
                'is_active' => true,
                'is_popular' => false,
                'has_nodes' => false,
                'urutan' => 9,
            ],
            [
                'slug' => 'nikah',
                'nama_layanan' => 'Rekomendasi / Dispensasi Nikah',
                'deskripsi_syarat' => 'Fotokopi KK, Fotokopi KTP Calon Pengantin, Surat Pengantar Nikah dari Desa (Model N1-N4), Pas Foto Latar Biru',
                'attachment_requirements' => [
                    'Foto / Scan Berkas Pengantar Nikah Desa (N1-N4)',
                    'Foto / Scan KTP & KK Calon Pengantin',
                    'Pas Foto Calon Pengantin',
                ],
                'estimasi_waktu' => '1 Hari Kerja',
                'ikon' => 'fa-heart',
                'warna_bg' => 'bg-rose-50',
                'warna_text' => 'text-rose-600',
                'is_active' => true,
                'is_popular' => true,
                'has_nodes' => false,
                'urutan' => 10,
            ],
            [
                'slug' => 'bpjs',
                'nama_layanan' => 'BPJS Kesehatan',
                'deskripsi_syarat' => 'Fotokopi KK, Fotokopi KTP, Surat Rekomendasi Dinas Sosial (untuk Penerima Bantuan), atau Surat Permohonan Kepala Desa & SK Perangkat/Kader/BPD/RT/RW',
                'attachment_requirements' => [
                    'Scan / Foto SK Kader / SK BPD / SK Perangkat Desa / SK RT-RW (atau Rekom Dinsos)',
                    'Scan / Foto KTP & KK Asli',
                    'Scan / Foto Surat Permohonan dari Kepala Desa (Stempel Berwarna)',
                ],
                'estimasi_waktu' => '7 Hari Kerja',
                'ikon' => 'fa-notes-medical',
                'warna_bg' => 'bg-teal-50',
                'warna_text' => 'text-teal-600',
                'is_active' => true,
                'is_popular' => false,
                'has_nodes' => false,
                'urutan' => 11,
            ],
        ];

        foreach ($services as $service) {
            MasterLayanan::updateOrCreate(
                ['slug' => $service['slug']],
                $service
            );
        }
    }
}

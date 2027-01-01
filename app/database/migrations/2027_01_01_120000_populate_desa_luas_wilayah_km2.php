<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('desa') || ! Schema::hasColumn('desa', 'luas_wilayah')) {
            return;
        }

        // Data luas wilayah (km²) dari guntur501/batas-daerah-kabupaten-probolinggo
        // Folder: Kecamatan_Desa/KECAMATAN_BESUK (total: 36.80 km²).
        // Desa Sindet Lami (35.13.13.2004) terdiri dari 2 poligon exclave: 1.02 + 1.86 = 2.88 km².
        $areasKm2 = [
            '35.13.13.2001' => 1.47, // Bago
            '35.13.13.2002' => 1.70, // Kecik
            '35.13.13.2003' => 1.31, // Alas Nyiur
            '35.13.13.2004' => 2.88, // Sindet Lami
            '35.13.13.2005' => 2.56, // Jambangan
            '35.13.13.2006' => 4.01, // Klampokan
            '35.13.13.2007' => 4.87, // Matekan
            '35.13.13.2008' => 3.36, // Krampilan
            '35.13.13.2009' => 1.58, // Besuk Agung
            '35.13.13.2010' => 1.65, // Besuk Kidul
            '35.13.13.2011' => 0.85, // Sumur Dalam
            '35.13.13.2012' => 1.13, // Sindet Anyar
            '35.13.13.2013' => 1.45, // Randu Jalak
            '35.13.13.2014' => 2.19, // Alas Tengah
            '35.13.13.2015' => 2.12, // Alas Kandang
            '35.13.13.2016' => 1.38, // Alas Sumur Lor
            '35.13.13.2017' => 2.29, // Sumberan
        ];

        foreach ($areasKm2 as $kodeDesa => $luasKm2) {
            DB::table('desa')
                ->where('kode_desa', $kodeDesa)
                ->update(['luas_wilayah' => $luasKm2]);
        }

        try {
            Cache::forget('landing_statistik_desas');
        } catch (Throwable) {
            // Abaikan error cache saat migrasi berjalan sebelum cache siap.
        }
    }

    public function down(): void
    {
        // Sengaja dikosongkan agar rollback tidak menghapus nilai luas wilayah yang telah disunting admin.
    }
};

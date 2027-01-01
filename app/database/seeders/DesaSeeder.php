<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DesaSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $desa = [
            ['kode_desa' => '35.13.13.2001', 'nama_desa' => 'Bago', 'is_active' => true, 'website' => 'https://bago.tatadesa.com/'],
            ['kode_desa' => '35.13.13.2002', 'nama_desa' => 'Kecik', 'is_active' => true, 'website' => 'https://kecik.tatadesa.com/'],
            ['kode_desa' => '35.13.13.2003', 'nama_desa' => 'Alas Nyiur', 'is_active' => true, 'website' => 'https://alasnyiur.tatadesa.com/'],
            ['kode_desa' => '35.13.13.2004', 'nama_desa' => 'Sindet Lami', 'is_active' => true, 'website' => 'https://sindetlami.tatadesa.com/'],
            ['kode_desa' => '35.13.13.2005', 'nama_desa' => 'Jambangan', 'is_active' => true, 'website' => 'https://jambangan.tatadesa.com/'],
            ['kode_desa' => '35.13.13.2006', 'nama_desa' => 'Klampokan', 'is_active' => true, 'website' => 'https://klampokan.tatadesa.com/'],
            ['kode_desa' => '35.13.13.2007', 'nama_desa' => 'Matekan', 'is_active' => true, 'website' => 'https://matekan.tatadesa.com/'],
            ['kode_desa' => '35.13.13.2008', 'nama_desa' => 'Krampilan', 'is_active' => true, 'website' => 'https://krampilan.tatadesa.com/'],
            ['kode_desa' => '35.13.13.2009', 'nama_desa' => 'Besuk Agung', 'is_active' => true, 'website' => 'https://besukagung.tatadesa.com/'],
            ['kode_desa' => '35.13.13.2010', 'nama_desa' => 'Besuk Kidul', 'is_active' => true, 'website' => 'https://besukkidul.tatadesa.com/'],
            ['kode_desa' => '35.13.13.2011', 'nama_desa' => 'Sumur Dalam', 'is_active' => true, 'website' => 'https://sumurdalam.tatadesa.com/'],
            ['kode_desa' => '35.13.13.2012', 'nama_desa' => 'Sindet Anyar', 'is_active' => true, 'website' => 'https://sindetanyar.tatadesa.com/'],
            ['kode_desa' => '35.13.13.2013', 'nama_desa' => 'Randu Jalak', 'is_active' => true, 'website' => 'https://randujalak.tatadesa.com/'],
            ['kode_desa' => '35.13.13.2014', 'nama_desa' => 'Alas Tengah', 'is_active' => true, 'website' => 'https://alastengah.tatadesa.com/'],
            ['kode_desa' => '35.13.13.2015', 'nama_desa' => 'Alas Kandang', 'is_active' => true, 'website' => 'https://alaskandang.tatadesa.com/'],
            ['kode_desa' => '35.13.13.2016', 'nama_desa' => 'Alas Sumur Lor', 'is_active' => true, 'website' => 'https://alassumurlor.tatadesa.com/'],
            ['kode_desa' => '35.13.13.2017', 'nama_desa' => 'Sumberan', 'is_active' => true, 'website' => 'https://sumberan.tatadesa.com/'],
        ];

        foreach ($desa as $d) {
            DB::table('desa')->updateOrInsert(
                ['kode_desa' => $d['kode_desa']],
                $d
            );
        }
    }
}

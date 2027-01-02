<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            VillageSeeder::class,
            RoleSeeder::class,
            NavigationSeeder::class,
            AppProfileSeeder::class,
            AdminUserSeeder::class,
            // MenuSeeder::class,
            // AspekSeeder::class,
            // IndikatorSeeder::class,
            BeritaSeeder::class,
            // WorkDirectorySeeder::class, // Dinonaktifkan agar data dummy jasa tidak masuk lagi
            MasterLayananSeeder::class,
            ServiceNodeSeeder::class,
            PelayananFaqSeeder::class,
            // UmkmLocalSeeder::class, // Dinonaktifkan agar data dummy UMKM tidak masuk lagi
            // UmkmRakyatSeeder::class, // Dinonaktifkan agar data dummy UMKM tidak masuk lagi
            LokerSeeder::class,
            PublicServiceSeeder::class,
            WhatsAppSettingsSeeder::class,
            WahaN8nSeeder::class,
            HubDistrictSeeder::class,
            SocialAudioVoiceSeeder::class,
        ]);
    }
}

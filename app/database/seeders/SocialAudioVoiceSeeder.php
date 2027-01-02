<?php

namespace Database\Seeders;

use App\Models\SocialVoiceProfile;
use Illuminate\Database\Seeder;

class SocialAudioVoiceSeeder extends Seeder
{
    public function run(): void
    {
        $profiles = [
            [
                'slug' => 'host-liputan-lugas',
                'name' => 'Host Liputan Lugas',
                'provider' => 'gemini_tts',
                'voice_name' => 'Kore',
                'gender_hint' => 'wanita',
                'domain_scope' => 'all',
                'style_instruction' => 'Bacakan dengan gaya pembawa berita daerah yang lugas, ramah, artikulasi jelas, dan tempo sedang dalam Bahasa Indonesia alami:',
                'speaking_rate' => 1.00,
                'is_default_berita' => true,
                'is_default_umkm' => false,
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'slug' => 'narator-resmi-pemerintahan',
                'name' => 'Narator Resmi Pemerintahan',
                'provider' => 'gemini_tts',
                'voice_name' => 'Charon',
                'gender_hint' => 'pria',
                'domain_scope' => 'berita',
                'style_instruction' => 'Bacakan dengan nada tenang, profesional, tegas, dan berwibawa sesuai liputan resmi pemerintahan daerah dalam Bahasa Indonesia alami:',
                'speaking_rate' => 0.96,
                'is_default_berita' => false,
                'is_default_umkm' => false,
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'slug' => 'host-kuliner-ceria',
                'name' => 'Host Kuliner Ceria',
                'provider' => 'gemini_tts',
                'voice_name' => 'Aoede',
                'gender_hint' => 'wanita',
                'domain_scope' => 'umkm',
                'style_instruction' => 'Bacakan dengan nada ceria, hangat, antusias, dan menggugah selera untuk promosi produk UMKM lokal dalam Bahasa Indonesia alami:',
                'speaking_rate' => 1.04,
                'is_default_berita' => false,
                'is_default_umkm' => true,
                'is_active' => true,
                'sort_order' => 3,
            ],
            [
                'slug' => 'host-produk-hangat',
                'name' => 'Host Produk Hangat',
                'provider' => 'gemini_tts',
                'voice_name' => 'Leda',
                'gender_hint' => 'wanita',
                'domain_scope' => 'all',
                'style_instruction' => 'Bacakan dengan nada akrab, sopan, hangat, dan mudah diikuti untuk profil kerajinan, jasa, atau kisah warga dalam Bahasa Indonesia alami:',
                'speaking_rate' => 1.00,
                'is_default_berita' => false,
                'is_default_umkm' => false,
                'is_active' => true,
                'sort_order' => 4,
            ],
        ];

        foreach ($profiles as $data) {
            SocialVoiceProfile::firstOrCreate(
                ['slug' => $data['slug']],
                $data
            );
        }
    }
}

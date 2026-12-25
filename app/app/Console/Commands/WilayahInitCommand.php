<?php

namespace App\Console\Commands;

use App\Models\AppProfile;
use App\Services\ApplicationProfileService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class WilayahInitCommand extends Command
{
    protected $signature = 'wilayah:init
        {--region= : Nama wilayah (contoh: Paiton)}
        {--level=Kecamatan : Tingkat wilayah (default: Kecamatan)}
        {--app-name= : Nama aplikasi (contoh: PaitonSAE)}
        {--tagline= : Tagline wilayah}
        {--address= : Alamat lengkap kantor}
        {--phone= : Nomor telepon kantor}
        {--url= : Public URL portal (contoh: https://kecamatanpaiton.web.id)}
        {--bot-name= : Nama asisten AI (contoh: SAPA PAITON)}
        {--leader= : Nama Camat / Pimpinan wilayah}
        {--bmkg= : Kode ADM4 BMKG}';

    protected $description = 'Inisialisasi / white-label identitas wilayah baru untuk replikasi ke kecamatan lain';

    public function handle(): int
    {
        $profile = AppProfile::first() ?? new AppProfile;

        $region = $this->option('region') ?: $this->ask('Nama Wilayah (tanpa kata Kecamatan, mis. Paiton)', $profile->region_name ?: 'Besuk');
        $level = $this->option('level') ?: ($profile->region_level ?: 'Kecamatan');
        $appName = $this->option('app-name') ?: $this->ask('Nama Aplikasi', $profile->app_name ?: ($region.'SAE'));
        $tagline = $this->option('tagline') ?: $this->ask('Tagline Wilayah', $profile->tagline ?: ($region.' KREATIF'));
        $address = $this->option('address') ?: $this->ask('Alamat Kantor Lengkap', $profile->address ?: "Kantor {$level} {$region}");
        $phone = $this->option('phone') ?: $this->ask('Telepon Kantor', $profile->phone ?: '-');
        $url = $this->option('url') ?: $this->ask('Public URL Portal', $profile->public_url ?: config('app.url'));
        $botName = $this->option('bot-name') ?: $this->ask('Nama Bot AI', $profile->ai_bot_name ?: ('SAPA '.strtoupper($region)));
        $leader = $this->option('leader') ?: $this->ask('Nama Camat / Pimpinan Wilayah', $profile->leader_name ?: '');
        $bmkg = $this->option('bmkg') ?: $this->ask('Kode ADM4 BMKG (opsional)', $profile->bmkg_adm4_code ?: '');

        $profile->fill([
            'app_name' => trim($appName),
            'region_name' => trim($region),
            'region_level' => trim($level),
            'tagline' => trim($tagline),
            'address' => trim($address),
            'phone' => trim($phone),
            'public_url' => rtrim(trim($url), '/'),
            'ai_bot_name' => trim($botName),
            'leader_name' => trim($leader) ?: null,
            'bmkg_adm4_code' => trim($bmkg) ?: null,
            'is_ai_active' => $profile->is_ai_active ?? true,
            'is_web_chat_active' => $profile->is_web_chat_active ?? true,
        ]);
        $profile->save();

        app(ApplicationProfileService::class)->clearCache();
        Cache::forget('whatsapp_ai_knowledge_blocks_v2');

        $this->info("✅ Identitas wilayah berhasil diperbarui untuk {$level} {$region} ({$appName}).");
        $this->line("   Portal : {$profile->public_url}");
        $this->line("   Bot AI : {$profile->ai_bot_name}");
        $this->line("   Alamat : {$profile->address}");

        return self::SUCCESS;
    }
}

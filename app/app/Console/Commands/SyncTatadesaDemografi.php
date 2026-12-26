<?php

namespace App\Console\Commands;

use App\Models\Desa;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SyncTatadesaDemografi extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'desa:sync-demografi {--from-job : Dipanggil dari SyncDesaDemografiJob yang sudah memegang lock}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sync demografi data from Tatadesa APIs for all 17 villages';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $lock = null;
        if (! $this->option('from-job')) {
            $lock = \Illuminate\Support\Facades\Cache::lock('sync_desa_demografi_lock', 300);
            if (! $lock->get()) {
                $this->warn('Sinkronisasi demografi sedang berjalan di proses lain.');

                return self::SUCCESS;
            }
        }

        try {
            $this->runSync();
        } finally {
            optional($lock)->release();
        }

        return self::SUCCESS;
    }

    protected function runSync(): void
    {
        $this->info('Memulai sinkronisasi data demografi dari Tatadesa...');

        $desas = Desa::all();

        foreach ($desas as $desa) {
            // Priority: tatadesa_domain > website
            $domain = $desa->tatadesa_domain;

            if (empty($domain) && $desa->website) {
                // Strip https:// and trailing slashes from website column
                $domain = preg_replace('/^https?:\/\//', '', rtrim($desa->website, '/'));
                // Save back for future use
                $desa->tatadesa_domain = $domain;
                $desa->save();
            }

            if (empty($domain)) {
                $subdomain = Str::slug(str_replace(' ', '', $desa->nama_desa), '');
                $domain = "{$subdomain}.tatadesa.com";

                // Simpan domain
                $desa->tatadesa_domain = $domain;
                $desa->save();
            }

            $this->info("Mengambil data untuk desa {$desa->nama_desa} ({$domain})...");

            try {
                // SSRF guard: validasi format domain & pastikan resolusi DNS bukan IP privat/lokal
                $domain = preg_replace('/^https?:\/\//', '', trim($domain));
                $domain = explode('/', $domain)[0];
                if (! preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $domain)) {
                    $this->line("  <error>✗</error> Domain tidak valid: {$domain}");
                    continue;
                }
                $resolvedIp = gethostbyname($domain);
                if (filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    $this->line("  <error>✗</error> Domain diblokir (IP privat/tidak valid): {$domain}");
                    continue;
                }
                $baseUrl = "https://{$domain}/api/v1/public";

                $responses = \Illuminate\Support\Facades\Http::pool(fn (\Illuminate\Http\Client\Pool $pool) => [
                    $pool->as('demografi')->connectTimeout(4)->timeout(7)->get("{$baseUrl}/penduduk/statistik"),
                    $pool->as('pendidikan')->connectTimeout(4)->timeout(7)->get("{$baseUrl}/penduduk/statistik/pendidikan"),
                    $pool->as('pekerjaan')->connectTimeout(4)->timeout(7)->get("{$baseUrl}/penduduk/statistik/pekerjaan"),
                    $pool->as('agama')->connectTimeout(4)->timeout(7)->get("{$baseUrl}/penduduk/statistik/agama"),
                    $pool->as('kesehatan')->connectTimeout(4)->timeout(7)->get("{$baseUrl}/health/statistik/yearly"),
                    $pool->as('desil')->connectTimeout(4)->timeout(7)->get("{$baseUrl}/desil/statistik"),
                ]);

                $isOk = fn ($key) => isset($responses[$key])
                    && $responses[$key] instanceof \Illuminate\Http\Client\Response
                    && $responses[$key]->successful();

                $updated = [];

                if ($isOk('demografi')) {
                    $demografiData = $responses['demografi']->json('data');
                    if ($demografiData) {
                        $desa->jumlah_penduduk = $demografiData['totalPenduduk'] ?? $desa->jumlah_penduduk;
                        $desa->jumlah_laki_laki = $demografiData['jumlahLakiLaki'] ?? $desa->jumlah_laki_laki;
                        $desa->jumlah_perempuan = $demografiData['jumlahPerempuan'] ?? $desa->jumlah_perempuan;
                        $desa->jumlah_kk = $demografiData['totalKepalaKeluarga'] ?? $desa->jumlah_kk;
                        $updated[] = 'demografi';
                    }
                }

                // Pendidikan (sanitasi label dari API eksternal)
                if ($isOk('pendidikan') && is_array($responses['pendidikan']->json('data.pendidikan'))) {
                    $desa->stat_pendidikan = $this->sanitizeStatList($responses['pendidikan']->json('data.pendidikan'));
                    $updated[] = 'pendidikan';
                }

                // Pekerjaan
                if ($isOk('pekerjaan') && is_array($responses['pekerjaan']->json('data.pekerjaan'))) {
                    $desa->stat_pekerjaan = $this->sanitizeStatList($responses['pekerjaan']->json('data.pekerjaan'));
                    $updated[] = 'pekerjaan';
                }

                // Agama
                if ($isOk('agama') && is_array($responses['agama']->json('data.agama'))) {
                    $desa->stat_agama = $this->sanitizeStatList($responses['agama']->json('data.agama'));
                    $updated[] = 'agama';
                }

                // Kesehatan (simpan ringkasan + persentaseGiziBuruk + tren bulanan)
                if ($isOk('kesehatan') && is_array($responses['kesehatan']->json('data'))) {
                    $hData = $responses['kesehatan']->json('data');
                    $tahunData = (int) ($hData['tahun'] ?? date('Y'));

                    $kesehatanSubset = [
                        'tahun' => $tahunData,
                        'totalTerdaftar' => (int) ($hData['totalTerdaftar'] ?? 0),
                        'totalStunting' => (int) ($hData['totalStunting'] ?? 0),
                        'totalGiziNormal' => (int) ($hData['totalGiziNormal'] ?? 0),
                        'totalGiziBuruk' => (int) ($hData['totalGiziBuruk'] ?? 0),
                        'persentaseStunting' => (float) ($hData['persentaseStunting'] ?? 0),
                        'persentaseGiziNormal' => (float) ($hData['persentaseGiziNormal'] ?? 0),
                        'persentaseGiziBuruk' => (float) ($hData['persentaseGiziBuruk'] ?? 0),
                        'dataPerBulan' => is_array($hData['dataPerBulan'] ?? null) ? $hData['dataPerBulan'] : [],
                    ];
                    $desa->stat_kesehatan = $kesehatanSubset;
                    $updated[] = 'kesehatan';
                }

                // Desil Kesejahteraan
                if ($isOk('desil') && $responses['desil']->json('data')) {
                    $desa->stat_desil = $responses['desil']->json('data');
                    $updated[] = 'desil';
                }

                if (count($updated) > 0) {
                    $desa->save();
                    $this->line('  <info>✓</info> Updated ('.count($updated).'/6): '.implode(', ', $updated));
                } else {
                    $statuses = [];
                    foreach (['demografi', 'pendidikan', 'pekerjaan', 'agama', 'kesehatan', 'desil'] as $k) {
                        $r = $responses[$k] ?? null;
                        $statuses[] = $k.':'.($r instanceof \Illuminate\Http\Client\Response ? $r->status() : 'ERR');
                    }
                    $this->line('  <comment>!</comment> Tidak ada data tersinkron ('.implode(', ', $statuses).')');
                }
            } catch (\Throwable $e) {
                $this->line('  <error>✗</error> Error: '.$e->getMessage());
            }

            // Jeda ringan 300ms untuk menghindari rate limit namun tetap cepat di dalam batas timeout job
            usleep(300000);
        }

        \Illuminate\Support\Facades\Cache::forget('landing_statistik_desas');
        $this->info('Sinkronisasi selesai!');
    }

    /**
     * Sanitasi label kategori dari API eksternal untuk mencegah Stored XSS.
     *
     * @param  array<int, mixed>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function sanitizeStatList(array $items): array
    {
        return array_values(array_map(function ($item) {
            if (! is_array($item)) {
                return [];
            }
            if (isset($item['nama'])) {
                $item['nama'] = trim(strip_tags((string) $item['nama']));
            }

            return $item;
        }, $items));
    }
}

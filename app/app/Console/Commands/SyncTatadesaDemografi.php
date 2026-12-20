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
    protected $signature = 'desa:sync-demografi';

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
                // Ensure domain doesn't have internal protocol or path (basic SSRF guard)
                $domain = preg_replace('/^https?:\/\//', '', trim($domain));
                $domain = explode('/', $domain)[0];
                if (! preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $domain)) {
                    $this->line("  <error>✗</error> Domain tidak valid: {$domain}");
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

                // Pendidikan
                if ($isOk('pendidikan') && $responses['pendidikan']->json('data.pendidikan')) {
                    $desa->stat_pendidikan = $responses['pendidikan']->json('data.pendidikan');
                    $updated[] = 'pendidikan';
                }

                // Pekerjaan
                if ($isOk('pekerjaan') && $responses['pekerjaan']->json('data.pekerjaan')) {
                    $desa->stat_pekerjaan = $responses['pekerjaan']->json('data.pekerjaan');
                    $updated[] = 'pekerjaan';
                }

                // Agama
                if ($isOk('agama') && $responses['agama']->json('data.agama')) {
                    $desa->stat_agama = $responses['agama']->json('data.agama');
                    $updated[] = 'agama';
                }

                // Kesehatan (fallback ke tahun sebelumnya jika tahun berjalan masih 0)
                if ($isOk('kesehatan') && $responses['kesehatan']->json('data')) {
                    $hData = $responses['kesehatan']->json('data');
                    $totalTerdaftar = (int) ($hData['totalTerdaftar'] ?? 0);
                    $tahunData = (int) ($hData['tahun'] ?? date('Y'));

                    if ($totalTerdaftar === 0) {
                        $prevYear = $tahunData - 1;
                        $prevResp = \Illuminate\Support\Facades\Http::timeout(8)
                            ->get("{$baseUrl}/health/statistik/yearly", ['tahun' => $prevYear]);
                        if ($prevResp->successful() && (int) ($prevResp->json('data.totalTerdaftar') ?? 0) > 0) {
                            $hData = $prevResp->json('data');
                            $tahunData = (int) ($hData['tahun'] ?? $prevYear);
                        }
                    }

                    $kesehatanSubset = [
                        'tahun' => $tahunData,
                        'totalTerdaftar' => $hData['totalTerdaftar'] ?? 0,
                        'totalStunting' => $hData['totalStunting'] ?? 0,
                        'totalGiziNormal' => $hData['totalGiziNormal'] ?? 0,
                        'totalGiziBuruk' => $hData['totalGiziBuruk'] ?? 0,
                        'persentaseStunting' => $hData['persentaseStunting'] ?? 0,
                        'persentaseGiziNormal' => $hData['persentaseGiziNormal'] ?? 0,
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

            // Beri jeda 1 detik untuk menghindari rate limit
            sleep(1);
        }

        \Illuminate\Support\Facades\Cache::forget('landing_statistik_desas');
        $this->info('Sinkronisasi selesai!');
    }
}

<?php

namespace App\Services\News\Publishers\Contracts;

use App\Models\Berita;
use App\Models\NewsDistributionTarget;

interface NewsPublisherInterface
{
    /**
     * Publikasikan berita ke target website eksternal.
     *
     * @return array{
     *   success: bool,
     *   status?: string,
     *   remote_post_id?: ?string,
     *   remote_url?: ?string,
     *   response_excerpt?: ?string,
     *   error_message?: ?string
     * }
     */
    public function publish(Berita $berita, NewsDistributionTarget $target, array $options = []): array;

    /**
     * Uji koneksi & kredensial target (dan tarik daftar kategori bila didukung).
     *
     * @return array{
     *   success: bool,
     *   message: string,
     *   categories?: array<int, array{id: string, name: string}>,
     *   meta?: array<string, mixed>
     * }
     */
    public function testConnection(NewsDistributionTarget $target): array;
}

<?php

namespace Tests\Unit;

use App\Services\Media\VideoReleaseGuard;
use App\Services\UmkmVideoRenderService;
use Tests\TestCase;

class VideoReleaseGuardTest extends TestCase
{
    public function test_detects_moov_before_mdat_faststart_correctly(): void
    {
        $guard = new VideoReleaseGuard(new UmkmVideoRenderService);
        $good = tempnam(sys_get_temp_dir(), 'mp4g_');
        $bad = tempnam(sys_get_temp_dir(), 'mp4b_');

        try {
            // MP4 minimal box: ftyp -> moov -> mdat (faststart PASS)
            $ftyp = pack('N', 16).'ftyp'.str_repeat('a', 8);
            $moov = pack('N', 16).'moov'.str_repeat('b', 8);
            $mdat = pack('N', 24).'mdat'.str_repeat('c', 16);

            file_put_contents($good, $ftyp.$moov.$mdat);
            file_put_contents($bad, $ftyp.$mdat.$moov);

            $this->assertTrue($guard->isFaststartMoovBeforeMdat($good));
            $this->assertFalse($guard->isFaststartMoovBeforeMdat($bad));
        } finally {
            @unlink($good);
            @unlink($bad);
        }
    }

    public function test_rejects_undersized_or_non_faststart_file(): void
    {
        $guard = new VideoReleaseGuard(new UmkmVideoRenderService);
        $tiny = tempnam(sys_get_temp_dir(), 'mp4t_');
        file_put_contents($tiny, 'tiny');

        try {
            $res = $guard->verify($tiny, runFullDecode: false);
            $this->assertFalse($res['ok']);
            $this->assertFalse($res['faststart']);
            $this->assertNotEmpty($res['errors']);
        } finally {
            @unlink($tiny);
        }
    }
}

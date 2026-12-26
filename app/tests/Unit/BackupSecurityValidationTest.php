<?php

namespace Tests\Unit;

use App\Models\BackupLog;
use PHPUnit\Framework\TestCase;

class BackupSecurityValidationTest extends TestCase
{
    public function test_accepts_valid_rclone_paths(): void
    {
        $this->assertTrue(BackupLog::isValidRclonePath('gdrive:backup/kecamatan-db/'));
        $this->assertTrue(BackupLog::isValidRclonePath('r2:besuksae_prod/db'));
        $this->assertTrue(BackupLog::isValidRclonePath('gdrive:'));
    }

    public function test_rejects_malicious_or_malformed_rclone_paths(): void
    {
        $this->assertFalse(BackupLog::isValidRclonePath(''));
        $this->assertFalse(BackupLog::isValidRclonePath(null));
        $this->assertFalse(BackupLog::isValidRclonePath('--config=/etc/passwd'));
        $this->assertFalse(BackupLog::isValidRclonePath('-v'));
        $this->assertFalse(BackupLog::isValidRclonePath('gdrive:../secret'));
        $this->assertFalse(BackupLog::isValidRclonePath('gdrive:dir;rm -rf /'));
        $this->assertFalse(BackupLog::isValidRclonePath('gdrive:path with spaces'));
        $this->assertFalse(BackupLog::isValidRclonePath('no-colon-path'));
    }

    public function test_formats_size_human_readably(): void
    {
        $log = new BackupLog;

        $log->size_bytes = 0;
        $this->assertSame('-', $log->formatted_size);

        $log->size_bytes = 512;
        $this->assertSame('512 B', $log->formatted_size);

        $log->size_bytes = 214677;
        $this->assertSame('209.6 KB', $log->formatted_size);

        $log->size_bytes = 5242880;
        $this->assertSame('5.00 MB', $log->formatted_size);
    }
}

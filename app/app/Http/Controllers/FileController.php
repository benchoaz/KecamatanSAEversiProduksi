<?php

namespace App\Http\Controllers;

use App\Models\Submission;
use Illuminate\Support\Facades\Storage;

class FileController extends Controller
{
    public function show($uuid, $filename)
    {
        // 1. Find Submission
        // DesaScope is automatically applied here!
        $submission = Submission::where('uuid', $uuid)->firstOrFail();

        // 2. Prevent Path Traversal on filename
        $safeFilename = basename((string) $filename);
        if ($safeFilename !== (string) $filename || str_contains($safeFilename, '..')) {
            abort(400, 'Invalid filename.');
        }

        // 3. Verify canonical path stays within submission directory
        $baseDir = realpath(storage_path('app/bukti_dukung/'.$submission->uuid));
        $targetPath = $baseDir ? realpath($baseDir.DIRECTORY_SEPARATOR.$safeFilename) : false;

        if (! $baseDir || ! $targetPath || ! str_starts_with($targetPath, $baseDir.DIRECTORY_SEPARATOR) || ! is_file($targetPath)) {
            abort(404);
        }

        // 4. Return File Securely
        return response()->file($targetPath, ['X-Content-Type-Options' => 'nosniff']);
    }
}

<?php

namespace Aditkuma\LaravelBulkUpload\Support;

use Aditkuma\LaravelBulkUpload\Events\UploadProgressUpdated;
use Aditkuma\LaravelBulkUpload\Models\Upload;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Broadcasting is an enhancement, not a dependency: the whole point of the
 * polling fallback is that the upload pipeline must keep working even if the
 * WebSocket server (Soketi/Pusher) is down or unreachable. Route every
 * UploadProgressUpdated broadcast through here so a broadcast failure is
 * logged and swallowed instead of aborting the job that triggered it.
 */
class SafeBroadcaster
{
    public static function progress(Upload $upload): void
    {
        try {
            broadcast(new UploadProgressUpdated($upload));
        } catch (Throwable $e) {
            Log::warning('Upload progress broadcast failed - continuing without realtime updates.', [
                'upload_uuid' => $upload->uuid,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

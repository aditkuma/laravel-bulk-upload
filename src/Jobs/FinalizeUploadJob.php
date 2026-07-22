<?php

namespace Aditkuma\LaravelBulkUpload\Jobs;

use Aditkuma\LaravelBulkUpload\Models\Upload;
use Aditkuma\LaravelBulkUpload\Support\SafeBroadcaster;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Runs once, after every ProcessUploadChunkJob in the batch has finished
 * (success or failure) - see Bus::batch()->finally() in AnalyzeUploadJob,
 * which calls handle() directly rather than re-queuing this (still
 * ShouldQueue, so it remains dispatchable standalone if ever needed
 * elsewhere - just not on this pipeline's hot path).
 */
class FinalizeUploadJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $uploadId)
    {
    }

    public function handle(): void
    {
        $upload = Upload::findOrFail($this->uploadId);

        if (in_array($upload->status, ['completed', 'completed_with_errors', 'failed'], true)) {
            return;
        }

        $upload->update([
            'status' => $upload->failed_rows > 0 ? 'completed_with_errors' : 'completed',
        ]);

        SafeBroadcaster::progress($upload->fresh());
    }
}

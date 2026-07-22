<?php

namespace Aditkuma\LaravelBulkUpload\Jobs;

use Aditkuma\LaravelBulkUpload\Models\Upload;
use Aditkuma\LaravelBulkUpload\Support\SafeBroadcaster;
use Aditkuma\LaravelBulkUpload\Support\SpreadsheetReader;
use Illuminate\Bus\Batch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * First stage of the pipeline: opens the file just long enough to read the
 * header row and the total row count (both bounded, streaming operations -
 * see SpreadsheetReader::sheetInfo), then fans the data rows out across
 * ProcessUploadChunkJob batches so no single job ever holds the whole file
 * in memory.
 */
class AnalyzeUploadJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public int $uploadId)
    {
    }

    public function handle(): void
    {
        $upload = Upload::findOrFail($this->uploadId);
        $upload->update(['status' => 'analyzing']);
        $this->broadcast($upload);

        try {
            $extension = strtolower(pathinfo($upload->disk_path, PATHINFO_EXTENSION));
            $path = Storage::disk(config('bulk-upload.disk'))->path($upload->disk_path);

            $reader = SpreadsheetReader::createReader($extension);
            $sheetInfo = SpreadsheetReader::sheetInfo($reader, $path);
            $totalRowsInFile = (int) $sheetInfo['totalRows'];

            if ($totalRowsInFile === 0) {
                $upload->update([
                    'status' => 'failed',
                    'failure_reason' => 'The file is empty.',
                ]);
                $this->broadcast($upload);

                return;
            }

            $headers = SpreadsheetReader::readHeaderRow(
                $reader,
                $path,
                $sheetInfo['lastColumnLetter'],
                SpreadsheetReader::isDelimited($extension)
            );
            $totalDataRows = max(0, $totalRowsInFile - 1);

            $upload->update([
                'headers' => $headers,
                'total_rows' => $totalDataRows,
            ]);

            if ($totalDataRows === 0) {
                $upload->update(['status' => 'completed']);
                $this->broadcast($upload);

                return;
            }

            $chunkSize = max(1, (int) config('bulk-upload.chunk_size', 500));
            $columnCount = count($headers);
            $jobs = [];

            for ($start = 2; $start <= $totalRowsInFile; $start += $chunkSize) {
                $end = min($start + $chunkSize - 1, $totalRowsInFile);
                $jobs[] = new ProcessUploadChunkJob($upload->id, $start, $end, $columnCount);
            }

            $upload->update(['status' => 'processing']);
            $this->broadcast($upload);

            $uploadId = $upload->id;

            Bus::batch($jobs)
                ->name("upload-{$upload->uuid}")
                ->finally(function (Batch $batch) use ($uploadId) {
                    // Run inline instead of dispatching another queued job:
                    // this callback already executes synchronously the moment
                    // the last chunk finishes, so finalizing here (rather than
                    // waiting for a worker to later pick up a new job off the
                    // queue) removes an avoidable delay before the frontend
                    // sees the terminal status.
                    (new FinalizeUploadJob($uploadId))->handle();
                })
                ->dispatch();
        } catch (Throwable $e) {
            $upload->update([
                'status' => 'failed',
                'failure_reason' => $e->getMessage(),
            ]);
            $this->broadcast($upload);

            throw $e;
        }
    }

    protected function broadcast(Upload $upload): void
    {
        SafeBroadcaster::progress($upload->fresh());
    }
}

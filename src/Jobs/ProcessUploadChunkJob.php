<?php

namespace Aditkuma\LaravelBulkUpload\Jobs;

use Aditkuma\LaravelBulkUpload\Contracts\RowProcessor;
use Aditkuma\LaravelBulkUpload\Exceptions\RowProcessingException;
use Aditkuma\LaravelBulkUpload\Models\Upload;
use Aditkuma\LaravelBulkUpload\Models\UploadRowError;
use Aditkuma\LaravelBulkUpload\Support\RowRangeReadFilter;
use Aditkuma\LaravelBulkUpload\Support\SafeBroadcaster;
use Aditkuma\LaravelBulkUpload\Support\SpreadsheetReader;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Throwable;

/**
 * Reads and validates exactly its assigned row window [startRow, endRow] via a
 * RowRangeReadFilter (bounded memory regardless of file size), runs each row
 * through the bound RowProcessor, and atomically folds the outcome into the
 * parent Upload's counters so concurrent chunk workers never race each other.
 */
class ProcessUploadChunkJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [5, 15, 30];

    public int $timeout = 600;

    public function __construct(
        public int $uploadId,
        public int $startRow,
        public int $endRow,
        public int $columnCount,
    ) {
    }

    public function handle(RowProcessor $rowProcessor): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $rowsInChunk = $this->endRow - $this->startRow + 1;

        // Only claim on the first attempt - retries must not double-count.
        if ($this->attempts() === 1) {
            Upload::whereKey($this->uploadId)->update([
                'rows_in_progress' => DB::raw("rows_in_progress + {$rowsInChunk}"),
            ]);
            $this->broadcastProgress();
        }

        $upload = Upload::findOrFail($this->uploadId);
        $headers = $upload->headers ?? [];
        $extension = strtolower(pathinfo($upload->disk_path, PATHINFO_EXTENSION));
        $isDelimited = SpreadsheetReader::isDelimited($extension);

        $path = Storage::disk(config('bulk-upload.disk'))->path($upload->disk_path);
        $reader = SpreadsheetReader::createReader($extension);
        $reader->setReadFilter(new RowRangeReadFilter($this->startRow, $this->endRow));
        $spreadsheet = $reader->load($path);
        $sheet = $spreadsheet->getActiveSheet();

        $lastColumnIndex = max($this->columnCount, 1);

        $processedCount = 0;
        $failedCount = 0;
        $errors = [];
        $now = now();

        for ($rowNumber = $this->startRow; $rowNumber <= $this->endRow; $rowNumber++) {
            [$rowValues, $existingCount, $hasExtraColumns] = $this->readRow($sheet, $rowNumber, $lastColumnIndex);

            try {
                // Ragged-row check only makes sense for comma/tab-delimited
                // text: a sparsely-filled Excel row is completely normal and
                // must not be flagged as an error.
                if ($isDelimited && ($existingCount !== $lastColumnIndex || $hasExtraColumns)) {
                    throw new RowProcessingException(sprintf(
                        'Row %d has %s column(s), expected %d to match the header row.',
                        $rowNumber,
                        $hasExtraColumns ? "more than {$lastColumnIndex}" : $existingCount,
                        $lastColumnIndex
                    ));
                }

                $rowProcessor->process($headers, $rowValues, $rowNumber);
                $processedCount++;
            } catch (RowProcessingException $e) {
                $failedCount++;
                $errors[] = [
                    'upload_id' => $this->uploadId,
                    'row_number' => $rowNumber,
                    'row_data' => json_encode($rowValues),
                    'error_message' => $e->getMessage(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        DB::transaction(function () use ($processedCount, $failedCount, $rowsInChunk, $errors) {
            Upload::whereKey($this->uploadId)->update([
                'processed_rows' => DB::raw("processed_rows + {$processedCount}"),
                'failed_rows' => DB::raw("failed_rows + {$failedCount}"),
                'rows_in_progress' => DB::raw("rows_in_progress - {$rowsInChunk}"),
            ]);

            if (!empty($errors)) {
                UploadRowError::insert($errors);
            }
        });

        $this->broadcastProgress();
    }

    /**
     * @return array{0: array<int, mixed>, 1: int, 2: bool} [row values aligned to headers, count of cells that actually existed within the header width, whether the row has any cell beyond the header width]
     */
    protected function readRow($sheet, int $rowNumber, int $lastColumnIndex): array
    {
        $rowValues = [];
        $existingCount = 0;

        for ($colIndex = 1; $colIndex <= $lastColumnIndex; $colIndex++) {
            $coordinate = Coordinate::stringFromColumnIndex($colIndex) . $rowNumber;

            if ($sheet->cellExists($coordinate)) {
                $existingCount++;
                $rowValues[] = $sheet->getCell($coordinate)->getFormattedValue();
            } else {
                $rowValues[] = null;
            }
        }

        $extraColumnCoordinate = Coordinate::stringFromColumnIndex($lastColumnIndex + 1) . $rowNumber;
        $hasExtraColumns = $sheet->cellExists($extraColumnCoordinate);

        return [$rowValues, $existingCount, $hasExtraColumns];
    }

    /**
     * All retries exhausted: the whole chunk is unreadable (corrupt bytes,
     * permissions, etc). Record every row in the window as failed instead of
     * leaving them stuck in "in progress" forever.
     */
    public function failed(Throwable $exception): void
    {
        $rowsInChunk = $this->endRow - $this->startRow + 1;
        $now = now();

        $errors = [];
        for ($rowNumber = $this->startRow; $rowNumber <= $this->endRow; $rowNumber++) {
            $errors[] = [
                'upload_id' => $this->uploadId,
                'row_number' => $rowNumber,
                'row_data' => null,
                'error_message' => 'Chunk processing failed: ' . $exception->getMessage(),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($rowsInChunk, $errors) {
            Upload::whereKey($this->uploadId)->update([
                'failed_rows' => DB::raw("failed_rows + {$rowsInChunk}"),
                'rows_in_progress' => DB::raw("rows_in_progress - {$rowsInChunk}"),
            ]);
            UploadRowError::insert($errors);
        });

        $this->broadcastProgress();
    }

    protected function broadcastProgress(): void
    {
        SafeBroadcaster::progress(Upload::findOrFail($this->uploadId));
    }
}

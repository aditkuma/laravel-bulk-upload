<?php

namespace Aditkuma\LaravelBulkUpload\Support;

use Aditkuma\LaravelBulkUpload\Contracts\RowProcessor;
use Aditkuma\LaravelBulkUpload\Exceptions\RowProcessingException;

/**
 * Default RowProcessor: understands nothing about the data's meaning, only its
 * shape. A row fails only if it's entirely blank - the one thing that's
 * unambiguously wrong "for any CSV/Excel file" regardless of column layout.
 *
 * Ragged-row (wrong column count) detection happens upstream, in
 * ProcessUploadChunkJob, since it needs access to which cells actually existed
 * in the source file - information already lost by the time a plain PHP array
 * reaches this interface.
 */
class GenericRowProcessor implements RowProcessor
{
    public function process(array $headers, array $row, int $rowNumber): void
    {
        $isBlank = count(array_filter(
            $row,
            static fn ($value) => $value !== null && trim((string) $value) !== ''
        )) === 0;

        if ($isBlank) {
            throw new RowProcessingException("Row {$rowNumber} is empty.");
        }
    }
}

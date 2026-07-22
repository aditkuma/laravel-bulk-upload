<?php

namespace Aditkuma\LaravelBulkUpload\Contracts;

use Aditkuma\LaravelBulkUpload\Exceptions\RowProcessingException;

/**
 * Domain-agnostic hook for turning one parsed spreadsheet row into whatever a
 * consuming application needs (a DB insert, an API call, ...). The upload
 * pipeline itself never depends on a specific schema - only on this contract.
 *
 * Bind a different implementation in your own service provider to customize
 * behavior; see GenericRowProcessor for the structural-validation-only default.
 */
interface RowProcessor
{
    /**
     * @param string[] $headers Column headers, in file order
     * @param array<int, mixed> $row Cell values for this row, same order as $headers
     * @param int $rowNumber 1-based row number as it appears in the source file (row 1 = headers)
     *
     * @throws RowProcessingException when the row should be recorded as failed
     */
    public function process(array $headers, array $row, int $rowNumber): void;
}

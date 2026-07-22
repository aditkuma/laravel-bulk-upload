<?php

namespace Aditkuma\LaravelBulkUpload\Support;

use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/**
 * Restricts a PhpSpreadsheet reader to a fixed, inclusive row window so a
 * chunk-processing job only builds Cell objects for the rows it owns,
 * keeping memory use bounded regardless of overall file size.
 */
class RowRangeReadFilter implements IReadFilter
{
    public function __construct(
        private readonly int $startRow,
        private readonly int $endRow,
    ) {
    }

    public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
    {
        return $row >= $this->startRow && $row <= $this->endRow;
    }
}

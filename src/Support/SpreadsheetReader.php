<?php

namespace Aditkuma\LaravelBulkUpload\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\IReader;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use RuntimeException;

/**
 * The one place that knows "csv/txt/xls/xlsx" - everything downstream (jobs,
 * controllers) works with a plain IReader plus header/row-count metadata, so
 * adding another format later is a one-line change here.
 */
class SpreadsheetReader
{
    /** Extensions handled as delimited text rather than a binary/XML workbook. */
    public const DELIMITED_EXTENSIONS = ['csv', 'txt'];

    public static function createReader(string $extension): IReader
    {
        return match (strtolower($extension)) {
            'csv', 'txt' => tap(new Csv(), function (Csv $reader) {
                $reader->setInputEncoding(Csv::GUESS_ENCODING);
                // Leave delimiter unset: Csv::inferSeparator() auto-detects
                // comma/semicolon/tab/pipe from the file itself.
            }),
            'xlsx' => new Xlsx(),
            'xls' => new Xls(),
            default => throw new RuntimeException("Unsupported file type: .{$extension}"),
        };
    }

    public static function isDelimited(string $extension): bool
    {
        return in_array(strtolower($extension), self::DELIMITED_EXTENSIONS, true);
    }

    /**
     * @return array{worksheetName: string, lastColumnLetter: string, lastColumnIndex: int, totalRows: int, totalColumns: int}
     */
    public static function sheetInfo(IReader $reader, string $path): array
    {
        $info = $reader->listWorksheetInfo($path);

        return $info[0] ?? [
            'worksheetName' => 'Worksheet',
            'lastColumnLetter' => 'A',
            'lastColumnIndex' => 0,
            'totalRows' => 0,
            'totalColumns' => 0,
        ];
    }

    /**
     * Reads only row 1 (the header row) using a read filter, so this is cheap
     * even for a file with millions of data rows.
     *
     * $lastColumnLetter (from sheetInfo()) is the widest row in the WHOLE
     * file, which for delimited text can be wider than the header itself (a
     * later ragged row with extra fields). For CSV/TXT we stop at the header
     * row's own field count - anything beyond that is the data's problem, not
     * the schema's. Excel sheets can legitimately have gaps in row 1, so
     * there we keep scanning up to the file-wide width instead of stopping at
     * the first blank cell.
     *
     * @return string[]
     */
    public static function readHeaderRow(IReader $reader, string $path, string $lastColumnLetter, bool $isDelimited): array
    {
        $reader->setReadFilter(new RowRangeReadFilter(1, 1));
        $spreadsheet = $reader->load($path);
        $sheet = $spreadsheet->getActiveSheet();

        $maxColumnIndex = Coordinate::columnIndexFromString($lastColumnLetter);
        $headers = [];

        for ($colIndex = 1; $colIndex <= $maxColumnIndex; $colIndex++) {
            $coordinate = Coordinate::stringFromColumnIndex($colIndex) . '1';
            $exists = $sheet->cellExists($coordinate);

            if (!$exists && $isDelimited) {
                break;
            }

            $value = $exists ? $sheet->getCell($coordinate)->getFormattedValue() : null;
            $headers[] = ($value !== null && trim((string) $value) !== '') ? (string) $value : ('column_' . $colIndex);
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return $headers ?: ['column_1'];
    }

    public static function columnLetterForCount(int $columnCount): string
    {
        return Coordinate::stringFromColumnIndex(max($columnCount, 1));
    }
}

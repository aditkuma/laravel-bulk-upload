<?php

namespace Aditkuma\LaravelBulkUpload\Exceptions;

use RuntimeException;

/**
 * Thrown by a RowProcessor to mark a single row as failed without aborting the
 * rest of the chunk. The message is persisted to upload_row_errors verbatim.
 */
class RowProcessingException extends RuntimeException
{
}

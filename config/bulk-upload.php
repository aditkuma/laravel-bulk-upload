<?php

return [
    /*
     * Number of data rows handed to each queued chunk-processing job.
     * Smaller chunks give more granular progress updates but create more jobs.
     */
    'chunk_size' => (int) env('BULK_UPLOAD_CHUNK_SIZE', 500),

    /*
     * Maximum accepted upload size, in kilobytes (matches Laravel's `max` validation rule units).
     */
    'max_file_size_kb' => (int) env('BULK_UPLOAD_MAX_FILE_SIZE_KB', 512000), // 500 MB

    /*
     * Extensions accepted by the generic uploader.
     */
    'allowed_extensions' => ['csv', 'txt', 'xls', 'xlsx'],

    /*
     * Disk (from config/filesystems.php) used to store uploaded source files.
     */
    'disk' => env('BULK_UPLOAD_DISK', 'local'),

    /*
     * Set to false to register no routes at all and wire up
     * Aditkuma\LaravelBulkUpload\Http\Controllers\UploadController yourself.
     */
    'register_routes' => env('BULK_UPLOAD_REGISTER_ROUTES', true),

    /*
     * Prefix + middleware for the package's own routes (ignored if
     * register_routes is false).
     */
    'route_prefix' => env('BULK_UPLOAD_ROUTE_PREFIX', 'api'),
    'route_middleware' => ['api'],
];

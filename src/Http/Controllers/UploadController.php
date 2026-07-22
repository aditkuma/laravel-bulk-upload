<?php

namespace Aditkuma\LaravelBulkUpload\Http\Controllers;

use Aditkuma\LaravelBulkUpload\Jobs\AnalyzeUploadJob;
use Aditkuma\LaravelBulkUpload\Models\Upload;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UploadController extends Controller
{
    /**
     * Accept any CSV/Excel file, store it, and hand off to the queue.
     * Responds immediately with a uuid - the HTTP request never waits on
     * parsing, however large the file is.
     */
    public function store(Request $request)
    {
        $allowedExtensions = implode(',', config('bulk-upload.allowed_extensions'));
        $maxKb = config('bulk-upload.max_file_size_kb');

        $request->validate([
            'file' => ['required', 'file', "mimes:{$allowedExtensions}", "max:{$maxKb}"],
        ]);

        $file = $request->file('file');
        $uuid = (string) Str::uuid();
        $extension = strtolower($file->getClientOriginalExtension());
        $storedName = "{$uuid}.{$extension}";

        $file->storeAs('uploads', $storedName, config('bulk-upload.disk'));

        $upload = Upload::create([
            'uuid' => $uuid,
            'original_filename' => $file->getClientOriginalName(),
            'disk_path' => "uploads/{$storedName}",
            'mime_type' => $file->getClientMimeType(),
            'status' => 'pending',
        ]);

        AnalyzeUploadJob::dispatch($upload->id);

        return response()->json(['uuid' => $upload->uuid], 201);
    }

    /**
     * Polling fallback (and initial paint) - same payload shape as the
     * UploadProgressUpdated broadcast, so the frontend uses one model either way.
     */
    public function show(Upload $upload)
    {
        return response()->json($upload->toProgressArray());
    }

    public function errors(Request $request, Upload $upload)
    {
        $perPage = min((int) $request->integer('per_page', 50), 200);

        return response()->json(
            $upload->rowErrors()->orderBy('row_number')->paginate($perPage)
        );
    }

    public function exportErrors(Upload $upload): StreamedResponse
    {
        $filename = "upload-{$upload->uuid}-errors.csv";

        return response()->streamDownload(function () use ($upload) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['row_number', 'error_message', 'row_data']);

            $upload->rowErrors()->orderBy('row_number')->chunk(500, function ($chunk) use ($handle) {
                foreach ($chunk as $error) {
                    fputcsv($handle, [
                        $error->row_number,
                        $error->error_message,
                        json_encode($error->row_data),
                    ]);
                }
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}

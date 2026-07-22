<?php

namespace Aditkuma\LaravelBulkUpload\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Upload extends Model
{
    protected $fillable = [
        'uuid',
        'original_filename',
        'disk_path',
        'mime_type',
        'status',
        'total_rows',
        'processed_rows',
        'failed_rows',
        'rows_in_progress',
        'headers',
        'failure_reason',
    ];

    protected $casts = [
        'headers' => 'array',
        'total_rows' => 'integer',
        'processed_rows' => 'integer',
        'failed_rows' => 'integer',
        'rows_in_progress' => 'integer',
    ];

    public function rowErrors(): HasMany
    {
        return $this->hasMany(UploadRowError::class);
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function getRemainingRowsAttribute(): int
    {
        return max(0, $this->total_rows - $this->processed_rows - $this->failed_rows - $this->rows_in_progress);
    }

    public function getPercentCompleteAttribute(): float
    {
        if ($this->total_rows === 0) {
            return in_array($this->status, ['completed', 'completed_with_errors'], true) ? 100.0 : 0.0;
        }

        return round((($this->processed_rows + $this->failed_rows) / $this->total_rows) * 100, 2);
    }

    public function toProgressArray(): array
    {
        return [
            'uuid' => $this->uuid,
            'original_filename' => $this->original_filename,
            'status' => $this->status,
            'total_rows' => $this->total_rows,
            'processed_rows' => $this->processed_rows,
            'failed_rows' => $this->failed_rows,
            'rows_in_progress' => $this->rows_in_progress,
            'remaining_rows' => $this->remaining_rows,
            'percent_complete' => $this->percent_complete,
            'failure_reason' => $this->failure_reason,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

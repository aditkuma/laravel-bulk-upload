<?php

namespace Aditkuma\LaravelBulkUpload\Events;

use Aditkuma\LaravelBulkUpload\Models\Upload;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Broadcast on `upload.{uuid}` after every chunk so the frontend can render
 * processed/failed/in-progress/remaining live. Payload mirrors
 * GET /uploads/{uuid} so the socket and polling transports share one model
 * on the frontend.
 */
class UploadProgressUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Upload $upload)
    {
    }

    public function broadcastOn(): Channel
    {
        return new Channel('upload.' . $this->upload->uuid);
    }

    public function broadcastAs(): string
    {
        return 'progress.updated';
    }

    public function broadcastWith(): array
    {
        return $this->upload->toProgressArray();
    }
}

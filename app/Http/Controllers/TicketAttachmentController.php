<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketAttachmentController extends Controller
{
    public function __invoke(Ticket $ticket, string $media): StreamedResponse
    {
        Gate::authorize('view', $ticket);

        $attachment = $ticket->media()->where('uuid', $media)->firstOrFail();
        abort_unless($attachment->disk === Ticket::attachmentDisk(), 404);

        $disk = Storage::disk($attachment->disk);
        $path = $attachment->getPathRelativeToRoot();
        abort_unless($disk->exists($path), 404);

        return $disk->download($path, $attachment->file_name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}

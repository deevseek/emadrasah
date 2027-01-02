<?php

declare(strict_types=1);

namespace App\Services\EmailService;

use App\Models\IncomingEmail;
use App\Models\OutgoingEmail;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class EmailAttachmentService
{
    public function download(OutgoingEmail|IncomingEmail $email, int $index): Response
    {
        $attachments = $email->attachments ?? [];
        $file = $attachments[$index] ?? null;

        abort_unless(
            is_array($file) && Storage::disk('local')->exists($file['path'] ?? ''),
            404,
        );

        return Storage::disk('local')->download(
            $file['path'],
            $file['original_name'] ?? basename($file['path']),
            [
                'Cache-Control' => 'private, max-age=0, must-revalidate',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
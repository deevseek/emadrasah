<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeachingJournalAttachmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'original_name' => $this->original_name,
            'size' => $this->size,
            'mime_type' => $this->mime_type,
            'has_file' => filled($this->path),
            'download_url' => $this->path ? route('mobile.teaching-journals.attachments.download', [
                'teaching_journal' => $this->teaching_journal_id,
                'attachment' => $this->id,
            ]) : null,
            'drive_url' => $this->drive_url,
            'created_at' => $this->created_at?->toDateString(),
        ];
    }
}
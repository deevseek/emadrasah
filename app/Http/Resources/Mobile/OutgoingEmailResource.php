<?php

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Resources\Json\JsonResource;

class OutgoingEmailResource extends JsonResource
{
    public function toArray($request): array
    {
        $attachments = collect($this->attachments ?? [])->values()->map(fn (array $attachment, int $index): array => [
            'index' => $index,
            'original_name' => $attachment['original_name'] ?? null,
            'mime_type' => $attachment['mime_type'] ?? null,
            'size' => (int) ($attachment['size'] ?? 0),
            'download_url' => url("/api/v1/mobile/email/outgoing/{$this->id}/attachments/{$index}/download"),
        ])->all();

        return [
            'id' => $this->id,
            'action' => $this->action ?? 'send',
            'status' => $this->status?->value ?? (string) $this->status,
            'status_label' => $this->status?->label(),
            'to_addresses' => $this->to_addresses ?? [],
            'cc_addresses' => $this->cc_addresses ?? [],
            'bcc_addresses' => $this->bcc_addresses ?? [],
            'subject' => $this->subject,
            'body' => $this->body,
            'attachments' => $attachments,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'failed_at' => $this->failed_at?->toIso8601String(),
            'error_message' => $this->error_message,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
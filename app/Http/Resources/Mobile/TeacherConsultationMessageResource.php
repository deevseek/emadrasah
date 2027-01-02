<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherConsultationMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'mine' => $this->sender_user_id === $request->user()?->id,
            'sender_name' => $this->sender?->name,
            'sent_at' => $this->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            'read_at' => $this->read_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
        ];
    }
}
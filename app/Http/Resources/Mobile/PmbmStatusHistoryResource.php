<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use App\Enums\Pmbm\ApplicantStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PmbmStatusHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $from = ApplicantStatus::tryFrom($this->from_status ?? '');
        $to = ApplicantStatus::tryFrom($this->to_status ?? '');

        return [
            'id' => $this->id,
            'from' => $from === null ? ['code' => $this->from_status, 'label' => $this->from_status] : ['code' => $from->value, 'label' => $from->label()],
            'to' => $to === null ? ['code' => $this->to_status, 'label' => $this->to_status] : ['code' => $to->value, 'label' => $to->label()],
            'note' => $this->note,
            'changed_by' => $this->whenLoaded('changedBy', fn () => $this->changedBy?->name),
            'changed_at' => ($this->changed_at ?? $this->created_at)?->toIso8601String(),
        ];
    }
}
<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PromotionBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'source_academic_year_id' => $this->source_academic_year_id,
            'source_academic_year' => $this->sourceAcademicYear?->name,
            'target_academic_year_id' => $this->target_academic_year_id,
            'target_academic_year' => $this->targetAcademicYear?->name,
            'status' => $this->status,
            'total_rows' => (int) $this->total_rows,
            'ready_rows' => (int) $this->ready_rows,
            'excluded_rows' => (int) $this->excluded_rows,
            'processed_rows' => (int) $this->processed_rows,
            'failed_rows' => (int) $this->failed_rows,
            'started_at' => $this->started_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            'completed_at' => $this->completed_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            'created_by' => $this->created_by,
            'rows' => PromotionRowResource::collection($this->whenLoaded('rows')),
        ];
    }
}
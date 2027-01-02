<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeachingJournalResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $attendances = $this->relationLoaded('attendances') ? $this->attendances : collect();
        $attachments = $this->relationLoaded('attachments') ? $this->attachments : collect();
        $hasAttachment = $this->relationLoaded('attachments')
            ? $attachments->contains(fn ($row) => filled($row->path) || filled($row->drive_url))
            : (int) ($this->attachments_count ?? 0) > 0;

        return [
            'id' => $this->id,
            'academic_year_id' => $this->academic_year_id,
            'semester_id' => $this->semester_id,
            'classroom_id' => $this->classroom_id,
            'classroom_name' => $this->classroom?->display_name,
            'academic_subject_id' => $this->academic_subject_id,
            'subject_name' => $this->subject?->name,
            'personnel_id' => $this->personnel_id,
            'teacher_name' => $this->personnel?->full_name,
            'journal_date' => $this->journal_date?->toDateString(),
            'lesson_number' => $this->lesson_number,
            'topic' => $this->topic,
            'learning_objectives' => $this->learning_objectives,
            'learning_material' => $this->learning_material,
            'learning_method' => $this->learning_method,
            'learning_activity' => $this->learning_activity,
            'assignment' => $this->assignment,
            'notes' => $this->notes,
            'attendances_count' => $this->relationLoaded('attendances') ? $attendances->count() : ($this->attendances_count ?? null),
            'attachments_count' => $this->relationLoaded('attachments') ? $attachments->count() : ($this->attachments_count ?? null),
            'attendance_summary' => $this->when($this->relationLoaded('attendances'), function () use ($attendances) {
                return $attendances->groupBy(fn ($row) => $row->status?->value)->map(fn ($rows) => $rows->count())->all();
            }),
            'has_attachment' => $hasAttachment,
            'attendances' => TeachingJournalAttendanceResource::collection($this->whenLoaded('attendances')),
            'attachments' => TeachingJournalAttachmentResource::collection($this->whenLoaded('attachments')),
            'created_at' => $this->created_at?->toDateString(),
            'updated_at' => $this->updated_at?->toDateString(),
        ];
    }
}
<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LessonScheduleResource extends JsonResource
{
    private const DAYS = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    public function toArray(Request $request): array
    {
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
            'day_of_week' => (int) $this->day_of_week,
            'day_name' => self::DAYS[(int) $this->day_of_week] ?? null,
            'start_time' => $this->formatTime($this->start_time),
            'end_time' => $this->formatTime($this->end_time),
            'room' => $this->room,
            'is_active' => (bool) $this->active,
            'created_at' => $this->created_at?->toDateString(),
            'updated_at' => $this->updated_at?->toDateString(),
        ];
    }

    private function formatTime(mixed $time): string
    {
        if ($time === null || $time === '') {
            return '';
        }

        return substr((string) $time, 0, 5);
    }
}
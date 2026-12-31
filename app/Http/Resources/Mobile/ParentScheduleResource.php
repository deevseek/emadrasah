<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParentScheduleResource extends JsonResource
{
    private const DAYS = [
        1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis',
        5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu',
    ];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'day_of_week' => (int) $this->day_of_week,
            'day_name' => self::DAYS[(int) $this->day_of_week] ?? '',
            'start_time' => \Illuminate\Support\Str::of((string) $this->start_time)->substr(0, 5)->toString(),
            'end_time' => \Illuminate\Support\Str::of((string) $this->end_time)->substr(0, 5)->toString(),
            'room' => $this->room,
            'subject' => $this->subject ? ['id' => $this->subject->id, 'name' => $this->subject->name] : null,
            'teacher' => $this->personnel?->full_name,
            'classroom' => $this->classroom?->display_name,
            'academic_year' => $this->academicYear?->name,
            'semester' => $this->semester?->name,
        ];
    }
}

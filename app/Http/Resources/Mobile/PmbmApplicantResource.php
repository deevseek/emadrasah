<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use App\Enums\Pmbm\ApplicantStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PmbmApplicantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $sensitive = (bool) ($this->sensitive ?? false);
        $status = $this->status;
        $data = [
            'id' => $this->id,
            'registration_number' => $this->registration_number,
            'status' => ['code' => $status->value, 'label' => $status->label()],
            'full_name' => $this->full_name,
            'nickname' => $this->nickname,
            'gender' => $this->gender,
            'birth_place' => $this->birth_place,
            'birth_date' => $this->birth_date?->toDateString(),
            'citizenship' => $this->citizenship,
            'religion' => $this->religion,
            'aspiration' => $this->aspiration,
            'child_order' => $this->child_order,
            'sibling_count' => $this->sibling_count,
            'academic_year' => $this->whenLoaded('academicYear', fn () => [
                'id' => $this->academicYear?->id,
                'name' => $this->academicYear?->name,
                'starts_at' => $this->academicYear?->starts_at?->toDateString(),
                'ends_at' => $this->academicYear?->ends_at?->toDateString(),
            ]),
            'period' => $this->whenLoaded('period', fn () => [
                'id' => $this->period?->id,
                'number_prefix' => $this->period?->number_prefix,
                'is_open' => $this->period?->is_open,
            ]),
            'documents' => $this->whenLoaded('documents', fn () => PmbmDocumentResource::collection($this->documents)),
            'payments' => $this->whenLoaded('payments', fn () => PmbmPaymentResource::collection($this->payments)),
            'fitting' => $this->whenLoaded('fitting', fn () => $this->fittingPayload($this->fitting)),
            'interview' => $this->whenLoaded('interview', fn () => $this->interviewPayload($this->interview)),
            'child_interview' => $this->whenLoaded('childInterview', fn () => $this->childInterviewPayload($this->childInterview)),
            'observation' => $this->whenLoaded('observation', fn () => $this->observationPayload($this->observation)),
            'decision' => $this->whenLoaded('decision', fn () => $this->decisionPayload($this->decision)),
            'history' => $this->whenLoaded('histories', fn () => PmbmStatusHistoryResource::collection($this->histories)),
            'payment_summary' => $this->when($this->relationLoaded('paymentSummary'), fn () => $this->paymentSummary),
        ];

        if ($sensitive) {
            $data = array_merge($data, [
                'nik' => $this->nik,
                'nisn' => $this->nisn,
                'family_card_number' => $this->family_card_number,
                'parent_email' => $this->parent_email,
                'parent_phone' => $this->parent_phone,
                'guardian_name' => $this->guardian_name,
                'guardian_phone' => $this->guardian_phone,
                'guardian_email' => $this->guardian_email,
                'identity_data' => $this->identity_data,
                'address_data' => $this->address_data,
                'father_data' => $this->father_data,
                'mother_data' => $this->mother_data,
                'guardian_data' => $this->guardian_data,
                'additional_data' => $this->additional_data,
                'data' => $this->data,
            ]);
        }

        return $data;
    }

    private function fittingPayload(mixed $fitting): ?array
    {
        if ($fitting === null) return null;

        return [
            'id' => $fitting->id,
            'scheduled_at' => $fitting->scheduled_at?->toIso8601String(),
            'completed_at' => $fitting->completed_at?->toIso8601String(),
            'location' => $fitting->location,
            'shirt_size' => $fitting->shirt_size,
            'bottom_size' => $fitting->bottom_size,
            'hijab_size' => $fitting->hijab_size,
            'shoe_size' => $fitting->shoe_size,
            'attendance_status' => $fitting->attendance_status,
            'note' => $fitting->note,
        ];
    }

    private function interviewPayload(mixed $interview): ?array
    {
        if ($interview === null) return null;

        return [
            'id' => $interview->id,
            'scheduled_at' => $interview->scheduled_at?->toIso8601String(),
            'started_at' => $interview->started_at?->toIso8601String(),
            'completed_at' => $interview->completed_at?->toIso8601String(),
            'summary' => $interview->summary,
            'public_note' => $interview->public_note,
            'internal_note' => $interview->internal_note,
            'recommendation' => $interview->recommendation,
            'answers' => $interview->whenLoaded('answers', fn () => $interview->answers?->mapWithKeys(fn ($answer) => [(string) $answer->question_id => $answer->answer])->all() ?? []),
        ];
    }

    private function childInterviewPayload(mixed $interview): ?array
    {
        if ($interview === null) return null;

        return [
            'id' => $interview->id,
            'scheduled_at' => $interview->scheduled_at?->toIso8601String(),
            'started_at' => $interview->started_at?->toIso8601String(),
            'completed_at' => $interview->completed_at?->toIso8601String(),
            'summary' => $interview->summary,
            'public_note' => $interview->public_note,
            'internal_note' => $interview->internal_note,
        ];
    }

    private function observationPayload(mixed $observation): ?array
    {
        if ($observation === null) return null;

        return [
            'id' => $observation->id,
            'scheduled_at' => $observation->scheduled_at?->toIso8601String(),
            'observed_at' => $observation->observed_at?->toDateString(),
            'completed_at' => $observation->completed_at?->toIso8601String(),
            'aspects' => $observation->aspects,
            'recommendation' => $observation->recommendation,
            'summary' => $observation->summary,
            'internal_note' => $observation->internal_note,
            'note' => $observation->note,
        ];
    }

    private function decisionPayload(mixed $decision): ?array
    {
        if ($decision === null) return null;

        return [
            'id' => $decision->id,
            'decision' => $decision->decision,
            'label' => ApplicantStatus::tryFrom($decision->decision)?->label() ?? $decision->decision,
            'public_note' => $decision->public_note,
            'internal_note' => $decision->internal_note,
            'waitlist_order' => $decision->waitlist_order,
            'promotion_reason' => $decision->promotion_reason,
            'decided_at' => $decision->decided_at?->toIso8601String(),
            'approved_at' => $decision->approved_at?->toIso8601String(),
            'finalized_at' => $decision->finalized_at?->toIso8601String(),
            'published_at' => $decision->published_at?->toIso8601String(),
        ];
    }
}
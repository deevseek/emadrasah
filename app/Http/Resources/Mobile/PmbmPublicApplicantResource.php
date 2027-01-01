<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PmbmPublicApplicantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $decision = $this->decision;
        $accepted = $decision !== null && $decision->published_at !== null && $decision->decision === 'accepted';

        return [
            'id' => $this->id,
            'registration_number' => $this->registration_number,
            'status' => ['code' => $this->status->value, 'label' => $this->status->label()],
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
            'payment_summary' => $this->when($this->relationLoaded('paymentSummary'), fn () => $this->paymentSummary),
            'can_pay_initial' => $this->when($this->relationLoaded('paymentSummary'), fn () => ! ($this->paymentSummary['initial_satisfied'] ?? false)),
            'decision' => $this->whenLoaded('decision', fn () => $decision === null ? null : [
                'decision' => $decision->decision,
                'label' => \App\Enums\Pmbm\ApplicantStatus::tryFrom($decision->decision)?->label() ?? $decision->decision,
                'public_note' => $decision->public_note,
                'waitlist_order' => $decision->waitlist_order,
                'published_at' => $decision->published_at?->toIso8601String(),
                'accepted' => $accepted,
            ]),
            'acceptance_url' => $accepted ? route('pmbm.public.acceptance', ['token' => $this->public_token]) : null,
        ];
    }
}
<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use App\Enums\Pmbm\PaymentStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PmbmPaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $status = $this->status;
        $stage = $this->payment_stage;

        return [
            'id' => $this->id,
            'stage' => ['code' => $stage->value, 'label' => $stage->label()],
            'amount' => (float) $this->amount,
            'method' => $this->payment_method,
            'status' => ['code' => $status->value, 'label' => $status->label()],
            'reference_number' => $this->reference_number,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'verification_note' => $this->verification_note,
            'received_by' => $this->whenLoaded('receiver', fn () => $this->receiver?->name),
            'verified_by' => $this->whenLoaded('verifier', fn () => $this->verifier?->name),
        ];
    }
}
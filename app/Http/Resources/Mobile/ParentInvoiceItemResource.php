<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParentInvoiceItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'description' => $this->description ?: $this->feeType?->name,
            'qty' => (int) $this->qty,
            'unit_amount' => (float) $this->unit_amount,
            'amount' => (float) $this->amount,
        ];
    }
}

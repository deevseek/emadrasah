<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PmbmDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->document_type,
            'label' => $this->label(),
            'status' => $this->status,
            'original_name' => $this->original_name,
            'version' => $this->version,
            'is_current' => (bool) $this->is_current,
            'replaces_document_id' => $this->replaces_document_id,
            'verification_note' => $this->verification_note,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'verified_by' => $this->whenLoaded('verifiedBy', fn () => $this->verifiedBy?->name),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    private function label(): string
    {
        return match ($this->document_type) {
            'birth_certificate', 'akta', 'akte' => 'Akta kelahiran',
            'family_card', 'kk' => 'Kartu Keluarga (KK)',
            'photo', 'pasfoto' => 'Pasfoto',
            'offline_registration_form' => 'Formulir pendaftaran luring',
            'report_card', 'ijazah' => 'Ijazah / transkrip',
            'immunization' => 'Surat keterangan kesehatan',
            default => 'Dokumen persyaratan',
        };
    }
}
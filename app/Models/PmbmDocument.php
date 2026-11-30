<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PmbmDocument extends Model
{
    protected $guarded = [];
    public function requirement(): BelongsTo { return $this->belongsTo(PmbmDocumentRequirement::class, 'pmbm_document_requirement_id'); }
    public function applicant(): BelongsTo { return $this->belongsTo(PmbmApplicant::class, 'pmbm_applicant_id'); }
}

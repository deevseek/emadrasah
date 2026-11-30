<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PmbmPeriod extends Model
{
    protected $guarded = [];
    protected function casts(): array { return ['is_open' => 'boolean', 'opens_at' => 'date', 'closes_at' => 'date', 'require_head_approval' => 'boolean']; }
    public function academicYear(): BelongsTo { return $this->belongsTo(AcademicYear::class); }
    public function applicants(): HasMany { return $this->hasMany(PmbmApplicant::class); }
    public function documentRequirements(): HasMany { return $this->hasMany(PmbmDocumentRequirement::class); }
    public function feeItems(): HasMany { return $this->hasMany(PmbmFeeItem::class); }
    public function interviewQuestions(): HasMany { return $this->hasMany(PmbmInterviewQuestion::class); }
}

<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\PmbmStatusCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PmbmApplicant extends Model
{
    protected $guarded = [];
    protected $hidden = ['status_token_hash', 'nik', 'family_card_number', 'identity_data', 'address_data', 'father_data', 'mother_data', 'guardian_data', 'additional_data', 'draft_data'];
    protected function casts(): array { return ['status' => PmbmStatusCast::class, 'birth_date' => 'date', 'submitted_at' => 'datetime', 'consent_at' => 'datetime', 'enrolled_at' => 'datetime', 'decision_at' => 'datetime', 'identity_data' => 'array', 'address_data' => 'array', 'father_data' => 'array', 'mother_data' => 'array', 'guardian_data' => 'array', 'additional_data' => 'array', 'draft_data' => 'array', 'data' => 'array']; }
    public function period(): BelongsTo { return $this->belongsTo(PmbmPeriod::class, 'pmbm_period_id'); }
    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function documents(): HasMany { return $this->hasMany(PmbmDocument::class); }
    public function histories(): HasMany { return $this->hasMany(PmbmStatusHistory::class); }
    public function payments(): HasMany { return $this->hasMany(PmbmPayment::class); }
    public function fitting(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(PmbmFitting::class); }
    public function interview(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(PmbmInterview::class); }
    public function observation(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(PmbmObservation::class); }
}

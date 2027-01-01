<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class PmbmStatusHistory extends Model
{
    public $timestamps = false;
    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (self $history): void {
            if (
                ! empty($history->pmbm_applicant_id)
                && Schema::hasColumn('pmbm_status_histories', 'applicant_id')
                && empty($history->applicant_id)
            ) {
                $history->applicant_id = $history->pmbm_applicant_id;
            }

            if (! empty($history->applicant_id) && empty($history->pmbm_applicant_id) && Schema::hasColumn('pmbm_status_histories', 'pmbm_applicant_id')) {
                $history->pmbm_applicant_id = $history->applicant_id;
            }
        });
    }
}

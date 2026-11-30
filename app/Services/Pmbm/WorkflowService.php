<?php

declare(strict_types=1);

namespace App\Services\Pmbm;

use App\Enums\PmbmStatus;
use App\Models\PmbmApplicant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkflowService
{
    public function transition(PmbmApplicant $applicant, PmbmStatus $to, ?User $actor = null, ?string $note = null): PmbmApplicant
    {
        return DB::transaction(function () use ($applicant, $to, $actor, $note): PmbmApplicant {
            $locked = PmbmApplicant::query()->lockForUpdate()->findOrFail($applicant->id);
            $from = $locked->status;
            if (! in_array($to, $from->next(), true)) {
                throw ValidationException::withMessages(['status' => 'Perubahan status PMBM tidak sesuai urutan proses.']);
            }
            $locked->update(['status' => $to]);
            $locked->histories()->create(['from_status' => $from->value, 'to_status' => $to->value, 'changed_by' => $actor?->id, 'note' => $note]);
            $activity = activity('pmbm')->performedOn($locked)->withProperties(['from_status' => $from->value, 'to_status' => $to->value]);
            if ($actor) $activity->causedBy($actor);
            $activity->log('Status PMBM diperbarui.');
            return $locked;
        });
    }
}

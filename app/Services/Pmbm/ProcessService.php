<?php

declare(strict_types=1);

namespace App\Services\Pmbm;

use App\Enums\PmbmStatus;
use App\Models\PmbmApplicant;
use App\Models\PmbmDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use App\Mail\PmbmDecisionMail;
use App\Mail\PmbmRevisionMail;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessService
{
    private function requireStatus(PmbmApplicant $applicant, PmbmStatus $status): void
    {
        if ($applicant->status !== $status) throw ValidationException::withMessages(['status' => 'Tahap pendaftaran belum sesuai untuk tindakan ini.']);
    }

    public function scheduleFitting(PmbmApplicant $applicant, array $data, User $actor): void
    {
        abort_unless($actor->can('pmbm.fitting.manage'), 403);
        DB::transaction(function () use ($applicant, $data, $actor): void {
            $applicant = PmbmApplicant::query()->lockForUpdate()->findOrFail($applicant->id);
            $this->requireStatus($applicant, PmbmStatus::PaymentConfirmed);
            $applicant->fitting()->updateOrCreate([], ['scheduled_at' => $data['scheduled_at'], 'location' => $data['location'] ?? null, 'officer_id' => $actor->id]);
            app(WorkflowService::class)->transition($applicant, PmbmStatus::WaitingFitting, $actor);
        });
    }

    public function completeFitting(PmbmApplicant $applicant, array $data, User $actor): void
    {
        abort_unless($actor->can('pmbm.fitting.manage'), 403);
        DB::transaction(function () use ($applicant, $data, $actor): void {
            $applicant = PmbmApplicant::query()->lockForUpdate()->findOrFail($applicant->id);
            $this->requireStatus($applicant, PmbmStatus::WaitingFitting);
            $applicant->fitting()->update([...$data, 'completed_at' => now(), 'officer_id' => $actor->id]);
            app(WorkflowService::class)->transition($applicant, PmbmStatus::FittingCompleted, $actor);
            app(WorkflowService::class)->transition($applicant, PmbmStatus::WaitingDocumentVerification, $actor);
        });
    }

    public function verifyDocument(PmbmApplicant $applicant, PmbmDocument $document, array $data, User $actor): void
    {
        abort_unless($actor->can('pmbm.document.verify'), 403);
        DB::transaction(function () use ($applicant, $document, $data, $actor): void {
            $applicant = PmbmApplicant::query()->lockForUpdate()->findOrFail($applicant->id);
            if ($applicant->status === PmbmStatus::Submitted) {
                app(WorkflowService::class)->transition(
                    $applicant,
                    PmbmStatus::WaitingDocumentVerification,
                    $actor,
                    'Melanjutkan verifikasi dokumen pendaftar lama.',
                );
            } else {
                $this->requireStatus($applicant, PmbmStatus::WaitingDocumentVerification);
            }
            $document = PmbmDocument::query()->findOrFail($document->id);
            if ($document->pmbm_applicant_id !== $applicant->id) abort(404);
            $latestId = $applicant->documents()->where('pmbm_document_requirement_id', $document->pmbm_document_requirement_id)->max('id');
            if ($latestId !== $document->id) throw ValidationException::withMessages(['document' => 'Hanya versi dokumen terbaru yang dapat diperiksa.']);
            $document->update(['status' => $data['status'], 'verification_note' => $data['verification_note'] ?? null, 'verified_by' => $actor->id, 'verified_at' => now()]);
            activity('pmbm')->causedBy($actor)->performedOn($applicant)->withProperties(['document_id' => $document->id, 'status' => $data['status']])->log('Dokumen PMBM diperiksa.');
            $requirementKey = static fn ($requirement): string => mb_strtolower(trim((string) (
                $requirement->label ?: $requirement->name ?: $requirement->code
            )));
            $requiredKeys = $applicant->period->documentRequirements()
                ->where('is_required', true)
                ->where('is_active', true)
                ->get()
                ->map($requirementKey)
                ->unique()
                ->values();
            $latest = $applicant->documents()
                ->with('requirement')
                ->orderByDesc('id')
                ->get()
                ->filter(fn ($uploadedDocument) => $uploadedDocument->requirement)
                ->unique(fn ($uploadedDocument) => $requirementKey($uploadedDocument->requirement))
                ->keyBy(fn ($uploadedDocument) => $requirementKey($uploadedDocument->requirement));
            if ($requiredKeys->every(fn ($key) => $latest->get($key)?->status === 'valid')) {
                app(WorkflowService::class)->transition($applicant, PmbmStatus::DocumentVerified, $actor);
            }
        });
        if ($data['status'] === 'needs_revision' && $applicant->guardian_email) {
            try {
                Mail::to($applicant->guardian_email)->queue(new PmbmRevisionMail($applicant, $document->requirement->label, $data['verification_note'] ?? null));
                activity('pmbm')->causedBy($actor)->performedOn($applicant)->log('Email perbaikan berkas PMBM dijadwalkan.');
            } catch (Throwable $exception) {
                Log::error('Gagal menjadwalkan email perbaikan PMBM.', ['applicant_id' => $applicant->id, 'exception' => $exception]);
            }
        }
    }

    public function scheduleInterview(PmbmApplicant $applicant, array $data, User $actor): void
    {
        abort_unless($actor->can('pmbm.interview.manage'), 403);
        DB::transaction(function () use ($applicant, $data, $actor): void {
            $applicant = PmbmApplicant::query()->lockForUpdate()->findOrFail($applicant->id);
            $this->requireStatus($applicant, PmbmStatus::DocumentVerified);
            $applicant->interview()->updateOrCreate([], ['scheduled_at' => $data['scheduled_at'], 'interviewer_id' => $actor->id]);
            app(WorkflowService::class)->transition($applicant, PmbmStatus::WaitingInterview, $actor);
        });
    }

    public function completeInterview(PmbmApplicant $applicant, array $data, User $actor): void
    {
        abort_unless($actor->can('pmbm.interview.manage'), 403);
        DB::transaction(function () use ($applicant, $data, $actor): void {
            $applicant = PmbmApplicant::query()->lockForUpdate()->findOrFail($applicant->id);
            $this->requireStatus($applicant, PmbmStatus::WaitingInterview);
            if (! $applicant->observation()->exists()) throw ValidationException::withMessages(['observation' => 'Observasi anak harus dicatat sebelum wawancara diselesaikan.']);
            $applicant->interview()->update(['answers' => $data['answers'] ?? [], 'note' => $data['note'] ?? null, 'recommendation' => $data['recommendation'] ?? null, 'interviewer_id' => $actor->id, 'completed_at' => now()]);
            app(WorkflowService::class)->transition($applicant, PmbmStatus::InterviewCompleted, $actor);
            app(WorkflowService::class)->transition($applicant, PmbmStatus::WaitingDecision, $actor);
        });
    }

    public function observe(PmbmApplicant $applicant, array $data, User $actor): void
    {
        abort_unless($actor->can('pmbm.observation.manage'), 403);
        DB::transaction(function () use ($applicant, $data, $actor): void {
            $applicant = PmbmApplicant::query()->lockForUpdate()->findOrFail($applicant->id);
            $this->requireStatus($applicant, PmbmStatus::WaitingInterview);
            $applicant->observation()->updateOrCreate([], [...$data, 'observer_id' => $actor->id]);
            activity('pmbm')->causedBy($actor)->performedOn($applicant)->log('Observasi kesiapan belajar dicatat.');
        });
    }

    public function decide(PmbmApplicant $applicant, array $data, User $actor): void
    {
        abort_unless($actor->can('pmbm.decision.approve'), 403);
        DB::transaction(function () use ($applicant, $data, $actor): void {
            $applicant = PmbmApplicant::query()->lockForUpdate()->findOrFail($applicant->id);
            $this->requireStatus($applicant, PmbmStatus::WaitingDecision);
            $applicant->update(['decision_by' => $actor->id, 'decision_at' => now(), 'decision_note' => $data['decision_note'], 'internal_note' => $data['internal_note'] ?? null]);
            app(WorkflowService::class)->transition($applicant, PmbmStatus::from($data['decision']), $actor, $data['decision_note']);
        });
        $applicant->refresh();
        if ($applicant->guardian_email) {
            $url = $applicant->status === PmbmStatus::Accepted
                ? URL::temporarySignedRoute('pmbm.acceptance.pdf', now()->addDays(30), ['applicant' => $applicant])
                : null;
            try {
                Mail::to($applicant->guardian_email)->send(new PmbmDecisionMail($applicant, $url));
                activity('pmbm')->causedBy($actor)->performedOn($applicant)->log('Email keputusan PMBM dikirim.');
            } catch (Throwable $exception) {
                Log::error('Gagal mengirim email keputusan PMBM.', ['applicant_id' => $applicant->id, 'exception' => $exception]);
            }
        }
    }
}

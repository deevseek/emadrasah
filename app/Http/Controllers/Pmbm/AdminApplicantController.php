<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pmbm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pmbm\SubmitApplicantRequest;
use App\Models\PmbmApplicant;
use App\Models\PmbmPeriod;
use App\Services\Pmbm\PaymentService;
use App\Services\Pmbm\RegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AdminApplicantController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->can('pmbm.applicant.view'), 403);
        $applicants = PmbmApplicant::query()->with('period.academicYear')->whereNotNull('submitted_at')
            ->when($request->filled('period'), fn ($q) => $q->where('pmbm_period_id', $request->integer('period')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('source'), fn ($q) => $q->where('registration_source', $request->input('source')))
            ->when($request->filled('gender'), fn ($q) => $q->where('gender', $request->input('gender')))
            ->when($request->filled('payment'), fn ($q) => $q->where('payment_status', $request->input('payment')))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('submitted_at', '>=', $request->input('date_from')))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('submitted_at', '<=', $request->input('date_to')))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($query) => $query->where('registration_number', 'like', '%'.$request->input('search').'%')->orWhere('full_name', 'like', '%'.$request->input('search').'%')))
            ->latest()->paginate(20)->withQueryString();
        $periods = PmbmPeriod::query()->with('academicYear')->latest()->get();
        return view('pmbm.admin.index', compact('applicants', 'periods'));
    }

    public function create()
    {
        $period = PmbmPeriod::query()->with('academicYear', 'documentRequirements')->where('is_open', true)->latest()->firstOrFail();
        $draft = PmbmApplicant::query()->whereKey(request()->session()->get('pmbm_offline_draft'))->where('created_by', request()->user()->id)->where('status', \App\Enums\PmbmStatus::Draft->value)->first();
        if ($draft) request()->session()->flashInput($draft->draft_data ?? []);
        return view('pmbm.public.form', compact('period'));
    }

    public function store(SubmitApplicantRequest $request, RegistrationService $service)
    {
        $period = PmbmPeriod::query()->where('is_open', true)->latest()->firstOrFail();
        [$applicant] = $service->submit($period, $request->validated(), 'offline', $request->user()->id, $request->session()->get('pmbm_offline_draft'));
        $request->session()->forget('pmbm_offline_draft');
        return redirect()->route('pmbm.admin.show', $applicant);
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('pmbm.applicant.delete'), 403);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:pmbm_applicants,id'],
        ], [
            'ids.required' => 'Pilih minimal satu pendaftar yang ingin dihapus.',
            'ids.min' => 'Pilih minimal satu pendaftar yang ingin dihapus.',
        ]);

        $deleted = 0;
        $skipped = 0;
        $filesToDelete = [];

        DB::transaction(function () use ($data, &$deleted, &$skipped, &$filesToDelete): void {
            $applicants = PmbmApplicant::query()
                ->with(['documents', 'payments'])
                ->whereIn('id', $data['ids'])
                ->get();

            foreach ($applicants as $applicant) {
                if ($applicant->student_id !== null) {
                    $skipped++;
                    continue;
                }

                foreach ($applicant->documents as $document) {
                    if ($document->path) {
                        $filesToDelete[] = $document->path;
                    }
                }
                foreach ($applicant->payments as $payment) {
                    if ($payment->proof_path) {
                        $filesToDelete[] = $payment->proof_path;
                    }
                }

                $applicant->documents()->delete();
                $applicant->payments()->delete();
                $applicant->histories()->delete();
                $applicant->fitting()->delete();
                $applicant->interview()->delete();
                $applicant->observation()->delete();
                $applicant->delete();
                $deleted++;
            }
        });

        if ($filesToDelete !== []) {
            Storage::disk('local')->delete(array_values(array_unique($filesToDelete)));
        }

        if ($deleted === 0 && $skipped > 0) {
            return back()->with('error', "{$skipped} pendaftar tidak bisa dihapus karena sudah dikonversi menjadi siswa aktif.");
        }

        $message = "{$deleted} pendaftar berhasil dihapus.";
        if ($skipped > 0) {
            $message .= " ({$skipped} dilewati karena sudah menjadi siswa aktif.)";
        }

        return back()->with('status', $message);
    }

    public function show(PmbmApplicant $applicant, Request $request, PaymentService $payments)
    {
        abort_unless($request->user()?->can('pmbm.applicant.view'), 403);
        $applicant->load('period.academicYear', 'period.interviewQuestions', 'period.documentRequirements', 'documents.requirement', 'histories', 'payments', 'fitting', 'interview', 'observation');
        foreach ($payments->paymentSummary($applicant) as $attribute => $value) {
            $applicant->setAttribute($attribute, $value);
        }

        // Collapse historical duplicate requirement rows by their displayed document name.
        $requirementKey = static fn ($requirement): string => mb_strtolower(trim((string) (
            $requirement->label ?: $requirement->name ?: $requirement->code
        )));

        $requirements = ($applicant->period?->documentRequirements ?? collect())
            ->where('is_active', true)
            ->merge($applicant->documents->pluck('requirement')->filter())
            ->unique(fn ($requirement) => $requirementKey($requirement))
            ->values();

        // Keep only the newest uploaded file for each logical requirement.
        $latestDocuments = $applicant->documents
            ->sortByDesc('id')
            ->filter(fn ($document) => $document->requirement)
            ->unique(fn ($document) => $requirementKey($document->requirement))
            ->keyBy(fn ($document) => $requirementKey($document->requirement));

        $documentReviews = $requirements->map(fn ($requirement) => [
            'requirement' => $requirement,
            'document' => $latestDocuments->get($requirementKey($requirement)),
        ]);

        return view('pmbm.admin.show', [
            'applicant' => $applicant,
            'sensitive' => $request->user()->can('pmbm.applicant.view-sensitive'),
            'documentReviews' => $documentReviews,
        ]);
    }
}
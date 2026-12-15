<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pmbm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pmbm\SubmitApplicantRequest;
use App\Models\PmbmApplicant;
use App\Models\PmbmPeriod;
use App\Services\Pmbm\RegistrationService;
use App\Services\Pmbm\PaymentService;
use Illuminate\Http\Request;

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

    public function show(PmbmApplicant $applicant, Request $request, PaymentService $payments)
    {
        abort_unless($request->user()?->can('pmbm.applicant.view'), 403);
        $applicant->load('period.academicYear', 'period.interviewQuestions', 'period.documentRequirements', 'documents.requirement', 'histories', 'payments', 'fitting', 'interview', 'observation');
        if ((int) $applicant->total_fee <= 0) {
            $legacyTotal = $payments->configuredTotalFee($applicant);

            if ($legacyTotal > 0) {
                $percent = (float) ($applicant->initial_payment_percent ?: $applicant->period?->minimum_initial_payment_percent ?: 50);
                $applicant->setAttribute('total_fee', $legacyTotal);
                $applicant->setAttribute('initial_payment_percent', $percent);
                $applicant->setAttribute('initial_payment_amount', (int) ceil($legacyTotal * $percent / 100));
                $applicant->setAttribute('remaining_amount', max(0, $legacyTotal - (int) $applicant->paid_amount));
            }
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

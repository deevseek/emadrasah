<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pmbm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pmbm\SubmitApplicantRequest;
use App\Models\PmbmApplicant;
use App\Models\PmbmPeriod;
use App\Services\Pmbm\RegistrationService;
use Illuminate\Http\Request;

class PublicRegistrationController extends Controller
{
    public function index()
    {
        $period = PmbmPeriod::query()->with('academicYear', 'feeItems')->where('is_open', true)->latest()->first();
        return view('pmbm.public.index', compact('period'));
    }

    public function create()
    {
        $period = PmbmPeriod::query()->with('academicYear', 'documentRequirements')->where('is_open', true)->latest()->firstOrFail();
        $draft = PmbmApplicant::query()->whereKey(request()->session()->get('pmbm_online_draft'))->whereNull('created_by')->where('status', \App\Enums\PmbmStatus::Draft->value)->first();
        if ($draft) request()->session()->flashInput($draft->draft_data ?? []);
        return view('pmbm.public.form', compact('period'));
    }

    public function store(SubmitApplicantRequest $request, RegistrationService $service)
    {
        $period = PmbmPeriod::query()->where('is_open', true)->latest()->firstOrFail();
        [$applicant, $token] = $service->submit($period, $request->validated(), 'online', null, $request->session()->get('pmbm_online_draft'));
        $request->session()->forget('pmbm_online_draft');
        return redirect()->route('pmbm.receipt', ['number' => $applicant->registration_number, 'token' => $token]);
    }

    public function receipt(string $number, Request $request)
    {
        $applicant = PmbmApplicant::query()->with('period.academicYear', 'histories', 'documents.requirement')->where('registration_number', $number)->firstOrFail();
        abort_unless(hash_equals($applicant->status_token_hash, hash('sha256', (string) $request->query('token'))), 404);
        return view('pmbm.public.receipt', compact('applicant'));
    }

    public function status(Request $request)
    {
        $applicant = null;
        if ($request->filled('number') && $request->filled('token')) {
            $request->validate(['number' => ['required', 'string', 'max:60'], 'token' => ['required', 'string', 'size:48']]);
            $candidate = PmbmApplicant::query()->where('registration_number', $request->input('number'))->first();
            if ($candidate && hash_equals($candidate->status_token_hash, hash('sha256', $request->input('token')))) $applicant = $candidate;
        }
        return view('pmbm.public.status', compact('applicant'));
    }
}

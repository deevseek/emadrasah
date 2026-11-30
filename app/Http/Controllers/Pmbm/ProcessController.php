<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pmbm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pmbm\ProcessRequest;
use App\Models\PmbmApplicant;
use App\Models\PmbmDocument;
use App\Services\Pmbm\EnrollmentService;
use App\Services\Pmbm\ProcessService;

class ProcessController extends Controller
{
    public function scheduleFitting(ProcessRequest $request, PmbmApplicant $applicant, ProcessService $service) { $service->scheduleFitting($applicant, $request->validated(), $request->user()); return back()->with('success', 'Fitting dijadwalkan.'); }
    public function completeFitting(ProcessRequest $request, PmbmApplicant $applicant, ProcessService $service) { $service->completeFitting($applicant, $request->validated(), $request->user()); return back()->with('success', 'Fitting diselesaikan.'); }
    public function verifyDocument(ProcessRequest $request, PmbmApplicant $applicant, PmbmDocument $document, ProcessService $service) { $service->verifyDocument($applicant, $document, $request->validated(), $request->user()); return back()->with('success', 'Dokumen diperiksa.'); }
    public function scheduleInterview(ProcessRequest $request, PmbmApplicant $applicant, ProcessService $service) { $service->scheduleInterview($applicant, $request->validated(), $request->user()); return back()->with('success', 'Wawancara dijadwalkan.'); }
    public function completeInterview(ProcessRequest $request, PmbmApplicant $applicant, ProcessService $service) { $service->completeInterview($applicant, $request->validated(), $request->user()); return back()->with('success', 'Wawancara diselesaikan.'); }
    public function observe(ProcessRequest $request, PmbmApplicant $applicant, ProcessService $service) { $service->observe($applicant, $request->validated(), $request->user()); return back()->with('success', 'Observasi disimpan.'); }
    public function decide(ProcessRequest $request, PmbmApplicant $applicant, ProcessService $service) { $service->decide($applicant, $request->validated(), $request->user()); return back()->with('success', 'Keputusan ditetapkan.'); }
    public function enroll(PmbmApplicant $applicant, EnrollmentService $service) { $service->convert($applicant, request()->user()); return back()->with('success', 'Pendaftar menjadi siswa aktif.'); }
}

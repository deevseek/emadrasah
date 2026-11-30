<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pmbm;

use App\Http\Controllers\Controller;
use App\Models\Pmbm\PmbmApplicant;
use App\Services\Pmbm\PmbmDocumentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DocumentController extends Controller
{
    public function applicantDocument(PmbmApplicant $applicant, \App\Models\Pmbm\PmbmApplicantDocument $document): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless($document->applicant_id === $applicant->id, 404);
        return \Illuminate\Support\Facades\Storage::disk('local')->download($document->path, $document->original_name);
    }

    public function receipt(PmbmApplicant $applicant, PmbmDocumentService $documents): Response
    {
        return response($documents->receipt($applicant), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="tanda-terima-'.$applicant->registration_number.'.pdf"']);
    }

    public function applicationForm(PmbmApplicant $applicant, PmbmDocumentService $documents): Response
    {
        return response($documents->applicationForm($applicant), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="formulir-pendaftaran-'.$applicant->registration_number.'.pdf"']);
    }

    public function publicApplicationForm(Request $request, string $number, PmbmDocumentService $documents): Response
    {
        abort_unless($request->hasValidSignature(), 404);
        $applicant = PmbmApplicant::where('registration_number', $number)->whereNotNull('submitted_at')->firstOrFail();
        return $this->applicationForm($applicant, $documents);
    }

    public function acceptance(PmbmApplicant $applicant, PmbmDocumentService $documents): Response
    {
        return response($documents->acceptanceLetter($applicant), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="surat-penerimaan-'.$applicant->registration_number.'.pdf"']);
    }
}

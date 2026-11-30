<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pmbm;

use App\Enums\PmbmStatus;
use App\Http\Controllers\Controller;
use App\Models\PmbmApplicant;
use App\Models\SchoolProfile;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class DocumentController extends Controller
{
    public function publicReceipt(Request $request, PmbmApplicant $applicant)
    {
        $this->checkToken($request, $applicant);
        return $this->render($applicant, 'receipt');
    }

    public function publicApplication(Request $request, PmbmApplicant $applicant)
    {
        $this->checkToken($request, $applicant);
        return $this->render($applicant, 'application');
    }

    public function publicAcceptance(Request $request, PmbmApplicant $applicant)
    {
        if (! $request->hasValidSignature()) $this->checkToken($request, $applicant);
        abort_unless(in_array($applicant->status, [PmbmStatus::Accepted, PmbmStatus::Enrolled], true), 404);
        return $this->render($applicant, 'acceptance');
    }

    public function adminReceipt(PmbmApplicant $applicant)
    {
        abort_unless(request()->user()?->can('pmbm.document-output.download'), 403);
        return $this->render($applicant, 'receipt');
    }
    public function adminApplication(PmbmApplicant $applicant)
    {
        abort_unless(request()->user()?->can('pmbm.document-output.download'), 403);
        return $this->render($applicant, 'application');
    }
    public function adminAcceptance(PmbmApplicant $applicant)
    {
        abort_unless(request()->user()?->can('pmbm.document-output.download'), 403);
        abort_unless(in_array($applicant->status, [PmbmStatus::Accepted, PmbmStatus::Enrolled], true), 404);
        return $this->render($applicant, 'acceptance');
    }

    public function verify(string $code)
    {
        $type = request('type');
        abort_unless(in_array($type, ['receipt', 'acceptance'], true), 404);
        $applicant = PmbmApplicant::query()->where('registration_number', request('number'))->first();
        $valid = $applicant && hash_equals($this->code($applicant, $type), $code)
            && ($type === 'receipt' || in_array($applicant->status, [PmbmStatus::Accepted, PmbmStatus::Enrolled], true));
        return view('pmbm.public.verify', ['valid' => $valid, 'number' => $valid ? $applicant->registration_number : null]);
    }

    private function checkToken(Request $request, PmbmApplicant $applicant): void
    {
        abort_unless(hash_equals($applicant->status_token_hash, hash('sha256', (string) $request->query('token'))), 404);
    }

    private function code(PmbmApplicant $applicant, string $type): string
    {
        return strtoupper(substr(hash_hmac('sha256', $type.'|'.$applicant->registration_number, (string) config('app.key')), 0, 16));
    }

    private function render(PmbmApplicant $applicant, string $type)
    {
        abort_unless($applicant->submitted_at && $applicant->registration_number, 404);
        abort_unless($type !== 'application' || ($applicant->submitted_at && $applicant->registration_number), 404);
        $applicant->loadMissing('period.academicYear', 'documents.requirement');
        $school = SchoolProfile::query()->first();
        $code = $this->code($applicant, $type);
        $view = match ($type) {
            'receipt' => 'pmbm.pdf.receipt',
            'application' => 'pmbm.pdf.application',
            default => 'pmbm.pdf.acceptance',
        };
        $filename = match ($type) {
            'receipt' => 'Tanda-Terima-',
            'application' => 'Formulir-Pendaftaran-',
            default => 'Surat-Diterima-',
        }.$applicant->registration_number.'.pdf';
        activity('pmbm')->performedOn($applicant)->withProperties(['type' => $type])->log('Dokumen PMBM diunduh.');
        return Pdf::loadView($view, compact('applicant', 'school', 'code'))->setPaper('a4')->download($filename);
    }
}

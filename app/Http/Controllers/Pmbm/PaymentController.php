<?php

declare(strict_types=1);

namespace App\\Http\\Controllers\\Pmbm;

use App\\Http\\Controllers\\Controller;
use App\\Http\\Requests\\Pmbm\\PaymentIndexRequest;
use App\\Http\\Requests\\Pmbm\\ProcessRequest;
use App\\Http\\Requests\\Pmbm\\StorePaymentRequest;
use App\\Models\\PmbmApplicant;
use App\\Models\\PmbmPayment;
use App\\Services\\Pmbm\\PaymentRegisterService;
use App\\Services\\Pmbm\\PmbmPaymentService;
use Illuminate\\Support\\Facades\\Storage;
use Symfony\\Component\\HttpFoundation\\StreamedResponse;

class PaymentController extends Controller
{
    public function index(PaymentIndexRequest $request, PaymentRegisterService $register)
    {
        return view('pmbm.admin.payments', $register->data($request->validated()));
    }

    public function upload(ProcessRequest $request, PmbmApplicant $applicant, PmbmPaymentService $service)
    {
        abort_unless(hash_equals($applicant->status_token_hash, hash('sha256', (string) $request->input('token'))), 404);
        $data = $request->validated();
        $stage = in_array($applicant->status, [\\App\\Enums\\Pmbm\\ApplicantStatus::Accepted, \\App\\Enums\\Pmbm\\ApplicantStatus::RegistrationPaymentPending, \\App\\Enums\\Pmbm\\ApplicantStatus::RegistrationPaymentPartial], true)
            ? \\App\\Enums\\Pmbm\\PaymentStage::Registration
            : \\App\\Enums\\Pmbm\\PaymentStage::Initial;
        $service->record($applicant, [
            'payment_stage' => $stage,
            'amount' => $data['amount'],
            'payment_method' => $data['method'] === 'transfer' ? 'bank_transfer' : $data['method'],
            'paid_at' => now(),
            'proof' => $request->file('proof'),
        ]);

        return back()->with('success', 'Bukti pembayaran diterima untuk diperiksa.');
    }

    public function record(StorePaymentRequest $request, PmbmApplicant $applicant, PmbmPaymentService $service)
    {
        $service->record($applicant, $request->validated(), $request->user());

        return back()->with('success', 'Pembayaran dicatat untuk verifikasi.');
    }

    public function verify(ProcessRequest $request, PmbmApplicant $applicant, PmbmPayment $payment, PmbmPaymentService $service)
    {
        abort_unless($payment->applicant_id === $applicant->id, 404);
        $data = $request->validated();
        $service->verify($applicant, $payment, (bool) $data['approved'], $data['note'] ?? null, $request->user());

        return back()->with('success', 'Pembayaran diperiksa.');
    }

    public function proof(PmbmApplicant $applicant, PmbmPayment $payment): StreamedResponse
    {
        abort_unless(request()->user()?->can('pmbm.payment.view'), 403);
        abort_unless($payment->applicant_id === $applicant->id && $payment->proof_path, 404);

        return Storage::disk('local')->download($payment->proof_path);
    }
}

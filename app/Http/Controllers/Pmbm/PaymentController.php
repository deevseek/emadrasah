<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pmbm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pmbm\ProcessRequest;
use App\Models\PmbmApplicant;
use App\Models\PmbmPayment;
use App\Services\Pmbm\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PaymentController extends Controller
{
    public function upload(ProcessRequest $request, PmbmApplicant $applicant, PaymentService $service)
    {
        abort_unless(hash_equals($applicant->status_token_hash, hash('sha256', (string) $request->input('token'))), 404);
        $data = $request->validated();
        $service->record($applicant, (int) $data['amount'], $data['method'], $request->file('proof'), null);
        return back()->with('success', 'Bukti pembayaran diterima untuk diperiksa.');
    }

    public function record(ProcessRequest $request, PmbmApplicant $applicant, PaymentService $service)
    {
        $data = $request->validated();
        $service->record($applicant, (int) $data['amount'], $data['method'], $request->file('proof'), $request->user());
        return back()->with('success', 'Pembayaran dicatat untuk verifikasi.');
    }

    public function verify(ProcessRequest $request, PmbmApplicant $applicant, PmbmPayment $payment, PaymentService $service)
    {
        abort_unless($payment->pmbm_applicant_id === $applicant->id, 404);
        $data = $request->validated();
        $service->verify($payment, $request->user(), (bool) $data['approved'], $data['note'] ?? null);
        return back()->with('success', 'Pembayaran diperiksa.');
    }

    public function proof(PmbmApplicant $applicant, PmbmPayment $payment)
    {
        abort_unless(request()->user()?->can('pmbm.payment.view'), 403);
        abort_unless($payment->pmbm_applicant_id === $applicant->id && $payment->proof_path, 404);
        return Storage::disk('local')->download($payment->proof_path);
    }
}

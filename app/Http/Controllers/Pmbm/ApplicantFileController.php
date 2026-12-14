<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pmbm;

use App\Enums\PmbmStatus;
use App\Http\Controllers\Controller;
use App\Models\PmbmApplicant;
use App\Models\PmbmDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ApplicantFileController extends Controller
{
    public function download(PmbmApplicant $applicant, PmbmDocument $document)
    {
        abort_unless(request()->user()?->can('pmbm.document.view'), 403);
        abort_unless($document->pmbm_applicant_id === $applicant->id, 404);
        return Storage::disk('local')->download($document->path);
    }

    public function preview(PmbmApplicant $applicant, PmbmDocument $document)
    {
        abort_unless(request()->user()?->can('pmbm.document.view'), 403);
        abort_unless($document->pmbm_applicant_id === $applicant->id, 404);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        $mimeType = match ($document->mime_type) {
            'application/pdf' => 'application/pdf',
            'image/jpeg' => 'image/jpeg',
            'image/png' => 'image/png',
            default => abort(415),
        };

        return response()->file(Storage::disk('local')->path($document->path), [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="'.basename($document->path).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function replace(Request $request, PmbmApplicant $applicant, PmbmDocument $document)
    {
        abort_unless(hash_equals($applicant->status_token_hash, hash('sha256', (string) $request->input('token'))), 404);
        abort_unless($document->pmbm_applicant_id === $applicant->id && $document->status === 'needs_revision' && $applicant->status === PmbmStatus::WaitingDocumentVerification, 404);
        abort_unless($applicant->documents()->where('pmbm_document_requirement_id', $document->pmbm_document_requirement_id)->max('id') === $document->id, 404);
        $data = $request->validate(['token' => ['required', 'string', 'size:48'], 'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']]);
        $path = $data['file']->store('pmbm/'.$applicant->pmbm_period_id.'/'.$applicant->id, 'local');
        if (! $path) throw ValidationException::withMessages(['file' => 'Berkas gagal disimpan.']);
        try {
            DB::transaction(function () use ($applicant, $document, $data, $path): void {
                $locked = PmbmApplicant::query()->lockForUpdate()->findOrFail($applicant->id);
                abort_unless($locked->status === PmbmStatus::WaitingDocumentVerification
                    && $locked->documents()->where('pmbm_document_requirement_id', $document->pmbm_document_requirement_id)->max('id') === $document->id
                    && $document->fresh()?->status === 'needs_revision', 404);
                $locked->documents()->create(['pmbm_document_requirement_id' => $document->pmbm_document_requirement_id, 'path' => $path, 'mime_type' => $data['file']->getMimeType(), 'status' => 'uploaded']);
                activity('pmbm')->performedOn($locked)->withProperties(['requirement_id' => $document->pmbm_document_requirement_id])->log('Perbaikan dokumen PMBM diunggah.');
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
        return back()->with('success', 'Dokumen perbaikan diterima.');
    }
}

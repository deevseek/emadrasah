<?php

declare(strict_types=1);

namespace App\Http\Requests\Academic;

use App\Rules\GoogleDriveFileUrl;
use Illuminate\Foundation\Http\FormRequest;

class TeachingJournalAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => ['required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,txt', 'max:10240'],
            'assignment_drive_url' => ['nullable', 'string', 'max:2048', new GoogleDriveFileUrl],
            'remove_assignment_attachments' => ['nullable', 'array', 'max:10'],
            'remove_assignment_attachments.*' => ['required', 'integer', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            'files.max' => 'Maksimal 10 file lampiran dapat diunggah.',
            'files.*.mimes' => 'File harus berupa PDF, dokumen Word/Excel/PowerPoint, JPG, PNG, atau TXT.',
            'files.*.max' => 'Ukuran setiap file maksimal 10 MB.',
            'remove_assignment_attachments.*' => 'ID lampiran yang dihapus tidak valid.',
        ];
    }
}
<?php

declare(strict_types=1);

namespace App\Http\Requests\Pmbm;

use Illuminate\Foundation\Http\FormRequest;

class ProcessRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return match ($this->route()?->getName()) {
            'pmbm.admin.payment.record', 'pmbm.payment.upload' => ['amount' => ['required', 'integer', 'min:1'], 'method' => ['required', 'in:transfer,cash,other'], 'proof' => [$this->routeIs('pmbm.payment.upload') ? 'required' : 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'], 'token' => [$this->routeIs('pmbm.payment.upload') ? 'required' : 'nullable', 'string', 'size:48']],
            'pmbm.admin.payment.verify' => ['approved' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:2000']],
            'pmbm.admin.fitting.schedule' => ['scheduled_at' => ['required', 'date', 'after_or_equal:today'], 'location' => ['nullable', 'string', 'max:200']],
            'pmbm.admin.fitting.complete' => ['shirt_size' => ['required', 'string', 'max:30'], 'bottom_size' => ['required', 'string', 'max:30'], 'hijab_size' => ['nullable', 'string', 'max:30'], 'shoe_size' => ['nullable', 'string', 'max:30'], 'note' => ['nullable', 'string', 'max:2000']],
            'pmbm.admin.document.verify' => ['status' => ['required', 'in:valid,needs_revision,rejected'], 'verification_note' => ['nullable', 'string', 'max:2000']],
            'pmbm.admin.interview.schedule' => ['scheduled_at' => ['required', 'date', 'after_or_equal:today']],
            'pmbm.admin.interview.complete' => ['answers' => ['nullable', 'array'], 'answers.*' => ['nullable', 'string', 'max:2000'], 'note' => ['nullable', 'string', 'max:3000'], 'recommendation' => ['nullable', 'string', 'max:2000']],
            'pmbm.admin.observation.store' => ['observed_at' => ['required', 'date'], 'aspects' => ['required', 'array'], 'aspects.*' => ['nullable', 'string', 'max:1000'], 'note' => ['nullable', 'string', 'max:3000'], 'recommendation' => ['required', 'in:ready,needs_support,follow_up_required']],
            'pmbm.admin.decision.store' => ['decision' => ['required', 'in:accepted,rejected'], 'decision_note' => ['required', 'string', 'max:2000'], 'internal_note' => ['nullable', 'string', 'max:3000'], 'confirm' => ['accepted']],
            default => [],
        };
    }
}

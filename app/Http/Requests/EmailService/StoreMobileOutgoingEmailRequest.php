<?php

declare(strict_types=1);

namespace App\Http\Requests\EmailService;

class StoreMobileOutgoingEmailRequest extends StoreOutgoingEmailRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['idempotency_key'] = ['required_if:action,send', 'nullable', 'string', 'max:100'];

        return $rules;
    }
}
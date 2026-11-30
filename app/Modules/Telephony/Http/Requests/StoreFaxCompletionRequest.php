<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFaxCompletionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->attributes->has('telephony_device');
    }

    public function rules(): array
    {
        $number = ['nullable', 'string', 'regex:/\A\+?[0-9]{3,20}\z/'];

        return [
            'external_id' => ['required', 'uuid'],
            'direction' => ['required', Rule::in(['incoming', 'outgoing'])],
            'success' => ['required', 'boolean'],
            'result_code' => ['required', 'integer', 'between:0,9999'],
            'pages' => ['required', 'integer', 'between:0,100'],
            'source_number' => $number,
            'destination_number' => [...$number, 'required_if:direction,outgoing'],
            'occurred_at' => ['required', 'date', 'regex:/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,7})?(?:Z|[+-][0-9]{2}:[0-9]{2})\z/'],
            'original' => ['nullable', 'file', 'max:20480', 'required_with:document', Rule::requiredIf($this->boolean('success'))],
            'document' => ['nullable', 'file', 'max:20480', 'required_with:original', Rule::requiredIf($this->boolean('success'))],
        ];
    }
}

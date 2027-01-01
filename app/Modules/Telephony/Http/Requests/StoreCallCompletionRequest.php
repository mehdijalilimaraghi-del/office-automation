<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCallCompletionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->attributes->has('telephony_device');
    }

    public function rules(): array
    {
        $extension = ['nullable', 'string', 'regex:/\A[1-9][0-9]{2,5}\z/'];
        $phone = ['nullable', 'string', 'regex:/\A\+?[0-9]{3,20}\z/'];
        $timestamp = ['required', 'date', 'regex:/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,7})?(?:Z|[+-][0-9]{2}:[0-9]{2})\z/'];

        return [
            'external_id' => ['required', 'uuid'],
            'configuration_revision' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'direction' => ['required', Rule::in(['incoming', 'outgoing', 'internal'])],
            'result' => ['required', Rule::in($this->input('direction') === 'outgoing'
                ? ['dialed', 'busy', 'cancelled', 'failed']
                : ($this->input('direction') === 'incoming'
                    ? ['answered', 'missed', 'busy', 'cancelled', 'failed', 'abandoned', 'voicemail', 'closed']
                    : ['answered', 'missed', 'busy', 'cancelled', 'failed', 'abandoned', 'voicemail']))],
            'source_extension' => [...$extension, 'required_if:direction,outgoing,internal', 'prohibited_if:direction,incoming'],
            'target_extension' => [...$extension, 'required_if:direction,internal', 'required_if:result,voicemail', 'prohibited_if:direction,outgoing'],
            'caller_number' => [...$phone, 'prohibited_unless:direction,incoming'],
            'callback_number' => ['nullable', 'string', 'regex:/\A0[1-9][0-9]{9}\z/', 'prohibited_unless:direction,incoming',
                Rule::prohibitedIf($this->filled('caller_number'))],
            'dialed_number' => [...$phone, 'required_if:direction,outgoing', 'prohibited_unless:direction,outgoing'],
            'participant_extensions' => ['sometimes', 'array', 'max:10', 'prohibited_if:direction,outgoing'],
            'participant_extensions.*' => ['required', 'string', 'regex:/\A[1-9][0-9]{2,5}\z/', 'distinct'],
            'started_at' => $timestamp,
            'ended_at' => [...$timestamp, 'after_or_equal:started_at'],
            'connected_seconds' => ['required', 'integer', 'between:0,86400'],
            'caller_selected_voicemail' => ['boolean', Rule::requiredIf($this->input('result') === 'voicemail')],
            'audio' => ['nullable', 'file', 'max:10240', 'prohibited_unless:result,voicemail', Rule::requiredIf($this->input('result') === 'voicemail')],
        ];
    }
}

<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAgreementRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'operation_id' => ['required', 'uuid'],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'object' => ['sometimes', 'nullable', 'string'],
            'scope' => ['sometimes', 'nullable', 'string'],
            'obligations' => ['sometimes', 'nullable', 'string'],
            'rescission_conditions' => ['sometimes', 'nullable', 'string'],
            'legal_framework' => ['sometimes', 'nullable', 'string'],
            'resolution' => ['sometimes', 'nullable', 'string', 'max:255'],
            'file_reference' => ['sometimes', 'nullable', 'string', 'max:255'],
            'renewal_conditions' => ['sometimes', 'nullable', 'string'],
            'confidentiality' => ['sometimes', 'nullable', 'string'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'signed_at' => ['sometimes', 'nullable', 'date'],
            'started_at' => ['sometimes', 'nullable', 'date'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
            'notice_at' => ['sometimes', 'nullable', 'date'],
            'status' => ['prohibited'],
            'unit_id' => ['prohibited'],
            'created_by' => ['prohibited'],
            'code' => ['prohibited'],
            'type_id' => ['prohibited'],
        ];
    }
}

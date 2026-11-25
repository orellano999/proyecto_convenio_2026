<?php

namespace App\Http\Requests;

use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAgreementRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La autorización fina la maneja la Policy, acá dejas true
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50', 'unique:agreements,code'],
            'title' => ['required', 'string', 'max:255'],
            'type_id' => ['required', 'exists:agreement_types,id'],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('active', true), Rule::in($this->user()->hasGlobalAccess() ? Unit::where('active', true)->pluck('id')->all() : [$this->user()->unit_id])],
            'object' => ['nullable', 'string'],
            'scope' => ['nullable', 'string'],
            'signed_at' => ['nullable', 'date'],
            'started_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', Rule::when($this->filled('started_at'), 'after_or_equal:started_at')],
            'notice_at' => ['nullable', 'date', 'before:expires_at'],
        ];
    }
}

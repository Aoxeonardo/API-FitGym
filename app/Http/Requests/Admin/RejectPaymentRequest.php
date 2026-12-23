<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class RejectPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reject_reason' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'reject_reason.required' => 'Alasan penolakan wajib diisi.',
            'reject_reason.max' => 'Alasan penolakan maksimal 255 karakter.',
        ];
    }
}

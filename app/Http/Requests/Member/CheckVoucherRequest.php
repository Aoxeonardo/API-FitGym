<?php

namespace App\Http\Requests\Member;

use Illuminate\Foundation\Http\FormRequest;

class CheckVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge([
                'code' => strtoupper(trim((string) $this->input('code'))),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50'],
            'plan_id' => ['required', 'integer', 'exists:membership_plans,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Masukkan kode voucher terlebih dahulu.',
            'plan_id.required' => 'Paket membership wajib dipilih.',
            'plan_id.integer' => 'ID paket tidak valid.',
            'plan_id.exists' => 'Paket membership tidak ditemukan.',
        ];
    }
}

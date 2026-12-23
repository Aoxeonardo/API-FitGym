<?php

namespace App\Http\Requests\Member;

use Illuminate\Foundation\Http\FormRequest;

class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('voucher_code')) {
            $this->merge([
                'voucher_code' => strtoupper(trim((string) $this->input('voucher_code'))),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', 'exists:membership_plans,id'],
            'voucher_code' => ['nullable', 'string', 'max:50'],
            'proof_file' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:3072'],
        ];
    }

    public function messages(): array
    {
        return [
            'plan_id.required' => 'Paket membership wajib dipilih.',
            'plan_id.integer' => 'ID paket membership tidak valid.',
            'plan_id.exists' => 'Paket membership tidak ditemukan.',
            'voucher_code.max' => 'Kode voucher maksimal 50 karakter.',
            'proof_file.required' => 'Bukti pembayaran wajib diunggah.',
            'proof_file.file' => 'Bukti pembayaran harus berupa file gambar.',
            'proof_file.mimes' => 'Format bukti pembayaran hanya boleh JPG, JPEG, atau PNG.',
            'proof_file.max' => 'Ukuran file bukti pembayaran maksimal 3 MB.',
        ];
    }
}

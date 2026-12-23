<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ReportFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'start_date' => ['nullable', 'date'],
            'end_date' => [
                'nullable',
                'date',
                $this->filled('start_date') ? 'after_or_equal:start_date' : 'nullable',
            ],
            'plan_id' => ['nullable', 'integer', 'exists:membership_plans,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'start_date.date' => 'Format tanggal awal tidak valid.',
            'end_date.date' => 'Format tanggal akhir tidak valid.',
            'end_date.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal awal.',
            'plan_id.integer' => 'ID paket tidak valid.',
            'plan_id.exists' => 'Paket membership tidak ditemukan.',
        ];
    }
}

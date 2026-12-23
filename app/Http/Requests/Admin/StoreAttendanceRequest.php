<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'user_id.required' => 'Pilih member terlebih dahulu.',
            'user_id.integer' => 'ID member tidak valid.',
            'user_id.exists' => 'Member tidak ditemukan.',
        ];
    }
}

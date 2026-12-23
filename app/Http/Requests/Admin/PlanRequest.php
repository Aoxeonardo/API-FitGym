<?php

namespace App\Http\Requests\Admin;

use App\Models\MembershipPlan;
use App\Support\ListQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('is_active')) {
            $this->merge([
                'is_active' => ListQuery::normalizeBooleanInput($this->input('is_active')),
            ]);
        }
    }

    public function rules(): array
    {
        /** @var MembershipPlan|null $plan */
        $plan = $this->route('plan');
        $sometimes = $this->isMethod('patch') ? ['sometimes'] : [];

        return [
            'name' => [
                ...$sometimes,
                'required',
                'string',
                'max:100',
                Rule::unique('membership_plans', 'name')->ignore($plan),
            ],
            'duration_days' => [...$sometimes, 'required', 'integer', 'min:1', 'max:3650'],
            'price' => [...$sometimes, 'required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => [...$sometimes, 'required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama paket wajib diisi.',
            'name.max' => 'Nama paket maksimal 100 karakter.',
            'name.unique' => 'Nama paket sudah dipakai.',
            'duration_days.required' => 'Durasi wajib diisi.',
            'duration_days.integer' => 'Durasi harus berupa angka bulat.',
            'duration_days.min' => 'Durasi minimal 1 hari.',
            'duration_days.max' => 'Durasi maksimal 3650 hari.',
            'price.required' => 'Harga wajib diisi.',
            'price.numeric' => 'Harga harus berupa angka.',
            'price.min' => 'Harga tidak boleh negatif.',
            'is_active.required' => 'Status paket wajib ditentukan.',
            'is_active.boolean' => 'Status paket harus berupa nilai boolean.',
        ];
    }
}

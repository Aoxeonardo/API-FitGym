<?php

namespace App\Http\Requests\Admin;

use App\Models\Voucher;
use App\Support\ListQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('code')) {
            $updates['code'] = strtoupper(trim((string) $this->input('code')));
        }

        if ($this->has('is_active')) {
            $updates['is_active'] = ListQuery::normalizeBooleanInput($this->input('is_active'));
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    public function rules(): array
    {
        /** @var Voucher|null $voucher */
        $voucher = $this->route('voucher');
        $sometimes = $this->isMethod('patch') ? ['sometimes'] : [];
        $effectiveType = $this->input('type', $voucher?->type);
        $minQuota = max(1, (int) ($voucher?->used_count ?? 1));

        return [
            'code' => [
                ...$sometimes,
                'required',
                'string',
                'max:50',
                'alpha_dash',
                Rule::unique('vouchers', 'code')->ignore($voucher),
            ],
            'type' => [...$sometimes, 'required', 'in:percent,fixed'],
            'value' => [
                ...$sometimes,
                'required',
                'numeric',
                'min:1',
                Rule::when($effectiveType === Voucher::TYPE_PERCENT, ['max:100']),
            ],
            'quota' => [...$sometimes, 'required', 'integer', "min:{$minQuota}"],
            'valid_from' => [...$sometimes, 'required', 'date'],
            'valid_until' => [
                ...$sometimes,
                'required',
                'date',
                $this->has('valid_from') || ! $voucher
                    ? 'after_or_equal:valid_from'
                    : 'after_or_equal:'.$voucher->valid_from->toDateString(),
            ],
            'is_active' => [...$sometimes, 'required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Kode voucher wajib diisi.',
            'code.max' => 'Kode voucher maksimal 50 karakter.',
            'code.unique' => 'Kode voucher sudah ada.',
            'code.alpha_dash' => 'Kode hanya boleh berisi huruf, angka, strip, dan underscore.',
            'type.required' => 'Tipe diskon wajib dipilih.',
            'type.in' => 'Tipe diskon harus percent atau fixed.',
            'value.required' => 'Nilai diskon wajib diisi.',
            'value.numeric' => 'Nilai diskon harus berupa angka.',
            'value.min' => 'Nilai diskon minimal 1.',
            'value.max' => 'Diskon persen tidak boleh lebih dari 100%.',
            'quota.required' => 'Kuota voucher wajib diisi.',
            'quota.integer' => 'Kuota voucher harus berupa angka bulat.',
            'quota.min' => 'Kuota tidak boleh lebih kecil dari jumlah voucher yang sudah terpakai (atau minimal 1).',
            'valid_from.required' => 'Tanggal mulai berlaku wajib diisi.',
            'valid_from.date' => 'Format tanggal mulai berlaku tidak valid.',
            'valid_until.required' => 'Tanggal berakhir wajib diisi.',
            'valid_until.date' => 'Format tanggal berakhir tidak valid.',
            'valid_until.after_or_equal' => 'Tanggal berakhir harus sama atau setelah tanggal mulai.',
            'is_active.required' => 'Status voucher wajib ditentukan.',
            'is_active.boolean' => 'Status voucher harus berupa nilai boolean.',
        ];
    }
}

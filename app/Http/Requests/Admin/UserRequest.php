<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Support\ListQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('email')) {
            $updates['email'] = strtolower(trim((string) $this->input('email')));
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
        /** @var User|null $user */
        $user = $this->route('user');
        $sometimes = $this->isMethod('patch') ? ['sometimes'] : [];

        return [
            'name' => [...$sometimes, 'required', 'string', 'max:255'],
            'email' => [
                ...$sometimes,
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user),
            ],
            'phone' => ['nullable', 'string', 'max:20'],
            'role' => [...$sometimes, 'required', 'in:admin,member'],
            'is_active' => [...$sometimes, 'required', 'boolean'],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var User|null $targetUser */
                $targetUser = $this->route('user');
                $actor = $this->user();

                if (! $targetUser || ! $actor || ! $targetUser->is($actor)) {
                    return;
                }

                if ($this->has('is_active')) {
                    $parsedActive = filter_var($this->input('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($parsedActive === false) {
                        $validator->errors()->add('is_active', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
                    }
                }

                if ($this->has('role') && $this->input('role') !== User::ROLE_ADMIN) {
                    $validator->errors()->add('role', 'Anda tidak dapat menurunkan role akun Anda sendiri.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama pengguna wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar.',
            'phone.max' => 'Nomor telepon maksimal 20 karakter.',
            'role.required' => 'Role wajib dipilih.',
            'role.in' => 'Pilihan role tidak valid.',
            'is_active.required' => 'Status akun wajib ditentukan.',
            'is_active.boolean' => 'Status akun harus berupa nilai boolean.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ];
    }
}

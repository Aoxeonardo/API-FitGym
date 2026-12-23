<?php

namespace App\Http\Requests\Admin;

use App\Models\GymClass;
use App\Support\ListQuery;
use Illuminate\Foundation\Http\FormRequest;

class GymClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('is_active')) {
            $updates['is_active'] = ListQuery::normalizeBooleanInput($this->input('is_active'));
        }

        if ($this->has('remove_image')) {
            $updates['remove_image'] = ListQuery::normalizeBooleanInput($this->input('remove_image'));
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    public function rules(): array
    {
        /** @var GymClass|null $gymClass */
        $gymClass = $this->route('gymClass');
        $sometimes = $this->isMethod('patch') ? ['sometimes'] : [];
        $minCapacity = $gymClass ? max(1, $gymClass->occupiedQuota()) : 1;

        return [
            'name' => [...$sometimes, 'required', 'string', 'max:100'],
            'trainer_name' => [...$sometimes, 'required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'starts_at' => [
                ...$sometimes,
                'required',
                'date',
                ...($gymClass ? [] : ['after:now']),
            ],
            'duration_minutes' => [...$sometimes, 'required', 'integer', 'min:1', 'max:480'],
            'capacity' => [...$sometimes, 'required', 'integer', "min:{$minCapacity}", 'max:500'],
            'image_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
            'is_active' => [...$sometimes, 'required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama kelas wajib diisi.',
            'name.max' => 'Nama kelas maksimal 100 karakter.',
            'trainer_name.required' => 'Nama pelatih wajib diisi.',
            'trainer_name.max' => 'Nama pelatih maksimal 100 karakter.',
            'starts_at.required' => 'Jadwal mulai kelas wajib diisi.',
            'starts_at.date' => 'Format jadwal mulai kelas tidak valid.',
            'starts_at.after' => 'Jadwal mulai kelas baru harus di masa mendatang.',
            'duration_minutes.required' => 'Durasi kelas wajib diisi.',
            'duration_minutes.integer' => 'Durasi kelas harus berupa angka bulat.',
            'duration_minutes.min' => 'Durasi kelas minimal 1 menit.',
            'duration_minutes.max' => 'Durasi kelas maksimal 480 menit.',
            'capacity.required' => 'Kapasitas kelas wajib diisi.',
            'capacity.integer' => 'Kapasitas kelas harus berupa angka bulat.',
            'capacity.min' => 'Kapasitas tidak boleh lebih kecil dari jumlah peserta terdaftar saat ini (minimal 1).',
            'capacity.max' => 'Kapasitas kelas maksimal 500 peserta.',
            'image_file.file' => 'Gambar kelas harus berupa file gambar.',
            'image_file.mimes' => 'Format gambar kelas harus JPG, JPEG, PNG, atau WEBP.',
            'image_file.max' => 'Ukuran gambar kelas maksimal 2 MB.',
            'is_active.required' => 'Status kelas wajib ditentukan.',
            'is_active.boolean' => 'Status kelas harus berupa nilai boolean.',
        ];
    }
}

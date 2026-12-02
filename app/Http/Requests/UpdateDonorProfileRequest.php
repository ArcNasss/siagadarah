<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDonorProfileRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->role === 'user';
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:3', 'max:255'],
            'blood_type' => ['sometimes', 'nullable', Rule::in(['A', 'B', 'AB', 'O'])],
            'rhesus' => ['sometimes', 'nullable', Rule::in(['positive', 'negative'])],
            'phone' => ['sometimes', 'regex:/^08\d{8,11}$/', Rule::unique('users', 'phone')->ignore($this->user()->id)],
            'birth_date' => ['sometimes', 'nullable', 'date', 'before:today'],
            'gender' => ['sometimes', 'nullable', Rule::in(['L', 'P'])],
            'weight_kg' => ['sometimes', 'nullable', 'numeric', 'between:30,200'],
            'district_id' => ['sometimes', 'nullable', 'integer', 'exists:districts,id'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'location_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_available' => ['sometimes', 'boolean'],
            'notif_permission' => ['sometimes', 'nullable', Rule::in(['granted', 'later'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (! is_string($this->input('phone'))) {
            return;
        }

        $phone = preg_replace('/\D+/', '', $this->input('phone'));
        if (str_starts_with($phone, '62')) {
            $phone = '0'.substr($phone, 2);
        }

        $this->merge(['phone' => $phone]);
    }
}

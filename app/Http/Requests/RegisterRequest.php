<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'required_if:role,user', 'regex:/^08\d{8,11}$/', Rule::unique('users', 'phone')],
            'password' => ['required', 'confirmed', Password::defaults()],
            'role' => ['required', Rule::in(['user', 'nakes'])],
            'device_name' => ['sometimes', 'string', 'max:100'],
            'str' => [
                Rule::requiredIf($this->input('role') === 'nakes'),
                'nullable',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'max:5120',
            ],
        ];

        if ($this->input('role') === 'nakes') {
            $rules = array_merge($rules, HospitalAssignmentRules::rules());
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return HospitalAssignmentRules::messages();
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }

        if (! is_string($this->input('phone'))) {
            return;
        }

        $phone = preg_replace('/\D+/', '', $this->input('phone'));
        if (Str::startsWith($phone, '62')) {
            $phone = '0'.substr($phone, 2);
        }

        $this->merge(['phone' => $phone]);
    }
}

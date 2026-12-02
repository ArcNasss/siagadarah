<?php

namespace App\Http\Requests;

use App\Models\BloodRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBloodRequestRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', BloodRequest::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'blood_type' => ['required', Rule::in(['A', 'B', 'AB', 'O'])],
            'rhesus' => ['required', Rule::in(['positive', 'negative'])],
            'requested_units' => ['required', 'integer', 'between:1,100'],
            'urgency' => ['required', Rule::in(['low', 'normal', 'urgent', 'critical'])],
            'component' => ['sometimes', Rule::in(['PRC', 'TC', 'FFP'])],
            'stock_remaining' => ['sometimes', 'nullable', 'integer', 'between:0,999'],
            'hospital_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'hospital_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'hospital_location_text' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ];
    }
}

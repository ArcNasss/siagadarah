<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateNakesHospitalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'nakes';
    }

    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required_without_all:kind,unit,address,city,phone,latitude,longitude,open_hours',
                'nullable',
                'string',
                'min:3',
                'max:255',
            ],
            'kind' => ['sometimes', Rule::in(['RS', 'UTD'])],
            'unit' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address' => ['sometimes', 'string', 'max:255'],
            'city' => ['sometimes', 'string', 'max:100'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'latitude' => ['sometimes', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'numeric', 'between:-180,180'],
            'open_hours' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}

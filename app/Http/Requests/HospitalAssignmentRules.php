<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class HospitalAssignmentRules
{
    /**
     * @return array<string, array<mixed>>
     */
    public static function rules(): array
    {
        return [
            'hospital_id' => [
                'required_without:hospital',
                'prohibits:hospital',
                Rule::exists('hospitals', 'id')->where(
                    fn ($query) => $query->where('verification_status', 'approved')->where('is_active', true),
                ),
            ],
            'hospital' => [
                'required_without:hospital_id',
                'prohibits:hospital_id',
                'array:name,kind,unit,address,city,phone,latitude,longitude,open_hours',
            ],
            'hospital.name' => ['required_with:hospital', 'string', 'max:255'],
            'hospital.kind' => ['required_with:hospital', Rule::in(['RS', 'UTD'])],
            'hospital.unit' => ['nullable', 'string', 'max:255'],
            'hospital.address' => ['required_with:hospital', 'string', 'max:255'],
            'hospital.city' => ['required_with:hospital', 'string', 'max:100'],
            'hospital.phone' => ['nullable', 'string', 'max:30'],
            'hospital.latitude' => ['required_with:hospital', 'numeric', 'between:-90,90'],
            'hospital.longitude' => ['required_with:hospital', 'numeric', 'between:-180,180'],
            'hospital.open_hours' => ['nullable', 'string', 'max:255'],
            'position' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'hospital_id.exists' => 'Pilih rumah sakit/UTD yang sudah disetujui dan aktif, atau ajukan rumah sakit baru.',
        ];
    }
}

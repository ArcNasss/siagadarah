<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SetNakesHospitalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'nakes';
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return HospitalAssignmentRules::rules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return HospitalAssignmentRules::messages();
    }
}

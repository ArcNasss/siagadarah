<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitDonorScreeningRequest extends FormRequest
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
            'answers' => ['present', 'array', 'max:6'],
            'answers.*.question_id' => ['required', 'string', 'max:80', 'distinct'],
            'answers.*.answer' => ['required', 'boolean'],
            'timed_out' => ['required', 'boolean'],
        ];
    }
}

<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MedicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:255'],
            'lot_number' => ['bail', 'required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'A medication name is required.',
            'name.string' => 'The medication name must be text.',
            'name.max' => 'The medication name may contain up to :max characters.',
            'lot_number.required' => 'A lot number is required.',
            'lot_number.string' => 'The lot number must be text.',
            'lot_number.max' => 'The lot number may contain up to :max characters.',
        ];
    }
}

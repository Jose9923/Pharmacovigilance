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
            'name.required' => 'El nombre del medicamento es obligatorio.',
            'name.string' => 'El nombre del medicamento debe ser texto.',
            'name.max' => 'El nombre del medicamento admite hasta :max caracteres.',
            'lot_number.required' => 'El número de lote es obligatorio.',
            'lot_number.string' => 'El número de lote debe ser texto.',
            'lot_number.max' => 'El número de lote admite hasta :max caracteres.',
        ];
    }
}

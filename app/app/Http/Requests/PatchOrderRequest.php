<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PatchOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['sometimes', 'bail', 'required', 'integer', 'numeric', 'min:1', 'exists:customers,id'],
            'purchase_date' => ['sometimes', 'bail', 'required', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required' => 'El identificador del cliente es obligatorio.',
            'customer_id.integer' => 'El identificador del cliente debe ser un número entero.',
            'customer_id.numeric' => 'El identificador del cliente debe ser numérico.',
            'customer_id.min' => 'El identificador del cliente debe ser mayor que cero.',
            'customer_id.exists' => 'El cliente seleccionado no existe.',
            'purchase_date.required' => 'La fecha de compra es obligatoria.',
            'purchase_date.date' => 'La fecha de compra debe ser una fecha válida.',
        ];
    }
}

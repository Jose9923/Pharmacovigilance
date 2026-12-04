<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida una modificación parcial de una línea de pedido.
 */
class PatchOrderItemRequest extends FormRequest
{
    /**
     * Permite que Laravel valide los cambios en la línea del pedido.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Verifica la existencia del pedido o del medicamento cuando se cambia su identificador.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'order_id' => ['sometimes', 'bail', 'required', 'integer', 'numeric', 'min:1', 'exists:orders,id'],
            'medication_id' => [
                'sometimes',
                'bail',
                'required',
                'integer',
                'numeric',
                'min:1',
                'exists:medications,id',
            ],
        ];
    }

    /**
     * Define los mensajes de validación para los cambios en la línea del pedido.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'order_id.required' => 'An order ID is required.',
            'order_id.integer' => 'The order ID must be an integer.',
            'order_id.numeric' => 'The order ID must be numeric.',
            'order_id.min' => 'The order ID must be greater than zero.',
            'order_id.exists' => 'The selected order does not exist.',
            'medication_id.required' => 'A medication ID is required.',
            'medication_id.integer' => 'The medication ID must be an integer.',
            'medication_id.numeric' => 'The medication ID must be numeric.',
            'medication_id.min' => 'The medication ID must be greater than zero.',
            'medication_id.exists' => 'The selected medication does not exist.',
        ];
    }
}

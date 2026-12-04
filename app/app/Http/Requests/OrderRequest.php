<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la edición de un pedido y los cambios en sus líneas de medicamentos.
 */
class OrderRequest extends FormRequest
{
    /**
     * Permite que Laravel valide la edición del pedido.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Exige cliente y fecha y comprueba las líneas que se quieren agregar, editar o retirar.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['bail', 'required', 'integer', 'numeric', 'min:1', 'exists:customers,id'],
            'purchase_date' => ['bail', 'required', 'date'],
            'items' => ['sometimes', 'list'],
            'items.*' => ['required', 'array:id,medication_id'],
            'items.*.id' => ['sometimes', 'bail', 'required', 'integer', 'numeric', 'min:1', 'distinct'],
            'items.*.medication_id' => ['bail', 'required', 'integer', 'numeric', 'min:1', 'exists:medications,id'],
            'removed_item_ids' => ['sometimes', 'list'],
            'removed_item_ids.*' => ['bail', 'required', 'integer', 'numeric', 'min:1', 'distinct'],
        ];
    }

    /**
     * Define los mensajes de validación para la edición del pedido.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_id.required' => 'A customer ID is required.',
            'customer_id.integer' => 'The customer ID must be an integer.',
            'customer_id.numeric' => 'The customer ID must be numeric.',
            'customer_id.min' => 'The customer ID must be greater than zero.',
            'customer_id.exists' => 'The selected customer does not exist.',
            'purchase_date.required' => 'A purchase date is required.',
            'purchase_date.date' => 'Enter a valid purchase date.',
            'items.*.medication_id.required' => 'Select a medication for each line.',
            'items.*.medication_id.exists' => 'The selected medication does not exist.',
            'items.*.id.distinct' => 'Each line can be edited only once.',
            'removed_item_ids.*.distinct' => 'Each line can be removed only once.',
        ];
    }
}

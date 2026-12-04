<?php

namespace App\Http\Requests;

/**
 * Valida cambios parciales del pedido y de sus líneas de medicamentos.
 */
class PatchOrderRequest extends OrderRequest
{
    /**
     * Conserva las reglas de las líneas y hace opcionales el cliente y la fecha de compra.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['customer_id'] = ['sometimes', 'bail', 'required', 'integer', 'numeric', 'min:1', 'exists:customers,id'];
        $rules['purchase_date'] = ['sometimes', 'bail', 'required', 'date'];

        return $rules;
    }
}

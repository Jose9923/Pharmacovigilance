<?php

namespace App\Http\Requests;

/**
 * Valida los filtros y el formato de la descarga de pedidos.
 */
class ExportOrdersRequest extends OrderIndexRequest
{
    /**
     * Aplica los filtros de la bandeja y admite CSV como único formato explícito.
     *
     * @return array<string, list<string|object>>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['format'] = ['sometimes', 'bail', 'required', 'string', 'in:csv'];

        return $rules;
    }
}

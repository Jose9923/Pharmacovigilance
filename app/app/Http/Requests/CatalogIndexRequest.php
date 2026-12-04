<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la paginación de los catálogos de clientes, medicamentos y usuarios.
 */
class CatalogIndexRequest extends FormRequest
{
    /**
     * Permite que Laravel valide la paginación del catálogo.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Acepta páginas desde uno y entre uno y cien registros por página.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'bail', 'required', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'bail', 'required', 'integer', 'between:1,100'],
        ];
    }

    /**
     * Define los mensajes de validación para la paginación del catálogo.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'page.required' => 'Enter a page number.',
            'page.integer' => 'The page number must be an integer.',
            'page.min' => 'The page number must be at least 1.',
            'per_page.required' => 'Enter the number of records per page.',
            'per_page.integer' => 'The number of records per page must be an integer.',
            'per_page.between' => 'Select between 1 and 100 records per page.',
        ];
    }
}

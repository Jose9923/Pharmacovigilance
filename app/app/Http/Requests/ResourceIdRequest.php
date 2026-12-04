<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida el identificador de un recurso que aparece en la URL.
 */
class ResourceIdRequest extends FormRequest
{
    /**
     * Permite que Laravel valide el identificador del recurso.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Toma el identificador de la URL como único dato que se validará.
     *
     * @return array{id: mixed}
     */
    public function validationData(): array
    {
        return ['id' => $this->route('id')];
    }

    /**
     * Exige que el identificador de la ruta sea un entero positivo.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'id' => ['bail', 'required', 'integer', 'min:1'],
        ];
    }

    /**
     * Define los mensajes de validación para el identificador del recurso.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id.required' => 'The route must include the resource ID.',
            'id.integer' => 'The resource ID must be an integer.',
            'id.min' => 'The resource ID must be greater than zero.',
        ];
    }
}

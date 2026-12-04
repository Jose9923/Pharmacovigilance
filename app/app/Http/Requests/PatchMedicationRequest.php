<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida una modificación parcial del nombre o lote de un medicamento.
 */
class PatchMedicationRequest extends FormRequest
{
    /**
     * Permite que Laravel valide los cambios en el medicamento.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Comprueba el nombre y el lote cuando se envían en la petición.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'bail', 'required', 'string', 'max:255'],
            'lot_number' => ['sometimes', 'bail', 'required', 'string', 'max:255'],
        ];
    }

    /**
     * Define los mensajes de validación para los cambios en el medicamento.
     *
     * @return array<string, string>
     */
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

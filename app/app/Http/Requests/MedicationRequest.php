<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida el nombre y el lote de un medicamento al registrarlo o actualizarlo.
 */
class MedicationRequest extends FormRequest
{
    /**
     * Permite que Laravel valide el registro del medicamento.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Exige que el nombre y el lote contengan texto de hasta 255 caracteres.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:255'],
            'lot_number' => ['bail', 'required', 'string', 'max:255'],
        ];
    }

    /**
     * Define los mensajes de validación para el registro del medicamento.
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

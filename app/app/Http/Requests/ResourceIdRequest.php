<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ResourceIdRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function validationData(): array
    {
        return ['id' => $this->route('id')];
    }

    public function rules(): array
    {
        return [
            'id' => ['bail', 'required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'id.required' => 'La ruta debe incluir el identificador del recurso.',
            'id.integer' => 'El identificador debe ser un número entero.',
            'id.min' => 'El identificador debe ser mayor que cero.',
        ];
    }
}

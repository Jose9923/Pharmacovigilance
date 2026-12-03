<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRolePermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function validationData(): array
    {
        if (! $this->isJson()) {
            return parent::validationData();
        }

        // Solo una lista vacía debe retirar todos los permisos. Un objeto JSON vacío es inválido.
        $body = json_decode($this->getContent());

        return is_object($body) ? get_object_vars($body) : [];
    }

    public function rules(): array
    {
        return [
            'permissions' => ['bail', 'present', 'array', 'list'],
            'permissions.*' => ['bail', 'required', 'string', 'distinct:strict'],
        ];
    }

    public function messages(): array
    {
        return [
            'permissions.present' => 'Incluye la lista de permisos del rol.',
            'permissions.array' => 'Los permisos deben enviarse en una lista.',
            'permissions.list' => 'Los permisos deben enviarse en una lista.',
            'permissions.*.required' => 'Cada permiso debe tener un nombre.',
            'permissions.*.string' => 'El nombre de cada permiso debe ser texto.',
            'permissions.*.distinct' => 'Cada permiso debe aparecer una sola vez.',
        ];
    }
}

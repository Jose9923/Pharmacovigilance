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
            'permissions.present' => 'Include the list of permissions for this role.',
            'permissions.array' => 'Provide the permissions as a list.',
            'permissions.list' => 'Provide the permissions as a list.',
            'permissions.*.required' => 'Each permission must have a name.',
            'permissions.*.string' => 'Each permission name must be text.',
            'permissions.*.distinct' => 'List each permission only once.',
        ];
    }
}

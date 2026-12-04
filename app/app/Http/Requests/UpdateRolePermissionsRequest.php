<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la lista de permisos que sustituirá a la asignación de un rol.
 */
class UpdateRolePermissionsRequest extends FormRequest
{
    /**
     * Permite que Laravel valide la asignación de permisos.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Conserva la distinción entre objetos y listas en la asignación de permisos recibida como JSON.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        if (! $this->isJson()) {
            return parent::validationData();
        }

        // Solo una lista vacía debe retirar todos los permisos. Un objeto JSON vacío es inválido.
        $body = json_decode($this->getContent());

        return is_object($body) ? get_object_vars($body) : [];
    }

    /**
     * Exige una lista de nombres distintos y admite una lista vacía para retirar todos los permisos.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'permissions' => ['bail', 'present', 'array', 'list'],
            'permissions.*' => ['bail', 'required', 'string', 'distinct:strict'],
        ];
    }

    /**
     * Define los mensajes de validación para la asignación de permisos.
     *
     * @return array<string, string>
     */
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

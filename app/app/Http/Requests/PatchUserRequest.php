<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Valida los cambios parciales de una cuenta de usuario.
 */
class PatchUserRequest extends FormRequest
{
    /**
     * Permite que Laravel valide los cambios en la cuenta.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Comprueba los campos presentes y excluye la propia cuenta al verificar el nombre de usuario.
     *
     * @return array<string, list<string|object>>
     */
    public function rules(): array
    {
        $userId = filter_var($this->route('id'), FILTER_VALIDATE_INT, [
            'flags' => FILTER_NULL_ON_FAILURE,
            'options' => ['min_range' => 1],
        ]);

        return [
            'role' => ['sometimes', 'bail', 'required', 'string', 'exists:roles,name'],
            'customer_id' => ['bail', 'nullable', 'integer', 'exists:customers,id'],
            'username' => [
                'sometimes',
                'bail',
                'required',
                'string',
                'max:255',
                Rule::unique('users', 'username')->ignore($userId),
            ],
            'password' => [
                'sometimes',
                'bail',
                'required',
                'string',
                Password::defaults(),
                Rule::when(
                    config('hashing.driver') === 'bcrypt',
                    'regex:/\A[^\x00]{1,' . min(72, config('hashing.bcrypt.limit') ?: 72) . '}\z/',
                ),
            ],
        ];
    }

    /**
     * Define los mensajes de validación para los cambios en la cuenta.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.required' => 'Select a user role.',
            'role.string' => 'The role must be text.',
            'role.exists' => 'The selected role does not exist.',
            'customer_id.integer' => 'Select a valid customer.',
            'customer_id.exists' => 'The selected customer does not exist.',
            'username.required' => 'A username is required.',
            'username.string' => 'The username must be text.',
            'username.max' => 'The username may contain up to :max characters.',
            'username.unique' => 'This username is already in use.',
            'password.required' => 'A password is required.',
            'password.string' => 'The password must be text.',
            'password.min' => 'The password must contain at least :min characters.',
            'password.regex' => 'The password exceeds the bcrypt byte limit or contains a null character.',
        ];
    }
}

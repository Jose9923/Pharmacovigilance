<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Valida los datos de una cuenta al crearla o actualizarla mediante PUT.
 */
class UserRequest extends FormRequest
{
    /**
     * Permite que Laravel valide los datos de la cuenta.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Comprueba usuario y contraseña y valida el rol y el cliente cuando se indican.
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
                'bail',
                'required',
                'string',
                'max:255',
                Rule::unique('users', 'username')->ignore($userId),
            ],
            'password' => [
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
     * Define los mensajes de validación para los datos de la cuenta.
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

<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class PatchUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $userId = filter_var($this->route('id'), FILTER_VALIDATE_INT, [
            'flags' => FILTER_NULL_ON_FAILURE,
            'options' => ['min_range' => 1],
        ]);

        return [
            'role' => ['sometimes', 'bail', 'required', 'string', 'exists:roles,name'],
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
                    'regex:/\A[^\x00]{1,'.min(72, config('hashing.bcrypt.limit') ?: 72).'}\z/',
                ),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'role.required' => 'Indica el rol del usuario.',
            'role.string' => 'El rol debe ser texto.',
            'role.exists' => 'El rol seleccionado no existe.',
            'username.required' => 'El nombre de usuario es obligatorio.',
            'username.string' => 'El nombre de usuario debe ser texto.',
            'username.max' => 'El nombre de usuario admite hasta :max caracteres.',
            'username.unique' => 'El nombre de usuario ya está registrado.',
            'password.required' => 'La contraseña es obligatoria.',
            'password.string' => 'La contraseña debe ser texto.',
            'password.min' => 'La contraseña debe tener al menos :min caracteres.',
            'password.regex' => 'La contraseña supera el límite de bytes de bcrypt o contiene un carácter nulo.',
        ];
    }
}

<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida las credenciales que recibe la ruta de inicio de sesión.
 */
class LoginRequest extends FormRequest
{
    /**
     * Permite que Laravel valide las credenciales.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Exige el nombre de usuario y la contraseña para iniciar sesión.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'username' => ['bail', 'required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Define los mensajes de validación para las credenciales.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'username.required' => 'Enter your username.',
            'username.string' => 'The username must be text.',
            'username.max' => 'The username may contain up to 255 characters.',
            'password.required' => 'Enter your password.',
            'password.string' => 'The password must be text.',
        ];
    }
}

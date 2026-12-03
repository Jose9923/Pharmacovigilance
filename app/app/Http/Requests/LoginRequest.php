<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'username' => ['bail', 'required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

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

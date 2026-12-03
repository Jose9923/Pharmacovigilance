<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PatchCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'bail', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'bail', 'required', 'string', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'A customer name is required.',
            'name.string' => 'The customer name must be text.',
            'name.max' => 'The customer name may contain up to :max characters.',
            'email.required' => 'An email address is required.',
            'email.string' => 'The email address must be text.',
            'email.email' => 'Enter a valid email address.',
            'email.max' => 'The email address may contain up to :max characters.',
            'phone.string' => 'The phone number must be text.',
            'phone.max' => 'The phone number may contain up to :max characters.',
        ];
    }
}

<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PatchOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['sometimes', 'bail', 'required', 'integer', 'numeric', 'min:1', 'exists:customers,id'],
            'purchase_date' => ['sometimes', 'bail', 'required', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required' => 'A customer ID is required.',
            'customer_id.integer' => 'The customer ID must be an integer.',
            'customer_id.numeric' => 'The customer ID must be numeric.',
            'customer_id.min' => 'The customer ID must be greater than zero.',
            'customer_id.exists' => 'The selected customer does not exist.',
            'purchase_date.required' => 'A purchase date is required.',
            'purchase_date.date' => 'Enter a valid purchase date.',
        ];
    }
}

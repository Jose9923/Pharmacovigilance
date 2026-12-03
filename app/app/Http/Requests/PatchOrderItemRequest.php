<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PatchOrderItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'order_id' => ['sometimes', 'bail', 'required', 'integer', 'numeric', 'min:1', 'exists:orders,id'],
            'medication_id' => ['sometimes', 'bail', 'required', 'integer', 'numeric', 'min:1', 'exists:medications,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'order_id.required' => 'An order ID is required.',
            'order_id.integer' => 'The order ID must be an integer.',
            'order_id.numeric' => 'The order ID must be numeric.',
            'order_id.min' => 'The order ID must be greater than zero.',
            'order_id.exists' => 'The selected order does not exist.',
            'medication_id.required' => 'A medication ID is required.',
            'medication_id.integer' => 'The medication ID must be an integer.',
            'medication_id.numeric' => 'The medication ID must be numeric.',
            'medication_id.min' => 'The medication ID must be greater than zero.',
            'medication_id.exists' => 'The selected medication does not exist.',
        ];
    }
}
